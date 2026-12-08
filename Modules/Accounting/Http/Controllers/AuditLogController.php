<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAuditLog;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Yajra\DataTables\Facades\DataTables;

/**
 * Read-only accounting audit trail: who created, changed, reversed or cancelled what, and when.
 */
class AuditLogController extends Controller
{
    use AuthorizesAccounting;

    public const ACTIONS = ['created', 'updated', 'reversed', 'reversal_created', 'replaced', 'deleted', 'cancelled',
        'disposed', 'completed', 'approved', 'period_closed', 'period_reopened'];

    public const ENTITIES = ['entry', 'auto_entry', 'voucher', 'period', 'fixed_asset', 'bank_reconciliation', 'stock_count'];

    public function index()
    {
        $this->authorizeAccounting(['accounting.audit_log']);
        $business_id = $this->accountingBusinessId();

        if (request()->ajax()) {
            $query = AccountingAuditLog::where('accounting_audit_logs.business_id', $business_id)
                ->leftJoin('users as u', 'u.id', '=', 'accounting_audit_logs.user_id')
                ->select('accounting_audit_logs.*', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as user_name"));

            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $query->whereDate('accounting_audit_logs.created_at', '>=', request()->start_date)
                    ->whereDate('accounting_audit_logs.created_at', '<=', request()->end_date);
            }
            foreach (['action', 'entity', 'user_id'] as $filter) {
                if (! empty(request()->$filter)) {
                    $query->where('accounting_audit_logs.'.$filter, request()->$filter);
                }
            }

            $util = app(\App\Utils\Util::class);

            return DataTables::of($query)
                ->editColumn('created_at', fn ($row) => $util->format_date($row->created_at, true))
                ->editColumn('action', fn ($row) => e(__('accounting::lang.audit_action_'.$row->action)))
                ->editColumn('entity', fn ($row) => e(__('accounting::lang.audit_entity_'.$row->entity)))
                ->editColumn('ref_no', fn ($row) => e($row->ref_no))
                ->editColumn('description', fn ($row) => e($row->description))
                ->editColumn('user_name', fn ($row) => e($row->user_name ?: __('accounting::lang.audit_system')))
                ->addColumn('details', function ($row) {
                    if (empty($row->old_values) && empty($row->new_values)) {
                        return '';
                    }
                    $data = e(json_encode(['old' => $row->old_values, 'new' => $row->new_values], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

                    return '<button type="button" class="btn btn-xs btn-default audit_details" data-details="'.$data.'"><i class="fas fa-search"></i> '
                        .e(__('accounting::lang.audit_details')).'</button>';
                })
                ->filterColumn('user_name', function ($q, $keyword) {
                    $q->whereRaw("CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->rawColumns(['details'])
                ->make(true);
        }

        $users = AccountingAuditLog::where('accounting_audit_logs.business_id', $business_id)
            ->join('users as u', 'u.id', '=', 'accounting_audit_logs.user_id')
            ->distinct()
            ->get(['u.id', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as name")])
            ->pluck('name', 'id');
        $actions = collect(self::ACTIONS)->mapWithKeys(fn ($a) => [$a => __('accounting::lang.audit_action_'.$a)]);
        $entities = collect(self::ENTITIES)->mapWithKeys(fn ($e) => [$e => __('accounting::lang.audit_entity_'.$e)]);

        return view('accounting::audit_log.index', compact('users', 'actions', 'entities'));
    }
}
