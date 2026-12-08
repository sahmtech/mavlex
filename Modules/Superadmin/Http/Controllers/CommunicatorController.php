<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Superadmin\Entities\SuperadminCommunicatorLog;
use Modules\Superadmin\Entities\SuperadminCommunicatorRecipient;
use Modules\Superadmin\Notifications\SuperadminCommunicator;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Routing\Controller;

class CommunicatorController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $businesses = Business::orderby('name')
                                ->pluck('name', 'id');

        return view('superadmin::communicator.index')
                ->with(compact('businesses'));
    }

    /**
     * Sends notification to the required business owners.
     *
     * @param  Request  $request
     * @return Response
     */
    public function send(Request $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        //Disable in demo
        if (config('app.env') == 'demo') {
            $output = ['success' => 0,
                'msg' => 'Feature disabled in demo!!',
            ];

            return back()->with('status', $output);
        }

        $input = $request->validate([
            'recipients' => 'required|array|min:1',
            'recipients.*' => 'integer|exists:business,id',
            'subject' => 'required|string|max:190',
            'message' => 'required|string',
            'channel' => 'required|in:popup,email,database',
        ]);

        $users = User::whereIn('business_id', $input['recipients'])
            ->where('status', 'active')
            ->where('allow_login', 1)
            ->where('user_type', 'user')
            ->get();

        if ($input['channel'] === 'email') {
            $users = $users->filter(fn (User $user) => filter_var($user->email, FILTER_VALIDATE_EMAIL))->values();
            if ($users->isEmpty()) {
                return back()->with('status', ['success' => 0, 'msg' => __('superadmin::lang.no_emails')]);
            }
        } elseif ($users->isEmpty()) {
            return back()->with('status', ['success' => 0, 'msg' => __('superadmin::lang.no_recipients')]);
        }

        $log = DB::transaction(function () use ($input, $users) {
            $log = SuperadminCommunicatorLog::create([
                'business_ids' => $input['recipients'],
                'subject' => $input['subject'],
                'message' => $input['message'],
                'channel' => $input['channel'],
            ]);

            foreach ($users as $user) {
                SuperadminCommunicatorRecipient::create([
                    'log_id' => $log->id,
                    'user_id' => $user->id,
                ]);
            }

            return $log;
        });

        $input['log_id'] = $log->id;

        try {
            \Notification::send($users, new SuperadminCommunicator($input));
        } catch (\Throwable $e) {
            \Log::warning('Communicator delivery skipped: '.$e->getMessage());
        }

        $output = ['success' => 1,
            'msg' => __('lang_v1.success'),
        ];

        return back()->with('status', $output);
    }

    public function getHistory()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $history = SuperadminCommunicatorLog::query()
            ->select('id', 'subject', 'message', 'channel', 'created_at')
            ->withCount([
                'recipients',
                'recipients as viewed_count' => function ($query) {
                    $query->whereNotNull('viewed_at');
                },
            ]);

        return Datatables::of($history)
                         ->editColumn(
                             'created_at',
                             '{{@format_date($created_at)}} {{@format_time($created_at)}}'
                         )
                         ->editColumn('channel', function ($row) {
                             $key = 'superadmin::lang.channel_'.($row->channel ?: 'database');

                             return __($key);
                         })
                         ->addColumn('viewers', function ($row) {
                             $url = action([self::class, 'viewers'], [$row->id]);
                             $label = __('superadmin::lang.viewers').' ('.(int) $row->viewed_count.'/'.(int) $row->recipients_count.')';

                             return '<button type="button" class="btn btn-xs btn-info btn-modal" data-href="'.$url.'" data-container=".view_modal">'.$label.'</button>';
                         })
                         ->rawColumns(['message', 'viewers'])
                         ->make(true);
    }

    public function viewers($id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $log = SuperadminCommunicatorLog::findOrFail($id);
        $rows = SuperadminCommunicatorRecipient::with('user.business')
            ->where('log_id', $log->id)
            ->orderBy('viewed_at')
            ->get();

        return view('superadmin::communicator.viewers', compact('log', 'rows'));
    }

    public function acknowledge(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []));
        $notifications = auth()->user()->notifications()->whereIn('id', $ids)->get();

        foreach ($notifications as $notification) {
            $data = $notification->data;
            if (empty($data['show_popup'])) {
                continue;
            }
            SuperadminCommunicatorRecipient::markViewed($data['log_id'] ?? null, auth()->id());
            if (is_null($notification->read_at)) {
                $notification->markAsRead();
            }
        }

        return ['success' => true];
    }
}
