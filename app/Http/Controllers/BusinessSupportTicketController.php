<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\SupportDepartment;
use App\SupportDepartmentUser;
use App\SupportTicket;
use App\SupportTicketAttachment;
use App\SupportTicketMessage;
use App\Utils\ModuleUtil;
use App\Utils\SupportTicketNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BusinessSupportTicketController extends Controller
{
    public function __construct(protected ModuleUtil $moduleUtil, protected SupportTicketNotifier $notifier)
    {
    }

    public function index(Request $request)
    {
        $businessId = $this->businessId();

        $tickets = SupportTicket::with(['creator', 'department', 'assignee'])
            ->where('business_id', $businessId)
            ->when($request->filled('q'), function ($query) use ($request) {
                $keyword = $request->input('q');
                $query->where(function ($inner) use ($keyword) {
                    $inner->where('ticket_no', 'like', "%{$keyword}%")
                        ->orWhere('subject', 'like', "%{$keyword}%")
                        ->orWhereHas('creator', function ($creator) use ($keyword) {
                            $creator->where('first_name', 'like', "%{$keyword}%")
                                ->orWhere('last_name', 'like', "%{$keyword}%")
                                ->orWhere('username', 'like', "%{$keyword}%");
                        });
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('support_tickets.index', [
            'tickets' => $tickets,
            'q' => $request->input('q'),
        ]);
    }

    public function create()
    {
        $businessId = $this->businessId();

        return view('support_tickets.create', [
            'locations' => BusinessLocation::where('business_id', $businessId)->orderBy('name')->get(['id', 'name']),
            'departments' => SupportDepartment::where('is_active', 1)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $businessId = $this->businessId();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $this->keepChosenFiles($request);

        $data = $request->validate([
            'location_id' => 'nullable|integer',
            'department_id' => ['nullable', 'integer', Rule::exists('support_departments', 'id')->where('is_active', 1)],
            'priority' => 'required|in:low,medium,high',
            'subject' => 'required|string|max:190',
            'message' => 'required|string|max:10000',
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => 'file|max:5120',
        ]);

        $locationId = $this->locationForBusiness($data['location_id'] ?? null, $businessId);
        $assignedTo = $this->assigneeForDepartment($data['department_id'] ?? null);

        $ticket = DB::transaction(function () use ($data, $businessId, $locationId, $assignedTo, $request) {
            $ticket = SupportTicket::create([
                'ticket_no' => 'TMP-'.uniqid(),
                'business_id' => $businessId,
                'location_id' => $locationId,
                'department_id' => $data['department_id'] ?? null,
                'assigned_to' => $assignedTo,
                'created_by' => auth()->id(),
                'subject' => $data['subject'],
                'priority' => $data['priority'],
                'status' => 'open',
            ]);
            $ticket->ticket_no = SupportTicket::numberFor($ticket->id);
            $ticket->save();

            $message = $ticket->messages()->create([
                'user_id' => auth()->id(),
                'body' => $data['message'],
                'is_note' => 0,
            ]);
            $this->storeAttachments($message, $request);

            return $ticket;
        });

        $this->notifier->send($ticket, 'created', $data['message']);

        return redirect()
            ->route('support.show', $ticket->id)
            ->with('status', ['success' => 1, 'msg' => __('support_tickets.created')]);
    }

    public function show($id)
    {
        return view('support_tickets.show', [
            'ticket' => $this->findTicket($id),
        ]);
    }

    public function reply(Request $request, $id)
    {
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $data = $request->validate([
            'message' => 'required|string|max:10000',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|max:5120',
        ]);

        DB::transaction(function () use ($ticket, $data, $request) {
            $message = $ticket->messages()->create([
                'user_id' => auth()->id(),
                'body' => $data['message'],
                'is_note' => 0,
            ]);
            $this->storeAttachments($message, $request);
            $ticket->last_reply_at = now();
            $ticket->save();
        });

        $this->notifier->send($ticket, 'replied', $data['message']);

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.replied')]);
    }

    public function download($id)
    {
        $attachment = SupportTicketAttachment::with('message.ticket')->findOrFail($id);
        $ticket = optional($attachment->message)->ticket;
        abort_unless($ticket && (int) $ticket->business_id === $this->businessId(), 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    private function findTicket($id): SupportTicket
    {
        return SupportTicket::with([
            'location',
            'department',
            'assignee',
            'creator',
            'messages.user',
            'messages.attachments',
        ])->where('business_id', $this->businessId())->findOrFail($id);
    }

    private function businessId(): int
    {
        $id = (int) session('user.business_id');
        abort_if($id < 1, 403);

        return $id;
    }

    private function demoDenied()
    {
        $notAllowed = $this->moduleUtil->notAllowedInDemo();

        return ! empty($notAllowed) ? $notAllowed : null;
    }

    private function locationForBusiness($locationId, int $businessId): ?int
    {
        if (empty($locationId)) {
            return null;
        }

        $location = BusinessLocation::where('business_id', $businessId)->find($locationId);

        return $location ? $location->id : null;
    }

    private function assigneeForDepartment($departmentId): ?int
    {
        if (empty($departmentId)) {
            return null;
        }

        $row = SupportDepartmentUser::where('department_id', $departmentId)->first();

        return $row ? $row->user_id : null;
    }

    private function keepChosenFiles(Request $request): void
    {
        $files = [];
        foreach ($request->file('attachments', []) as $file) {
            if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $files[] = $file;
            }
        }
        $request->files->set('attachments', $files);
    }

    private function storeAttachments(SupportTicketMessage $message, Request $request): void
    {
        foreach ($request->file('attachments', []) as $file) {
            if (! $file) {
                continue;
            }
            $path = $file->store('support-tickets/'.$message->ticket_id, 'local');
            $message->attachments()->create([
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
            ]);
        }
    }
}
