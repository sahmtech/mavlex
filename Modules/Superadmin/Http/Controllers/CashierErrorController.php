<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\CashierErrorReport;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Errors that happened in the cashier app of any client.
 */
class CashierErrorController extends Controller
{
    protected function authorizeAccess()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeAccess();
        CashierErrorReport::prune();

        $one = function ($key, $allowed, $default = '') use ($request) {
            return in_array($request->input($key), $allowed, true) ? $request->input($key) : $default;
        };
        $filters = [
            'business_id' => (int) $request->input('business_id'),
            'type' => $one('type', CashierErrorReport::TYPES),
            'platform' => $one('platform', ['windows', 'android']),
            'state' => $one('state', ['resolved', 'all'], 'open'),
            'days' => (int) $one('days', ['1', '7', '30'], 0),
            'search' => is_string($request->input('search')) ? trim($request->input('search')) : '',
        ];

        $reports = CashierErrorReport::with(['business:id,name', 'location:id,name', 'device'])
            ->when($filters['business_id'] > 0, function ($query) use ($filters) {
                $query->where('business_id', $filters['business_id']);
            })
            ->when($filters['type'], function ($query, $type) {
                $query->where('type', $type);
            })
            ->when($filters['platform'], function ($query, $platform) {
                $query->where('platform', $platform);
            })
            ->when($filters['state'] == 'open', function ($query) {
                $query->whereNull('resolved_at');
            })
            ->when($filters['state'] == 'resolved', function ($query) {
                $query->whereNotNull('resolved_at');
            })
            ->when($filters['days'], function ($query, $days) {
                $query->where('last_at', '>=', \Carbon::now('UTC')->subDays($days)->toDateTimeString());
            })
            ->when($filters['search'] !== '', function ($query) use ($filters) {
                $query->where('message', 'like', '%'.addcslashes($filters['search'], '%_\\').'%');
            })
            ->orderByDesc('last_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('superadmin::cashier_errors.index', [
            'reports' => $reports,
            'filters' => $filters,
            'businesses' => Business::orderBy('name')->pluck('name', 'id'),
            'open_count' => CashierErrorReport::whereNull('resolved_at')->count(),
        ]);
    }

    public function toggle($id)
    {
        $this->authorizeAccess();
        $report = CashierErrorReport::findOrFail($id);
        $solved = empty($report->resolved_at);
        $report->update([
            'resolved_at' => $solved ? \Carbon::now('UTC')->toDateTimeString() : null,
            'resolved_by' => $solved ? auth()->id() : null,
        ]);

        return back()->with('status', ['success' => 1, 'msg' => __('lang_v1.success')]);
    }
}
