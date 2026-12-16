<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\CashierDevice;
use App\Utils\CashierDeviceUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Cashier devices of all clients: own limit per client, block and unblock.
 */
class CashierDeviceController extends Controller
{
    public function __construct(protected CashierDeviceUtil $deviceUtil)
    {
    }

    protected function authorizeAccess()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeAccess();
        $business_id = (int) $request->input('business_id');

        $devices = CashierDevice::with(['business:id,name,time_zone', 'location:id,name'])
            ->when($business_id > 0, function ($query) use ($business_id) {
                $query->where('business_id', $business_id);
            })
            ->orderBy('business_id')->orderBy('id')
            ->paginate(50)->withQueryString();

        $client = $business_id > 0 ? Business::find($business_id, ['id', 'name', 'cashier_device_limit']) : null;

        return view('superadmin::cashier_devices.index', [
            'businesses' => Business::orderBy('name')->pluck('name', 'id'),
            'devices' => $devices,
            'client' => $client,
            'limit' => $client ? $this->deviceUtil->limit($client->id) : 0,
            'used' => $client ? $this->deviceUtil->count($client->id) : 0,
            'unlinks' => $client ? \DB::table('cashier_device_logs')->where('business_id', $client->id)
                ->where('action', 'unlinked')->where('created_at', '>=', \Carbon::now()->subDays(30))->count() : 0,
        ]);
    }

    public function updateLimit(Request $request, $business_id)
    {
        $this->authorizeAccess();
        $limit = trim((string) $request->input('cashier_device_limit'));
        Business::where('id', $business_id)->update([
            'cashier_device_limit' => $limit === '' ? null : min(100000, max(0, (int) $limit)),
        ]);

        return back()->with('status', ['success' => 1, 'msg' => __('lang_v1.success')]);
    }

    public function toggleBlock($id)
    {
        $this->authorizeAccess();
        $device = CashierDevice::findOrFail($id);
        $device->update(['is_blocked' => ! $device->is_blocked]);
        $this->deviceUtil->log($device, $device->is_blocked ? 'blocked' : 'unblocked', null, auth()->id());

        return back()->with('status', ['success' => 1, 'msg' => __('lang_v1.success')]);
    }
}
