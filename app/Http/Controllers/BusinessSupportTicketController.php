<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Services\SocketService;
use App\Services\SupportTicketService;
use App\SupportAgent;
use App\SupportDepartment;
use App\SupportTicket;
use App\SupportTicketAttachment;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BusinessSupportTicketController extends Controller
{
    public function __construct(protected ModuleUtil $moduleUtil, protected SupportTicketService $service)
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
            ->orderByRaw('COALESCE(last_reply_at, created_at) DESC')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('support_tickets.index', [
            'tickets' => $tickets,
            'unread' => $this->service->unread(auth()->user(), $businessId),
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
        ] + SupportTicketService::messageRules());

        $ticket = $this->service->open(auth()->user(), $businessId, $data, $request->file('attachments', []));

        return redirect()
            ->route('support.show', $ticket->id)
            ->with('status', ['success' => 1, 'msg' => __('support_tickets.created')]);
    }

    public function show(Request $request, $id)
    {
        $ticket = $this->findTicket($id);
        // A page open in the background has not been read yet
        if (! $request->ajax() || $request->boolean('seen')) {
            $this->service->markRead($ticket, auth()->user());
        }
        if ($request->ajax()) {
            return response()->json($this->service->pageUpdate($ticket, (int) $request->input('after_id'), false));
        }

        return view('support_tickets.show', ['ticket' => $ticket]);
    }

    /** Numbers of the header, and the connection to the socket, for the client and for the support team */
    public function live(SocketService $socket)
    {
        $user = auth()->user();
        $team = SupportAgent::allows($user);

        return response()->json([
            'team' => $team,
            'unread' => $this->service->unread($user, $this->businessId())->sum(),
            'awaiting' => $team ? $this->service->awaitingSupport() : 0,
            'socket' => $socket->enabled() ? ['url' => config('socket.public_url')] + $socket->token($user) : null,
        ]);
    }

    public function reply(Request $request, $id)
    {
        if ($denied = $this->demoDenied()) {
            return $denied;
        }

        $ticket = $this->findTicket($id);
        $this->keepChosenFiles($request);
        $data = $request->validate(['uuid' => 'nullable|uuid'] + SupportTicketService::messageRules());
        $this->service->reply($ticket, auth()->user(), $data, $request->file('attachments', []));

        if ($request->ajax()) {
            return response()->json($this->service->pageUpdate($this->findTicket($id), (int) $request->input('after_id'), false));
        }

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.replied')]);
    }

    public function close(Request $request, $id)
    {
        if ($denied = $this->demoDenied()) {
            return $denied;
        }
        $this->service->closeByClient($this->findTicket($id), auth()->user());

        return back()->with('status', ['success' => 1, 'msg' => __('support_tickets.closed_done')]);
    }

    public function download($id)
    {
        $attachment = SupportTicketAttachment::with('message.ticket')->findOrFail($id);
        $ticket = optional($attachment->message)->ticket;
        abort_unless($ticket && (int) $ticket->business_id === $this->businessId(), 404);

        return $attachment->download();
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
}
