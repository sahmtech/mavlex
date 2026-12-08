<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\SupportDepartment;
use App\SupportDepartmentUser;
use App\SupportTicket;
use App\SupportTicketAttachment;
use App\SupportTicketMessage;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\SupportTicketNotifier;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    public function __construct(protected ModuleUtil $moduleUtil, protected SupportTicketNotifier $notifier)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeSuperadmin();

        $tickets = SupportTicket::with(['business', 'assignee', 'department'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $keyword = $request->input('q');
                $query->where(function ($inner) use ($keyword) {
                    $inner->where('ticket_no', 'like', "%{$keyword}%")
                        ->orWhere('subject', 'like', "%{$keyword}%")
                        ->orWhereHas('business', function ($business) use ($keyword) {
                            $business->where('name', 'like', "%{$keyword}%");
                        });
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('superadmin::support_tickets.index', [
            'tickets' => $tickets,
            'q' => $request->input('q'),
        ]);
    }

    public function create()
    {
        $this->authorizeSuperadmin();

        return view('superadmin::support_tickets.create', [
            'businesses' => Business::orderBy('name')->get(['id', 'name']),
            'locations' => BusinessLocation::orderBy('name')->get(['id', 'business_id', 'name']),
            'departments' => SupportDepartment::where('is_active', 1)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $data = $request->validate([
            'business_id' => 'required|integer|exists:business,id',
            'location_id' => 'nullable|integer',
            'department_id' => 'nullable|integer|exists:support_departments,id',
            'priority' => 'required|in:low,medium,high',
            'subject' => 'required|string|max:190',
            'message' => 'required|string|max:10000',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|max:5120',
        ]);

        $locationId = $this->locationForBusiness($data['location_id'] ?? null, (int) $data['business_id']);
        $assignedTo = $this->assigneeForDepartment($data['department_id'] ?? null);

        $ticket = DB::transaction(function () use ($data, $locationId, $assignedTo, $request) {
            $ticket = SupportTicket::create([
                'ticket_no' => 'TMP-'.uniqid(),
                'business_id' => $data['business_id'],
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
            ->route('superadmin.support-tickets.show', $ticket->id)
            ->with('status', ['success' => 1, 'msg' => __('support_tickets.created')]);
    }

    public function show($id)
    {
        $this->authorizeSuperadmin();

        $ticket = $this->findTicket($id);

        return view('superadmin::support_tickets.show', [
            'ticket' => $ticket,
            'departments' => SupportDepartment::where('is_active', 1)->orderBy('name')->get(),
        ]);
    }

    public function reply(Request $request, $id)
    {
        $this->authorizeSuperadmin();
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

    public function updateStatus(Request $request, $id)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
        ]);

        if ($ticket->status !== $data['status']) {
            $from = __('support_tickets.statuses.'.$ticket->status);
            $to = __('support_tickets.statuses.'.$data['status']);
            $ticket->status = $data['status'];
            $ticket->save();
            $note = __('support_tickets.status_note', ['from' => $from, 'to' => $to]);
            $ticket->messages()->create([
                'user_id' => auth()->id(),
                'body' => $note,
                'is_note' => 1,
            ]);
            $this->notifier->send($ticket, 'status', $note);
        }

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.status_updated')]);
    }

    public function updateTicketDepartment(Request $request, $id)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $data = $request->validate([
            'department_id' => 'nullable|integer|exists:support_departments,id',
        ]);
        $departmentId = $data['department_id'] ?? null;
        if ((int) $ticket->department_id !== (int) $departmentId) {
            $ticket->department_id = $departmentId;
            $ticket->assigned_to = $this->assigneeForDepartment($departmentId);
            $ticket->save();
            $name = $departmentId ? SupportDepartment::find($departmentId)->name : __('support_tickets.unassigned');
            $ticket->messages()->create([
                'user_id' => auth()->id(),
                'body' => __('support_tickets.department_note', ['name' => $name]),
                'is_note' => 1,
            ]);
        }

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.department_updated')]);
    }

    public function departments()
    {
        $this->authorizeSuperadmin();

        return view('superadmin::support_tickets.departments', [
            'departments' => SupportDepartment::orderBy('name')->get(),
        ]);
    }

    public function storeDepartment(Request $request)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $data = $request->validate([
            'name' => 'required|string|max:100|unique:support_departments,name',
        ]);
        SupportDepartment::create([
            'name' => $data['name'],
            'is_active' => 1,
        ]);

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.department_added')]);
    }

    public function updateDepartment(Request $request, $id)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $department = SupportDepartment::findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('support_departments', 'name')->ignore($department->id)],
            'is_active' => 'required|in:0,1',
        ]);
        $department->update($data);

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.department_saved')]);
    }

    public function destroyDepartment($id)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $department = SupportDepartment::findOrFail($id);
        SupportTicket::where('department_id', $department->id)->update([
            'department_id' => null,
            'assigned_to' => null,
        ]);
        SupportDepartmentUser::where('department_id', $department->id)->delete();
        $department->delete();

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.department_deleted')]);
    }

    public function assign()
    {
        $this->authorizeSuperadmin();

        return view('superadmin::support_tickets.assign', [
            'departments' => SupportDepartment::with('assignee.user')->orderBy('name')->get(),
            'users' => $this->superadminUsers(),
        ]);
    }

    public function saveAssign(Request $request)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $data = $request->validate([
            'assignees' => 'nullable|array',
            'assignees.*' => 'nullable|integer|exists:users,id',
        ]);
        $allowed = $this->superadminUsers()->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach (SupportDepartment::pluck('id') as $departmentId) {
            $userId = (int) ($data['assignees'][$departmentId] ?? 0);
            if ($userId && ! in_array($userId, $allowed, true)) {
                continue;
            }
            if ($userId) {
                SupportDepartmentUser::updateOrCreate(
                    ['department_id' => $departmentId],
                    ['user_id' => $userId]
                );
            } else {
                SupportDepartmentUser::where('department_id', $departmentId)->delete();
            }
        }

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.assign_saved')]);
    }

    public function download($id)
    {
        $this->authorizeSuperadmin();
        $attachment = SupportTicketAttachment::findOrFail($id);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    private function findTicket($id): SupportTicket
    {
        return SupportTicket::with([
            'business',
            'location',
            'department',
            'assignee',
            'creator',
            'messages.user',
            'messages.attachments',
        ])->findOrFail($id);
    }

    private function authorizeSuperadmin(): void
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }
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

    private function superadminUsers()
    {
        return User::where('status', 'active')
            ->where('allow_login', 1)
            ->orderBy('username')
            ->get()
            ->filter(fn (User $user) => $user->can('superadmin'))
            ->values();
    }
}
