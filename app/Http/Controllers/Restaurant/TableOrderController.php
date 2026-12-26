<?php

namespace App\Http\Controllers\Restaurant;

use App\BusinessLocation;
use App\Http\Controllers\Controller;
use App\Restaurant\TableOrder;
use App\Transaction;
use App\User;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Table orders received from the waiter and cashier apps (read only).
 */
class TableOrderController extends Controller
{
    const STATUS_CLASSES = ['open' => 'bg-aqua', 'in_checkout' => 'bg-yellow', 'paid' => 'bg-green', 'cancelled' => 'bg-red'];

    protected $util;

    public function __construct(Util $util)
    {
        $this->util = $util;
    }

    /** Orders of the business in the branches the user may work in */
    private function orders()
    {
        if (! auth()->user()->can('sell.view') && ! auth()->user()->can('direct_sell.view')) {
            abort(403, 'Unauthorized action.');
        }
        // Chosen in the business settings (modules); the apps' API does not depend on it
        if (! $this->util->isModuleEnabled('table_orders')) {
            abort(403, 'Unauthorized action.');
        }
        $query = TableOrder::where('table_orders.business_id', request()->session()->get('user.business_id'));
        $permitted = auth()->user()->permitted_locations();
        if ($permitted != 'all') {
            $query->whereIn('table_orders.location_id', $permitted);
        }

        return $query;
    }

    private function statusLabel(TableOrder $order)
    {
        $status = $order->isInCheckout() ? 'in_checkout' : $order->status;

        return '<span class="label '.(self::STATUS_CLASSES[$status] ?? 'bg-gray').'">'.e(__('table_orders.status_'.$status)).'</span>';
    }

    public function index()
    {
        $query = $this->orders();

        if (request()->ajax()) {
            $query->join('business_locations as BL', 'BL.id', '=', 'table_orders.location_id')
                ->leftJoin('res_tables as T', 'T.id', '=', 'table_orders.res_table_id')
                ->leftJoin('users as u', 'u.id', '=', DB::raw('COALESCE(table_orders.waiter_id, table_orders.created_by)'))
                ->select(
                    'table_orders.*',
                    'BL.name as location_name',
                    'T.name as table_name',
                    DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''),' ',COALESCE(u.last_name, ''))) as staff"),
                    // The stored total of a cancelled order is zero: show what it was worth
                    DB::raw("IF(table_orders.status = 'cancelled', (SELECT COALESCE(SUM(l.quantity * l.unit_price_inc_tax), 0)
                        FROM table_order_lines l WHERE l.table_order_id = table_orders.id), table_orders.total) as amount")
                );

            foreach (['location_id', 'status', 'source'] as $filter) {
                if (! empty(request()->$filter)) {
                    $query->where('table_orders.'.$filter, request()->$filter);
                }
            }
            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $query->whereBetween(DB::raw('date(table_orders.created_at)'), [request()->start_date, request()->end_date]);
            }

            return DataTables::of($query)
                ->addColumn('action', function ($row) {
                    return '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary btn-modal" data-container=".table_order_modal" data-href="'
                        .action([self::class, 'show'], [$row->id]).'"><i class="fa fa-eye"></i> '.e(__('messages.view')).'</button>';
                })
                ->editColumn('created_at', fn ($row) => $this->util->format_date($row->created_at, true))
                ->editColumn('source', fn ($row) => __('table_orders.source_'.$row->source))
                ->editColumn('status', fn ($row) => $this->statusLabel($row))
                ->editColumn('amount', fn ($row) => '<span class="'.($row->status == 'cancelled' ? 'text-muted' : '').'">'.$this->util->num_f($row->amount, true).'</span>')
                ->filterColumn('staff', fn ($q, $k) => $q->where(DB::raw("CONCAT(COALESCE(u.first_name, ''),' ',COALESCE(u.last_name, ''))"), 'like', "%{$k}%"))
                ->only(['action', 'order_no', 'created_at', 'location_name', 'table_name', 'source', 'staff', 'amount', 'status', 'invoice_no'])
                ->rawColumns(['action', 'status', 'amount'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown(request()->session()->get('user.business_id'), true);
        $statuses = collect(['open', 'paid', 'cancelled'])->mapWithKeys(fn ($s) => [$s => __('table_orders.status_'.$s)]);
        $sources = collect(['waiter', 'cashier'])->mapWithKeys(fn ($s) => [$s => __('table_orders.source_'.$s)]);

        return view('restaurant.table_orders.index', compact('business_locations', 'statuses', 'sources'));
    }

    public function show($id)
    {
        $order = $this->orders()->with(['lines', 'table', 'waiter', 'creator'])->findOrFail($id);
        $location = BusinessLocation::find($order->location_id);
        $logs = DB::table('table_order_logs')->where('table_order_id', $order->id)->orderBy('id')->get();
        $users = User::where('business_id', $order->business_id)->whereIn('id', $logs->pluck('user_id')->filter())->get()->keyBy('id');

        // Invoice numbers can repeat after a device is reset: the invoice is never older than its order
        $invoices = $order->lines->pluck('invoice_no')->filter()->unique()->mapWithKeys(function ($invoice_no) use ($order) {
            return [$invoice_no => Transaction::where('business_id', $order->business_id)
                ->where('location_id', $order->location_id)
                ->where('type', 'sell')
                ->where('invoice_no', $invoice_no)
                ->where('created_at', '>=', $order->created_at)
                ->orderBy('id')
                ->first(['id', 'final_total'])];
        });
        $status = $this->statusLabel($order);

        return view('restaurant.table_orders.show', compact('order', 'location', 'logs', 'users', 'invoices', 'status'));
    }
}
