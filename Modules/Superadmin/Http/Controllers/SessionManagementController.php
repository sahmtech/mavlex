<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\User;
use App\UserSession;
use App\Utils\LoginSecurityUtil;
use App\Utils\ModuleUtil;
use App\Utils\SessionTracker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class SessionManagementController extends Controller
{
    public function __construct(
        protected ModuleUtil $moduleUtil,
        protected SessionTracker $tracker,
        protected LoginSecurityUtil $loginSecurity
    ) {
    }

    public function index(Request $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            return $this->table($request->input('view', 'active_sessions'));
        }

        return view('superadmin::sessions.index', [
            'stats' => $this->summary(),
        ]);
    }

    public function stats()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        return $this->summary();
    }

    public function act(Request $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $action = (string) $request->input('action');
        $currentId = (int) auth()->id();

        if ($action === 'end_session') {
            $row = UserSession::whereNull('logged_out_at')->findOrFail($request->input('session'));
            $isCurrent = $row->session_id === $request->session()->getId();
            if ($isCurrent) {
                $this->tracker->markEnded($row->session_id);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            } else {
                $this->tracker->end($row->session_id);
            }

            return $this->done('session_mgmt.ended', $isCurrent);
        }

        if ($action === 'end_user') {
            $user = User::findOrFail($request->input('user'));
            $currentSession = $request->session()->getId();
            $endsCurrent = UserSession::where('user_id', $user->id)
                ->where('session_id', $currentSession)
                ->whereNull('logged_out_at')
                ->exists();
            $this->tracker->endUser((int) $user->id, $endsCurrent ? $currentSession : null);
            if ($endsCurrent) {
                $this->tracker->markEnded($currentSession);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $this->done('session_mgmt.ended_all', $endsCurrent);
        }

        if ($action === 'lock') {
            $user = User::findOrFail($request->input('user'));
            if ((int) $user->id === $currentId) {
                return $this->fail('session_mgmt.cannot_lock_self');
            }
            $user->login_locked_until = $this->loginSecurity->lockUntil();
            $user->save();
            $this->tracker->endUser((int) $user->id);

            return $this->done('session_mgmt.locked');
        }

        if ($action === 'unlock') {
            $user = User::findOrFail($request->input('user'));
            $this->loginSecurity->clearFailures($user);

            return $this->done('session_mgmt.unlocked');
        }

        if ($action === 'disable_login') {
            $user = User::findOrFail($request->input('user'));
            if ((int) $user->id === $currentId) {
                return $this->fail('session_mgmt.cannot_disable_self');
            }
            $user->allow_login = 0;
            $user->save();
            $this->tracker->endUser((int) $user->id);

            return $this->done('session_mgmt.login_disabled');
        }

        if ($action === 'enable_login') {
            $user = User::findOrFail($request->input('user'));
            $user->allow_login = 1;
            $user->save();

            return $this->done('session_mgmt.login_enabled');
        }

        if ($action === 'toggle_business') {
            $business = Business::findOrFail($request->input('business'));
            $business->is_active = ! $business->is_active;
            $business->save();

            return $this->done($business->is_active ? 'session_mgmt.business_activated' : 'session_mgmt.business_deactivated');
        }

        return $this->fail('session_mgmt.unknown_action');
    }

    private function done(string $key, bool $redirect = false): array
    {
        return [
            'success' => 1,
            'msg' => __($key),
            'redirect' => $redirect ? route('login') : null,
        ];
    }

    private function fail(string $key): array
    {
        return [
            'success' => 0,
            'msg' => __($key),
        ];
    }

    private function summary(): array
    {
        $since = $this->tracker->activeSince();
        $active = UserSession::whereNull('logged_out_at')->where('last_activity_at', '>=', $since);

        return [
            'active_sessions' => (clone $active)->count(),
            'unique_users' => (clone $active)->distinct()->count('user_id'),
            'locked_users' => User::where('login_locked_until', '>', now())->count(),
            'disabled_logins' => User::where('allow_login', '!=', 1)->count(),
            'active_businesses' => Business::where('is_active', 1)->count(),
            'inactive_businesses' => Business::where('is_active', 0)->count(),
        ];
    }

    private function table(string $view)
    {
        if (in_array($view, ['active_businesses', 'inactive_businesses'], true)) {
            return $this->businessTable($view === 'active_businesses');
        }

        if ($view === 'active_sessions') {
            return $this->sessionTable();
        }

        return $this->userTable($view);
    }

    private function nameSql(): string
    {
        return "TRIM(CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')))";
    }

    private function sessionTable()
    {
        $since = $this->tracker->activeSince();
        $counts = UserSession::select('user_id', DB::raw('COUNT(*) as session_count'))
            ->whereNull('logged_out_at')
            ->where('last_activity_at', '>=', $since)
            ->groupBy('user_id');

        $rows = UserSession::query()
            ->join('users', 'users.id', '=', 'user_sessions.user_id')
            ->leftJoin('business', 'users.business_id', '=', 'business.id')
            ->leftJoinSub($counts, 'session_counts', 'session_counts.user_id', '=', 'users.id')
            ->whereNull('users.deleted_at')
            ->whereNull('user_sessions.logged_out_at')
            ->where('user_sessions.last_activity_at', '>=', $since)
            ->select([
                'user_sessions.id',
                'user_sessions.user_id',
                'user_sessions.ip_address',
                'user_sessions.device',
                'user_sessions.last_route',
                'user_sessions.last_path',
                'user_sessions.last_activity_at',
                'users.username',
                'users.email',
                'users.status',
                'users.allow_login',
                'users.login_locked_until',
                'business.name as business_name',
                'business.is_active as business_active',
                DB::raw($this->nameSql().' as full_name'),
                DB::raw('COALESCE(session_counts.session_count, 1) as session_count'),
            ]);

        return DataTables::of($rows)
            ->filterColumn('user_info', function ($query, $keyword) {
                $this->filterUser($query, $keyword);
            })
            ->filterColumn('business', function ($query, $keyword) {
                $query->where('business.name', 'like', "%{$keyword}%");
            })
            ->orderColumn('user_info', $this->nameSql().' $1')
            ->orderColumn('business', 'business.name $1')
            ->orderColumn('session_info', 'user_sessions.last_activity_at $1')
            ->addColumn('user_info', fn ($row) => $this->userInfo($row))
            ->addColumn('business', fn ($row) => $this->businessInfo($row))
            ->addColumn('session_info', fn ($row) => $this->sessionInfo($row))
            ->addColumn('status', fn ($row) => $this->statusInfo($row))
            ->addColumn('action', function ($row) {
                return $this->menu($this->userActions($row, true));
            })
            ->rawColumns(['user_info', 'business', 'session_info', 'status', 'action'])
            ->make(true);
    }

    private function userTable(string $view)
    {
        $since = $this->tracker->activeSince();
        $counts = UserSession::select('user_id', DB::raw('COUNT(*) as session_count'), DB::raw('MAX(last_activity_at) as last_seen'))
            ->whereNull('logged_out_at')
            ->where('last_activity_at', '>=', $since)
            ->groupBy('user_id');

        $rows = User::query()
            ->leftJoin('business', 'users.business_id', '=', 'business.id')
            ->leftJoinSub($counts, 'session_counts', 'session_counts.user_id', '=', 'users.id')
            ->select([
                'users.id',
                'users.username',
                'users.email',
                'users.status',
                'users.allow_login',
                'users.login_locked_until',
                'business.name as business_name',
                'business.is_active as business_active',
                DB::raw($this->nameSql().' as full_name'),
                DB::raw('COALESCE(session_counts.session_count, 0) as session_count'),
                'session_counts.last_seen',
            ]);

        if ($view === 'locked_users') {
            $rows->where('users.login_locked_until', '>', now());
        } elseif ($view === 'disabled_logins') {
            $rows->where('users.allow_login', '!=', 1);
        }

        $table = DataTables::of($rows)
            ->filterColumn('user_info', function ($query, $keyword) {
                $this->filterUser($query, $keyword);
            })
            ->filterColumn('business', function ($query, $keyword) {
                $query->where('business.name', 'like', "%{$keyword}%");
            })
            ->orderColumn('user_info', $this->nameSql().' $1')
            ->orderColumn('business', 'business.name $1')
            ->orderColumn('session_info', 'session_counts.last_seen $1')
            ->addColumn('user_info', fn ($row) => $this->userInfo($row))
            ->addColumn('business', fn ($row) => $this->businessInfo($row))
            ->addColumn('status', fn ($row) => $this->statusInfo($row))
            ->addColumn('session_info', function ($row) {
                $seen = empty($row->last_seen) ? '—' : Carbon::parse($row->last_seen)->format('Y-m-d H:i:s');

                return e($seen).'<br><span class="label label-info">'.e(__('session_mgmt.sessions_count', ['count' => (int) $row->session_count])).'</span>';
            })
            ->editColumn('login_locked_until', function ($row) {
                return empty($row->login_locked_until) ? '' : Carbon::parse($row->login_locked_until)->format('Y-m-d H:i');
            })
            ->addColumn('action', function ($row) use ($view) {
                $items = [];
                if ($view === 'locked_users') {
                    $items[] = $this->item('unlock', __('session_mgmt.unlock'), $row->id);
                } elseif ($view === 'disabled_logins') {
                    $items[] = $this->item('enable_login', __('session_mgmt.enable_login'), $row->id);
                } else {
                    $items = $this->userActions($row, false);
                }
                if ($view === 'locked_users' && (int) $row->session_count > 0) {
                    $items[] = $this->item('end_user', __('session_mgmt.end_all'), $row->id, __('session_mgmt.confirm_end_all'));
                }

                return $this->menu($items);
            });

        return $table->rawColumns(['user_info', 'business', 'session_info', 'status', 'action'])->make(true);
    }

    private function businessTable(bool $active)
    {
        $counts = DB::table('users')
            ->select('business_id', DB::raw('COUNT(*) as users_count'))
            ->whereNull('deleted_at')
            ->groupBy('business_id');

        $rows = Business::query()
            ->leftJoin('users as owner', 'business.owner_id', '=', 'owner.id')
            ->leftJoinSub($counts, 'user_counts', 'user_counts.business_id', '=', 'business.id')
            ->where('business.is_active', $active ? 1 : 0)
            ->select([
                'business.id',
                'business.name',
                'business.is_active',
                DB::raw("TRIM(CONCAT(COALESCE(owner.surname, ''), ' ', COALESCE(owner.first_name, ''), ' ', COALESCE(owner.last_name, ''))) as owner_name"),
                DB::raw('COALESCE(user_counts.users_count, 0) as users_count'),
            ]);

        return DataTables::of($rows)
            ->filterColumn('owner_name', function ($query, $keyword) {
                $query->whereRaw("CONCAT(COALESCE(owner.surname, ''), ' ', COALESCE(owner.first_name, ''), ' ', COALESCE(owner.last_name, '')) like ?", ["%{$keyword}%"]);
            })
            ->editColumn('name', fn ($row) => e($row->name))
            ->editColumn('owner_name', fn ($row) => e($row->owner_name ?: '—'))
            ->editColumn('users_count', fn ($row) => (int) $row->users_count)
            ->addColumn('status', function ($row) {
                $class = $row->is_active ? 'label-success' : 'label-default';
                $text = $row->is_active ? __('session_mgmt.active') : __('session_mgmt.inactive');

                return '<span class="label '.$class.'">'.e($text).'</span>';
            })
            ->addColumn('action', function ($row) {
                $label = $row->is_active ? __('session_mgmt.deactivate') : __('session_mgmt.activate');

                return $this->menu([
                    $this->item('toggle_business', $label, null, __('session_mgmt.confirm_business'), $row->id),
                ]);
            })
            ->rawColumns(['status', 'action'])
            ->make(true);
    }

    private function filterUser($query, string $keyword): void
    {
        $query->where(function ($inner) use ($keyword) {
            $inner->where('users.username', 'like', "%{$keyword}%")
                ->orWhere('users.email', 'like', "%{$keyword}%")
                ->orWhereRaw($this->nameSql().' like ?', ["%{$keyword}%"]);
        });
    }

    private function userInfo($row): string
    {
        return '<strong>'.e($row->full_name ?: $row->username).'</strong>'
            .'<div class="text-muted">@'.e($row->username).'</div>'
            .'<div class="text-muted">'.e($row->email).'</div>';
    }

    private function businessInfo($row): string
    {
        if (empty($row->business_name)) {
            return '—';
        }
        $active = (int) $row->business_active === 1;
        $class = $active ? 'label-success' : 'label-default';
        $text = $active ? __('session_mgmt.active') : __('session_mgmt.inactive');

        return e($row->business_name).'<br><span class="label '.$class.'">'.e($text).'</span>';
    }

    private function sessionInfo($row): string
    {
        $when = empty($row->last_activity_at) ? '—' : Carbon::parse($row->last_activity_at)->format('Y-m-d H:i:s');
        $page = SessionTracker::pageLabel($row->last_route, $row->last_path);

        return e($when)
            .'<br>'.e($row->ip_address)
            .'<br>'.e($row->device)
            .'<br><i class="fa fa-file-text-o"></i> '.e($page)
            .'<br><span class="label label-info">'.e(__('session_mgmt.sessions_count', ['count' => (int) $row->session_count])).'</span>';
    }

    private function statusInfo($row): string
    {
        $active = $row->status === 'active';
        $allowed = (int) $row->allow_login === 1;
        $user = '<span class="label '.($active ? 'label-success' : 'label-default').'">'.e($active ? __('session_mgmt.active') : __('session_mgmt.inactive')).'</span>';
        $login = '<span class="label '.($allowed ? 'label-success' : 'label-danger').'">'.e($allowed ? __('session_mgmt.login_allowed') : __('session_mgmt.login_disabled_badge')).'</span>';

        return $user.'<br>'.$login;
    }

    private function userActions($row, bool $includeSession): array
    {
        $userId = $includeSession ? (int) $row->user_id : (int) $row->id;
        $self = $userId === (int) auth()->id();
        $items = [];

        if ($includeSession) {
            $items[] = $this->item('end_session', __('session_mgmt.end_session'), $userId, __('session_mgmt.confirm_end'), null, $row->id);
        }
        $items[] = $this->item('end_user', __('session_mgmt.end_all'), $userId, __('session_mgmt.confirm_end_all'));

        if (! $self && ! empty($row->login_locked_until) && Carbon::parse($row->login_locked_until)->isFuture()) {
            $items[] = $this->item('unlock', __('session_mgmt.unlock'), $userId);
        } elseif (! $self) {
            $items[] = $this->item('lock', __('session_mgmt.lock'), $userId, __('session_mgmt.confirm_lock'));
        }

        if (! $self && (int) $row->allow_login === 1) {
            $items[] = $this->item('disable_login', __('session_mgmt.disable_login'), $userId, __('session_mgmt.confirm_disable'));
        } elseif (! $self) {
            $items[] = $this->item('enable_login', __('session_mgmt.enable_login'), $userId);
        }

        return $items;
    }

    private function item(string $action, string $label, ?int $userId = null, ?string $confirm = null, ?int $businessId = null, ?int $sessionId = null): array
    {
        return [
            'action' => $action,
            'label' => $label,
            'user' => $userId,
            'confirm' => $confirm,
            'business' => $businessId,
            'session' => $sessionId,
        ];
    }

    private function menu(array $items): string
    {
        $links = '';
        foreach ($items as $item) {
            if (empty($item['label'])) {
                continue;
            }
            $links .= '<li><a href="#" class="session-action"'
                .' data-action="'.e($item['action']).'"'
                .' data-user="'.e((string) ($item['user'] ?? '')).'"'
                .' data-session="'.e((string) ($item['session'] ?? '')).'"'
                .' data-business="'.e((string) ($item['business'] ?? '')).'"'
                .' data-confirm="'.e((string) ($item['confirm'] ?? '')).'"'
                .'>'.e($item['label']).'</a></li>';
        }

        if ($links === '') {
            return '';
        }

        return '<div class="btn-group">'
            .'<button type="button" class="btn btn-default btn-xs dropdown-toggle" data-toggle="dropdown" aria-expanded="false"><i class="fa fa-ellipsis-v"></i></button>'
            .'<ul class="dropdown-menu">'.$links.'</ul></div>';
    }
}
