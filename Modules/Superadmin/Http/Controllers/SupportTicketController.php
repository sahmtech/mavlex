<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\Services\SupportTicketService;
use App\SupportAgent;
use App\SupportDepartment;
use App\SupportDepartmentUser;
use App\SupportTicket;
use App\SupportTicketAttachment;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    public function __construct(protected ModuleUtil $moduleUtil, protected SupportTicketService $service)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAgent();

        $status = $request->input('status');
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
            ->when($status === 'awaiting', fn ($query) => $query->where('awaiting_support', 1))
            ->when(in_array($status, ['open', 'in_progress', 'resolved', 'closed']), fn ($query) => $query->where('status', $status))
            ->orderByDesc('awaiting_support')
            ->orderByRaw('COALESCE(last_reply_at, created_at) DESC')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('superadmin::support_tickets.index', [
            'tickets' => $tickets,
            'q' => $request->input('q'),
            'status' => $status,
        ]);
    }

    public function create()
    {
        $this->authorizeAgent();

        return view('superadmin::support_tickets.create', [
            'businesses' => Business::orderBy('name')->get(['id', 'name']),
            'locations' => BusinessLocation::orderBy('name')->get(['id', 'business_id', 'name']),
            'departments' => SupportDepartment::where('is_active', 1)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAgent();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $data = $request->validate([
            'business_id' => 'required|integer|exists:business,id',
            'location_id' => 'nullable|integer',
            'department_id' => 'nullable|integer|exists:support_departments,id',
            'priority' => 'required|in:low,medium,high',
            'subject' => 'required|string|max:190',
        ] + SupportTicketService::messageRules());

        $ticket = $this->service->open(auth()->user(), (int) $data['business_id'], $data, $request->file('attachments', []), true);

        return redirect()
            ->route('superadmin.support-tickets.show', $ticket->id)
            ->with('status', ['success' => 1, 'msg' => __('support_tickets.created')]);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeAgent();

        $ticket = $this->findTicket($id);
        if ($request->ajax()) {
            return response()->json($this->service->pageUpdate($ticket, (int) $request->input('after_id'), true));
        }

        return view('superadmin::support_tickets.show', [
            'ticket' => $ticket,
            'departments' => SupportDepartment::where('is_active', 1)->orderBy('name')->get(),
        ]);
    }

    public function reply(Request $request, $id)
    {
        $this->authorizeAgent();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $data = $request->validate(['uuid' => 'nullable|uuid'] + SupportTicketService::messageRules());
        $this->service->reply($ticket, auth()->user(), $data, $request->file('attachments', []), true);

        if ($request->ajax()) {
            return response()->json($this->service->pageUpdate($this->findTicket($id), (int) $request->input('after_id'), true));
        }

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.replied')]);
    }

    public function updateStatus(Request $request, $id)
    {
        $this->authorizeAgent();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
        ]);

        $this->service->changeStatus($ticket, $data['status'], auth()->user());

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.status_updated')]);
    }

    public function updateTicketDepartment(Request $request, $id)
    {
        $this->authorizeAgent();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $data = $request->validate([
            'department_id' => 'nullable|integer|exists:support_departments,id',
        ]);
        $this->service->changeDepartment($ticket, $data['department_id'] ?? null, auth()->user());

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
            'users' => $this->supportUsers(),
            'candidates' => SupportAgent::candidates(),
            'agents' => SupportAgent::pluck('user_id')->all(),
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
        $allowed = $this->supportUsers()->pluck('id')->map(fn ($id) => (int) $id)->all();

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

    public function saveAgents(Request $request)
    {
        $this->authorizeSuperadmin();
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $data = $request->validate(['agents' => 'nullable|array', 'agents.*' => 'integer']);
        $ids = SupportAgent::candidates()->pluck('id')->intersect($data['agents'] ?? [])->values();
        DB::transaction(function () use ($ids) {
            $removed = SupportAgent::whereNotIn('user_id', $ids)->pluck('user_id');
            SupportAgent::whereIn('user_id', $removed)->delete();
            SupportDepartmentUser::whereIn('user_id', $removed)->delete();
            foreach ($ids as $id) {
                SupportAgent::firstOrCreate(['user_id' => $id]);
            }
        });

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.agents_saved')]);
    }

    public function download($id)
    {
        $this->authorizeAgent();
        $attachment = SupportTicketAttachment::findOrFail($id);

        return $attachment->download();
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

    private function authorizeAgent(): void
    {
        abort_unless(SupportAgent::allows(auth()->user()), 403, 'Unauthorized action.');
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

    /** Everybody a department may be given to */
    private function supportUsers()
    {
        return SupportAgent::superadmins()
            ->merge(SupportAgent::candidates()->whereIn('id', SupportAgent::pluck('user_id')))
            ->where('allow_login', 1)->sortBy('username')->values();
    }
}
