<?php

namespace App\Http\Controllers;

use App\CashierDevice;
use App\Utils\CashierDeviceUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cashier devices tab of the business locations page.
 */
class CashierDeviceController extends Controller
{
    public function __construct(protected CashierDeviceUtil $deviceUtil, protected ModuleUtil $moduleUtil)
    {
    }

    protected function authorizeAccess()
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        return request()->session()->get('user.business_id');
    }

    protected function find($id, $business_id)
    {
        $permitted = auth()->user()->permitted_locations();

        return CashierDevice::where('business_id', $business_id)
            ->when($permitted != 'all', function ($query) use ($permitted) {
                $query->whereIn('location_id', $permitted);
            })
            ->findOrFail($id);
    }

    protected function result($success, $key)
    {
        return response()->json(['success' => $success, 'msg' => __('cashier_devices.'.$key)]);
    }

    /**
     * The table, loaded by ajax inside the tab.
     */
    public function index()
    {
        $business_id = $this->authorizeAccess();
        $permitted = auth()->user()->permitted_locations();

        $devices = CashierDevice::where('business_id', $business_id)
            ->when($permitted != 'all', function ($query) use ($permitted) {
                $query->whereIn('location_id', $permitted);
            })
            ->with(['location:id,name', 'linkedBy:id,surname,first_name,last_name', 'business:id,time_zone'])
            ->orderBy('location_id')->orderBy('id')
            ->get();

        return view('cashier_device.partials.table', [
            'devices' => $devices,
            'limit' => $this->deviceUtil->limit($business_id),
            'used' => $this->deviceUtil->count($business_id),
        ]);
    }

    public function store(Request $request)
    {
        $business_id = $this->authorizeAccess();
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->result(false, 'no_subscription');
        }
        [$name, $location_id] = $this->input($request, $business_id);
        if (is_null($name)) {
            return $this->result(false, 'fill_fields');
        }

        $device = $this->deviceUtil->create($business_id, $location_id, $name, auth()->id());

        return empty($device) ? $this->result(false, 'limit_reached') : $this->result(true, 'added');
    }

    public function update(Request $request, $id)
    {
        $business_id = $this->authorizeAccess();
        $device = $this->find($id, $business_id);
        [$name, $location_id] = $this->input($request, $business_id);
        if (is_null($name)) {
            return $this->result(false, 'fill_fields');
        }

        $moved = $device->location_id != $location_id;
        $device->update(['name' => $name, 'location_id' => $location_id]);
        $this->deviceUtil->log($device, $moved ? 'moved' : 'renamed', $name, auth()->id());

        return $this->result(true, $moved && $device->isLinked() ? 'moved' : 'updated');
    }

    protected function input(Request $request, $business_id)
    {
        $name = mb_substr(trim((string) $request->input('name')), 0, 100);
        $location_id = $request->input('location_id');
        $locations = $this->deviceUtil->locationsFor(auth()->user(), $business_id);

        return $name === '' || ! $locations->has($location_id) ? [null, null] : [$name, $location_id];
    }

    public function toggle($id)
    {
        $device = $this->find($id, $this->authorizeAccess());
        $device->update(['is_active' => ! $device->is_active]);
        $this->deviceUtil->log($device, $device->is_active ? 'activated' : 'stopped', null, auth()->id());

        return $this->result(true, $device->is_active ? 'activated' : 'stopped');
    }

    public function unlink($id)
    {
        $device = $this->find($id, $this->authorizeAccess());
        if (! $device->isLinked()) {
            return $this->result(false, 'not_linked');
        }
        DB::transaction(function () use ($device) {
            $this->deviceUtil->unlink($device, auth()->id());
        });

        return $this->result(true, 'unlinked');
    }

    /**
     * The device is archived, not deleted, and its place is freed.
     */
    public function destroy($id)
    {
        $device = $this->find($id, $this->authorizeAccess());
        if ($device->isLinked()) {
            return $this->result(false, 'unlink_first');
        }
        // A device blocked by the superadmin cannot be replaced by a new one.
        if ($device->is_blocked) {
            return $this->result(false, 'blocked_by_support');
        }
        $this->deviceUtil->log($device, 'archived', $device->name, auth()->id());
        $device->update(['pairing_code' => null]);
        $device->delete();

        return $this->result(true, 'archived');
    }
}
