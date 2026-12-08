<?php

namespace Modules\Superadmin\Http\Controllers;

use App\User;
use App\Utils\LoginSecurityUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class LoginSecurityController extends Controller
{
    public function __construct(protected ModuleUtil $moduleUtil, protected LoginSecurityUtil $loginSecurity)
    {
    }

    public function index()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $users = User::leftJoin('business', 'users.business_id', '=', 'business.id')
                ->where('users.login_locked_until', '>', now())
                ->select([
                    'users.id',
                    'users.username',
                    DB::raw("TRIM(CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, ''))) as name"),
                    'business.name as business_name',
                    'users.login_locked_until',
                ]);

            return DataTables::of($users)
                ->filterColumn('name', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->orderColumn('name', "TRIM(CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, ''))) $1")
                ->editColumn('login_locked_until', function ($row) {
                    return empty($row->login_locked_until)
                        ? ''
                        : \Carbon\Carbon::parse($row->login_locked_until)->format('Y-m-d H:i');
                })
                ->addColumn('action', function ($row) {
                    $url = route('superadmin.locked-users.unlock', $row->id);

                    return '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-success unlock-user" data-href="'.$url.'">'.e(__('login_security.unlock')).'</button>';
                })
                ->rawColumns(['action'])
                ->make(true);
        }

        return view('superadmin::login_security.locked_users');
    }

    public function unlock($id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $user = User::findOrFail($id);
        $this->loginSecurity->clearFailures($user);

        return [
            'success' => 1,
            'msg' => __('login_security.unlocked'),
        ];
    }

    public function syncDisposableEmails(Request $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        try {
            $count = $this->loginSecurity->syncDisposableDomains();

            return [
                'success' => 1,
                'msg' => __('login_security.sync_success', ['count' => $count]),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return [
                'success' => 0,
                'msg' => __('login_security.sync_failed'),
            ];
        }
    }
}
