<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\Services\SupportTicketService;
use App\SupportDepartment;
use App\SupportTicket;
use App\SupportTicketAttachment;
use App\SupportTicketMessage;
use App\User;
use App\Utils\CashierDeviceUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * @group Support tickets
 * @authenticated
 *
 * The tickets of the business, for all its users. The event support.ticket on the socket says what to read again.
 */
class SupportTicketController extends ApiController
{
    private $service;

    public function __construct(SupportTicketService $service)
    {
        parent::__construct();
        $this->service = $service;
    }

    public function departments()
    {
        return response()->json(['data' => SupportDepartment::where('is_active', 1)->orderBy('name')->get(['id', 'name'])]);
    }

    public function unread()
    {
        $user = Auth::user();

        return response()->json(['data' => ['count' => $this->service->unread($user, $user->business_id)->sum()]]);
    }

    /** @queryParam status open, in_progress, resolved, closed, or active for all that are not closed */
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => 'nullable|in:active,open,in_progress,resolved,closed',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $user = Auth::user();
        $status = $data['status'] ?? null;
        $tickets = SupportTicket::with(['creator', 'department', 'location', 'lastMessage'])
            ->where('business_id', $user->business_id)
            ->when($status === 'active', fn ($query) => $query->where('status', '!=', 'closed'))
            ->when($status && $status !== 'active', fn ($query) => $query->where('status', $status))
            ->orderByRaw('COALESCE(last_reply_at, created_at) DESC')->orderByDesc('id')
            ->paginate($data['per_page'] ?? 20);
        $unread = $this->service->unread($user, $user->business_id);

        return response()->json([
            'data' => $tickets->getCollection()->map(fn ($ticket) => $this->format($ticket, $unread)),
            'meta' => ['current_page' => $tickets->currentPage(), 'last_page' => $tickets->lastPage(), 'total' => $tickets->total()],
        ]);
    }

    /** @queryParam after_id int only the messages after this one */
    public function show(Request $request, $id)
    {
        $data = $request->validate(['after_id' => 'nullable|integer|min:0']);

        return $this->conversation($id, $data['after_id'] ?? 0);
    }

    /**
     * @bodyParam uuid string required the same for a repeated request
     * @bodyParam context object device_name, platform, os_version, app_version, public_ip
     */
    public function store(Request $request, CashierDeviceUtil $device_util)
    {
        $data = $request->validate([
            'uuid' => 'required|uuid',
            'subject' => 'required|string|max:190',
            'priority' => 'nullable|in:low,medium,high',
            'department_id' => 'nullable|integer',
            'location_id' => 'nullable|integer',
            'context' => 'nullable|array',
            'context.*' => 'nullable|string|max:191',
        ] + SupportTicketService::messageRules());

        $user = Auth::user();
        $header = $request->header('X-Cashier-Device');
        $device = $header ? $device_util->fromHeader($header, $user->business_id) : null;
        $known = array_flip(['device_name', 'platform', 'os_version', 'app_version', 'public_ip']);
        $data['source'] = 'cashier';
        $data['location_id'] = $data['location_id'] ?? optional($device)->location_id;
        $data['context'] = array_filter(array_intersect_key($data['context'] ?? [], $known) + [
            'linked_device' => optional($device)->name,
            'request_ip' => $request->ip(),
        ]);
        $ticket = $this->service->open($user, $user->business_id, $data, $request->file('attachments', []));

        return $this->conversation($ticket->id);
    }

    /** Returns the ticket with the new message and what came after it */
    public function reply(Request $request, $id)
    {
        $data = $request->validate(['uuid' => 'required|uuid'] + SupportTicketService::messageRules());
        $message = $this->service->reply($this->find($id), Auth::user(), $data, $request->file('attachments', []));

        return $this->conversation($id, $message->id - 1);
    }

    /** Returns the ticket with the messages after after_id */
    public function close(Request $request, $id)
    {
        $data = $request->validate(['after_id' => 'nullable|integer|min:0']);
        $this->service->closeByClient($this->find($id), Auth::user());

        return $this->conversation($id, $data['after_id'] ?? 0);
    }

    public function read(Request $request, $id)
    {
        $data = $request->validate(['message_id' => 'required|integer|min:1']);
        $this->service->markRead($this->find($id), Auth::user(), $data['message_id']);

        return $this->unread();
    }

    public function download($id)
    {
        $attachment = SupportTicketAttachment::with('message.ticket')->findOrFail($id);
        $ticket = optional($attachment->message)->ticket;
        abort_unless($ticket && (int) $ticket->business_id === (int) Auth::user()->business_id, 404);

        return $attachment->download();
    }

    private function find($id): SupportTicket
    {
        return SupportTicket::with(['creator', 'department', 'location', 'lastMessage'])
            ->where('business_id', Auth::user()->business_id)->findOrFail($id);
    }

    private function conversation($id, $after_id = 0)
    {
        $user = Auth::user();
        $ticket = $this->find($id);
        $messages = $ticket->messages()->with(['user', 'attachments'])->where('id', '>', $after_id)->orderBy('id')->get();

        return response()->json(['data' => $this->format($ticket, $this->service->unread($user, $user->business_id)) + [
            'messages' => $messages->map(fn ($message) => $this->formatMessage($message)),
        ]]);
    }

    private function name(?User $user): ?string
    {
        return $user ? (trim($user->first_name.' '.$user->last_name) ?: $user->username) : null;
    }

    private function format(SupportTicket $ticket, $unread): array
    {
        $last = $ticket->lastMessage;

        return [
            'id' => $ticket->id,
            'uuid' => $ticket->uuid,
            'ticket_no' => $ticket->ticket_no,
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'department' => optional($ticket->department)->name,
            'location_id' => $ticket->location_id,
            'location_name' => optional($ticket->location)->name,
            'created_by' => $ticket->created_by,
            'created_by_name' => $this->name($ticket->creator),
            'created_at' => optional($ticket->created_at)->toIso8601String(),
            'last_message' => $last ? [
                'id' => $last->id,
                'body' => mb_substr($last->body, 0, 120),
                'is_support' => (bool) $last->is_staff,
                'created_at' => optional($last->created_at)->toIso8601String(),
            ] : null,
            'unread' => $unread->get($ticket->id, 0),
        ];
    }

    private function formatMessage(SupportTicketMessage $message): array
    {
        $images = ['jpg', 'jpeg', 'png', 'webp'];

        return [
            'id' => $message->id,
            'uuid' => $message->uuid,
            'body' => $message->body,
            'is_note' => (bool) $message->is_note,
            'is_support' => (bool) $message->is_staff,
            'user_id' => $message->user_id,
            'user_name' => $this->name($message->user),
            'created_at' => optional($message->created_at)->toIso8601String(),
            'attachments' => $message->attachments->map(fn ($file) => [
                'id' => $file->id,
                'name' => $file->original_name,
                'is_image' => in_array(strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)), $images),
            ]),
        ];
    }
}
