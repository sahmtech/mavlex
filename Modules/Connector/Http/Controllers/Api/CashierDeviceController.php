<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\BusinessLocation;
use App\CashierDevice;
use App\Utils\CashierDeviceUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * @group Cashier devices
 * @authenticated
 *
 * APIs used by the cashier app to link itself to a point of sale
 */
class CashierDeviceController extends ApiController
{
    public function __construct(protected CashierDeviceUtil $deviceUtil)
    {
        parent::__construct();
    }

    protected function fail($key)
    {
        return response()->json(['success' => 0, 'reason' => $key, 'msg' => __('cashier_devices.'.$key, [], 'ar')], 422);
    }

    protected function info(Request $request)
    {
        return ['installation_id' => mb_substr(trim((string) $request->input('installation_id')), 0, 64)]
            + $request->only(['device_name', 'platform', 'os_version', 'app_version']);
    }

    protected function describe(CashierDevice $device)
    {
        return [
            'id' => $device->id,
            'business_id' => $device->business_id,
            'name' => $device->name,
            'location_id' => $device->location_id,
            'location_name' => BusinessLocation::where('id', $device->location_id)->value('name'),
            'can_work' => $device->canWork(),
        ];
    }

    /**
     * Link by code. With confirm=0 only the name and the branch are returned.
     *
     * @bodyParam code string required
     * @bodyParam installation_id string required
     * @bodyParam confirm int
     */
    public function link(Request $request)
    {
        $user = Auth::user();
        $info = $this->info($request);
        if ($info['installation_id'] === '') {
            return $this->fail('invalid_code');
        }

        $limiterKey = 'cashier-device-code:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            return $this->fail('too_many_tries');
        }

        $device = $this->deviceUtil->findByCode($user->business_id, $request->input('code'), $info['installation_id']);
        if (empty($device)) {
            RateLimiter::hit($limiterKey, 60);

            return $this->fail('invalid_code');
        }
        RateLimiter::clear($limiterKey);

        if (! $device->canWork()) {
            return $this->fail('api_stopped');
        }
        $permitted = $user->permitted_locations($user->business_id);
        if ($permitted != 'all' && ! in_array($device->location_id, $permitted)) {
            return $this->fail('location_not_permitted');
        }

        $data = ['success' => 1, 'device' => $this->describe($device)];
        if ($request->boolean('confirm')) {
            $token = $this->deviceUtil->link($device, $info, $user->id);
            if (empty($token)) {
                return $this->fail('invalid_code');
            }
            $data['token'] = $device->id.'|'.$token;
        }

        return $this->respond($data);
    }

    /**
     * Record a cashier that was already working before devices existed.
     *
     * @bodyParam location_id int required
     * @bodyParam installation_id string required
     * @bodyParam known int 1 when the cashier was linked before and lost its token: never adds a device
     */
    public function registerExisting(Request $request)
    {
        $user = Auth::user();
        $info = $this->info($request);
        $location = BusinessLocation::where('business_id', $user->business_id)->find($request->input('location_id'));
        if (empty($location) || $info['installation_id'] === '') {
            return $this->fail('location_not_permitted');
        }

        if ($request->boolean('known') && ! CashierDevice::where('business_id', $user->business_id)
            ->where('installation_id', $info['installation_id'])->exists()) {
            return $this->fail('api_unlinked');
        }

        [$device, $token] = $this->deviceUtil->registerExisting($user->business_id, $location->id, $info, $user->id);

        return $this->respond(['success' => 1, 'device' => $this->describe($device), 'token' => $device->id.'|'.$token]);
    }

    /**
     * May this installation keep working? Also records version and last contact.
     */
    public function status(Request $request)
    {
        $business_id = Auth::user()->business_id;
        $device = $this->deviceUtil->fromHeader($request->header('X-Cashier-Device'), $business_id);
        if (empty($device)) {
            return $this->respond(['success' => 1, 'linked' => false, 'business_id' => $business_id]);
        }
        $this->deviceUtil->seen($device, $this->info($request));

        return $this->respond(['success' => 1, 'linked' => true, 'device' => $this->describe($device)]);
    }
}
