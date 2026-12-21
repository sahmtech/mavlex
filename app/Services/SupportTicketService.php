<?php

namespace App\Services;

use App\BusinessLocation;
use App\SupportDepartment;
use App\SupportDepartmentUser;
use App\SupportTicket;
use App\SupportTicketMessage;
use App\User;
use App\Utils\SupportTicketNotifier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Support tickets as a conversation, for the web pages and the cashier app. Every change is announced on the
 * socket with its ids only; the pages and the app read the content from Laravel.
 */
class SupportTicketService
{
    const CLOSE_AFTER_DAYS = 3;

    const FILE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx'];

    private $socket;

    private $notifier;

    public function __construct(SocketService $socket, SupportTicketNotifier $notifier)
    {
        $this->socket = $socket;
        $this->notifier = $notifier;
    }

    public static function messageRules(): array
    {
        return [
            'message' => 'required_without:attachments|nullable|string|max:10000',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => ['file', 'max:5120', 'mimes:'.implode(',', self::FILE_TYPES), function ($attribute, $file, $fail) {
                // The content alone is not enough: the file is downloaded with the name it was sent with
                if (! in_array(strtolower($file->getClientOriginalExtension()), self::FILE_TYPES)) {
                    $fail(__('support_tickets.file_type', ['types' => implode(', ', self::FILE_TYPES)]));
                }
            }],
        ];
    }

    /** $data: uuid, location_id, department_id, priority, subject, message, source, context */
    public function open(User $user, int $business_id, array $data, array $files = [], bool $staff = false): SupportTicket
    {
        if ($existing = $this->existingTicket($business_id, $data['uuid'] ?? null)) {
            return $existing;
        }

        $department_id = SupportDepartment::where('is_active', 1)->where('id', $data['department_id'] ?? 0)->value('id');
        $location_id = BusinessLocation::where('business_id', $business_id)->where('id', $data['location_id'] ?? 0)->value('id');

        try {
            $ticket = $this->transaction(function (array &$paths) use ($user, $business_id, $data, $files, $staff, $department_id, $location_id) {
                $ticket = SupportTicket::create([
                    'uuid' => $data['uuid'] ?? null,
                    'ticket_no' => 'TMP-'.uniqid(),
                    'business_id' => $business_id,
                    'location_id' => $location_id,
                    'department_id' => $department_id,
                    'assigned_to' => $this->assignee($department_id),
                    'created_by' => $user->id,
                    'source' => $data['source'] ?? 'web',
                    'context' => $data['context'] ?? null,
                    'subject' => $data['subject'],
                    'priority' => $data['priority'] ?? 'medium',
                    'status' => 'open',
                    'awaiting_support' => ! $staff,
                ]);
                $ticket->ticket_no = SupportTicket::numberFor($ticket->id);
                $ticket->save();
                $message = $this->addMessage($ticket, $user, $data, $files, $staff, $paths);
                $this->announce($ticket, 'created', $staff, $message->id);

                return $ticket;
            });
        } catch (QueryException $e) {
            // The same request arrived twice at the same moment
            if ($existing = $this->existingTicket($business_id, $data['uuid'] ?? null)) {
                return $existing;
            }
            throw $e;
        }

        $this->notifier->send($ticket, 'created', (string) ($data['message'] ?? ''));

        return $ticket;
    }

    /** $data: uuid, message */
    public function reply(SupportTicket $ticket, User $user, array $data, array $files = [], bool $staff = false): SupportTicketMessage
    {
        if ($existing = $this->existingMessage($ticket, $data['uuid'] ?? null)) {
            return $existing;
        }

        try {
            $message = $this->transaction(function (array &$paths) use ($ticket, $user, $data, $files, $staff) {
                $locked = SupportTicket::lockForUpdate()->findOrFail($ticket->id);
                $message = $this->addMessage($locked, $user, $data, $files, $staff, $paths);
                // The client writes again: the problem is not over
                if (! $staff && in_array($locked->status, ['resolved', 'closed'])) {
                    $this->setStatus($locked, 'open', $user, $staff);
                }
                $locked->last_reply_at = now();
                $locked->awaiting_support = ! $staff;
                $locked->save();
                $this->announce($locked, 'message', $staff, $message->id);

                return $message;
            });
        } catch (QueryException $e) {
            if ($existing = $this->existingMessage($ticket, $data['uuid'] ?? null)) {
                return $existing;
            }
            throw $e;
        }

        $this->notifier->send($ticket->refresh(), 'replied', (string) ($data['message'] ?? ''));

        return $message;
    }

    public function changeStatus(SupportTicket $ticket, string $status, ?User $user): void
    {
        $note = DB::transaction(function () use ($ticket, $status, $user) {
            $locked = SupportTicket::lockForUpdate()->findOrFail($ticket->id);

            return $locked->status === $status ? null : $this->setStatus($locked, $status, $user, true);
        });
        $ticket->refresh();
        if ($note) {
            $this->notifier->send($ticket, 'status', $note->body);
        }
    }

    /** The client says the problem is over. Writing again opens the ticket again. */
    public function closeByClient(SupportTicket $ticket, User $user): void
    {
        $note = DB::transaction(function () use ($ticket, $user) {
            $locked = SupportTicket::lockForUpdate()->findOrFail($ticket->id);
            if ($locked->status === 'closed') {
                return null;
            }

            return $this->setStatus($locked, 'closed', $user, false, __('support_tickets.closed_by_client'));
        });
        $ticket->refresh();
        if ($note) {
            $this->notifier->send($ticket, 'status', $note->body);
        }
    }

    public function changeDepartment(SupportTicket $ticket, ?int $department_id, User $user): void
    {
        if ((int) $ticket->department_id === (int) $department_id) {
            return;
        }
        DB::transaction(function () use ($ticket, $department_id, $user) {
            $ticket->department_id = $department_id;
            $ticket->assigned_to = $this->assignee($department_id);
            $ticket->save();
            $name = $department_id ? SupportDepartment::find($department_id)->name : __('support_tickets.unassigned');
            $note = $this->addNote($ticket, __('support_tickets.department_note', ['name' => $name]), $user, true);
            $this->announce($ticket, 'department', true, $note->id);
        });
    }

    /** Closes the tickets that stayed solved without an answer from the client */
    public function closeResolved(): int
    {
        $closed = 0;
        $limit = now()->subDays(self::CLOSE_AFTER_DAYS);
        $due = fn () => SupportTicket::where('status', 'resolved')->where('resolved_at', '<=', $limit);
        foreach ($due()->pluck('id') as $id) {
            $closed += DB::transaction(function () use ($id, $due) {
                // The client may have answered since the list was read
                $ticket = $due()->lockForUpdate()->find($id);
                if (empty($ticket)) {
                    return 0;
                }
                $this->setStatus($ticket, 'closed', null, true, __('support_tickets.auto_closed', ['days' => self::CLOSE_AFTER_DAYS]));

                return 1;
            });
        }

        return $closed;
    }

    public function markRead(SupportTicket $ticket, User $user, ?int $message_id = null): void
    {
        $last = (int) $ticket->messages()->when($message_id, fn ($query) => $query->where('id', '<=', $message_id))->max('id');
        if ($last) {
            // A late request of another device must not bring the mark back
            DB::statement('INSERT INTO support_ticket_reads (ticket_id, user_id, last_message_id) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE last_message_id = GREATEST(last_message_id, VALUES(last_message_id))', [$ticket->id, $user->id, $last]);
        }
    }

    /** Replies of the support team that this user has not seen: [ticket id => count] */
    public function unread(User $user, int $business_id)
    {
        return DB::table('support_ticket_messages as m')
            ->join('support_tickets as t', 't.id', '=', 'm.ticket_id')
            ->leftJoin('support_ticket_reads as r', function ($join) use ($user) {
                $join->on('r.ticket_id', '=', 't.id')->where('r.user_id', $user->id);
            })
            ->where('t.business_id', $business_id)->where('t.status', '!=', 'closed')
            ->where('m.is_staff', 1)->where('m.is_note', 0)
            ->whereRaw('m.id > COALESCE(r.last_message_id, 0)')
            ->groupBy('t.id')->selectRaw('t.id, COUNT(*) as total')->pluck('total', 'id')
            ->map(fn ($total) => (int) $total);
    }

    /** What an open conversation page adds to itself */
    public function pageUpdate(SupportTicket $ticket, int $after_id, bool $team): array
    {
        return [
            'html' => trim(view('support_tickets.partials.messages', [
                'messages' => $ticket->messages->where('id', '>', $after_id)->sortBy('id'),
                'team' => $team,
            ])->render()),
            'status' => $ticket->status,
            'status_html' => view('support_tickets.partials.status', ['ticket' => $ticket])->render(),
        ];
    }

    /** Tickets whose last message is from the client */
    public function awaitingSupport(): int
    {
        return SupportTicket::where('awaiting_support', 1)->count();
    }

    private function setStatus(SupportTicket $ticket, string $status, ?User $user, bool $staff, ?string $text = null): SupportTicketMessage
    {
        $text = $text ?: __('support_tickets.status_note', [
            'from' => __('support_tickets.statuses.'.$ticket->status),
            'to' => __('support_tickets.statuses.'.$status),
        ]);
        $ticket->status = $status;
        $ticket->resolved_at = $status === 'resolved' ? now() : null;
        if (in_array($status, ['resolved', 'closed'])) {
            $ticket->awaiting_support = false;
        }
        $ticket->save();
        $note = $this->addNote($ticket, $text, $user, $staff);
        $this->announce($ticket, 'status', $staff, $note->id);

        return $note;
    }

    private function addNote(SupportTicket $ticket, string $text, ?User $user, bool $staff): SupportTicketMessage
    {
        return $ticket->messages()->create(['user_id' => optional($user)->id, 'body' => $text, 'is_note' => 1, 'is_staff' => $staff]);
    }

    private function addMessage(SupportTicket $ticket, User $user, array $data, array $files, bool $staff, array &$paths): SupportTicketMessage
    {
        $message = $ticket->messages()->create([
            'uuid' => $data['uuid'] ?? null,
            'user_id' => $user->id,
            'body' => (string) ($data['message'] ?? ''),
            'is_note' => 0,
            'is_staff' => $staff,
        ]);
        foreach ($files as $file) {
            $paths[] = $path = $file->store('support-tickets/'.$ticket->id, 'support');
            $message->attachments()->create(['original_name' => mb_substr($file->getClientOriginalName(), -191), 'path' => $path]);
        }

        return $message;
    }

    /** Files saved by an operation that failed are removed */
    private function transaction(callable $callback)
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($callback, &$paths) {
                return $callback($paths);
            });
        } catch (\Throwable $e) {
            Storage::disk('support')->delete($paths);
            throw $e;
        }
    }

    private function announce(SupportTicket $ticket, string $type, bool $staff, int $message_id): void
    {
        $data = ['ticket_id' => $ticket->id, 'type' => $type, 'message_id' => $message_id, 'by_support' => $staff];
        $this->socket->toBusiness($ticket->business_id, 'support.ticket', $data);
        $this->socket->toSupport('support.ticket', $data);
    }

    private function assignee($department_id): ?int
    {
        return $department_id ? SupportDepartmentUser::where('department_id', $department_id)->value('user_id') : null;
    }

    private function existingTicket(int $business_id, ?string $uuid): ?SupportTicket
    {
        return $uuid ? SupportTicket::where('business_id', $business_id)->where('uuid', $uuid)->first() : null;
    }

    private function existingMessage(SupportTicket $ticket, ?string $uuid): ?SupportTicketMessage
    {
        return $uuid ? $ticket->messages()->where('uuid', $uuid)->first() : null;
    }
}
