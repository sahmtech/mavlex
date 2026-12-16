<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\CashierDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CashierDeviceUtil extends Util
{
    /**
     * How many devices this client may have. 0 = unlimited.
     */
    public function limit($business_id)
    {
        $own = Business::where('id', $business_id)->value('cashier_device_limit');
        if (! is_null($own)) {
            return (int) $own;
        }

        if (app(ModuleUtil::class)->isSuperadminInstalled()) {
            $subscription = \Modules\Superadmin\Entities\Subscription::active_subscription($business_id);

            return (int) ($subscription->package_details['cashier_device_count'] ?? 0);
        }

        return 0;
    }

    /**
     * Stopped devices count too, otherwise switching between them would bypass the limit.
     */
    public function count($business_id)
    {
        return CashierDevice::where('business_id', $business_id)->count();
    }

    public function isLimitReached($business_id)
    {
        $limit = $this->limit($business_id);

        return $limit > 0 && $this->count($business_id) >= $limit;
    }

    /**
     * Add a device that waits for an installation. Returns null when the limit is reached.
     */
    public function create($business_id, $location_id, $name, $user_id)
    {
        return DB::transaction(function () use ($business_id, $location_id, $name, $user_id) {
            // Two adds at the same moment must not both pass the limit.
            Business::where('id', $business_id)->lockForUpdate()->first(['id']);
            if ($this->isLimitReached($business_id)) {
                return null;
            }

            $device = CashierDevice::create([
                'business_id' => $business_id,
                'location_id' => $location_id,
                'name' => $name,
                'pairing_code' => $this->newCode($business_id),
                'created_by' => $user_id,
            ]);
            $this->log($device, 'created', $name, $user_id);

            return $device;
        });
    }

    public function newCode($business_id)
    {
        do {
            $code = (string) random_int(10000000, 99999999);
            $taken = CashierDevice::withTrashed()->where('business_id', $business_id)
                ->where(function ($query) use ($code) {
                    $query->where('pairing_code', $code)->orWhere('used_code', $code);
                })->exists();
        } while ($taken);

        return $code;
    }

    /**
     * The device this code belongs to. The same installation may repeat the
     * code it used, in case the reply was lost on the way.
     */
    public function findByCode($business_id, $code, $installation_id = null)
    {
        $code = preg_replace('/\D/', '', (string) $code);
        if ($code === '') {
            return null;
        }

        $device = CashierDevice::where('business_id', $business_id)->where('pairing_code', $code)->first();
        if (empty($device) && ! empty($installation_id)) {
            $device = CashierDevice::where('business_id', $business_id)
                ->where('used_code', $code)
                ->where('installation_id', $installation_id)
                ->first();
        }

        return $device;
    }

    /**
     * Bind an installation to the device and return the token it must send.
     */
    public function link(CashierDevice $device, array $info, $user_id)
    {
        return DB::transaction(function () use ($device, $info, $user_id) {
            $device = CashierDevice::whereKey($device->id)->lockForUpdate()->first();
            $repeated = $device->isLinked();
            if ($repeated && $device->installation_id !== $info['installation_id']) {
                return null;
            }

            // One installation works as one device.
            $others = CashierDevice::where('business_id', $device->business_id)
                ->where('installation_id', $info['installation_id'])
                ->where('id', '!=', $device->id)
                ->get();
            foreach ($others as $other) {
                $this->unlink($other, $user_id, 'linked to: '.$device->name);
            }

            $token = Str::random(60);
            $device->fill($this->installationInfo($info));
            $device->installation_id = $info['installation_id'];
            $device->token_hash = hash('sha256', $token);
            $device->used_code = $device->pairing_code ?: $device->used_code;
            $device->pairing_code = null;
            $device->linked_by = $user_id;
            $device->last_seen_at = \Carbon::now();
            $device->last_ip = request()->ip();
            if (! $repeated) {
                $device->installed_at = \Carbon::now();
            }
            $device->save();

            if (! $repeated) {
                $this->log($device, 'linked', trim($device->device_name.' '.$device->platform.' '.$device->app_version), $user_id);
            }

            return $token;
        });
    }

    /**
     * A cashier that was already working before devices existed: it is recorded
     * without a code and even above the limit, so no client stops after updating.
     */
    public function registerExisting($business_id, $location_id, array $info, $user_id)
    {
        return DB::transaction(function () use ($business_id, $location_id, $info, $user_id) {
            Business::where('id', $business_id)->lockForUpdate()->first(['id']);
            $device = CashierDevice::where('business_id', $business_id)
                ->where('installation_id', $info['installation_id'])
                ->first();
            if (empty($device)) {
                $number = $this->count($business_id) + 1;
                $device = CashierDevice::create([
                    'business_id' => $business_id,
                    'location_id' => $location_id,
                    'name' => __('cashier_devices.auto_name', ['number' => $number]),
                    'source' => 'auto',
                    'installation_id' => $info['installation_id'],
                    'created_by' => $user_id,
                ]);
            }

            return [$device->refresh(), $this->link($device, $info, $user_id)];
        });
    }

    public function unlink(CashierDevice $device, $user_id, $details = null)
    {
        $details = $details ?: trim($device->device_name.' '.$device->platform);
        $device->fill([
            'installation_id' => null,
            'token_hash' => null,
            'used_code' => null,
            'device_name' => null,
            'platform' => null,
            'os_version' => null,
            'app_version' => null,
            'installed_at' => null,
            'linked_by' => null,
            'last_seen_at' => null,
            'last_ip' => null,
            'pairing_code' => $this->newCode($device->business_id),
        ])->save();
        $this->log($device, 'unlinked', $details, $user_id);
    }

    /**
     * The device named by the X-Cashier-Device header ("id|token").
     */
    public function fromHeader($header, $business_id)
    {
        [$id, $token] = array_pad(explode('|', (string) $header, 2), 2, '');
        if (! ctype_digit($id) || $token === '') {
            return null;
        }
        $device = CashierDevice::where('business_id', $business_id)->find($id);
        if (empty($device) || empty($device->token_hash) || ! hash_equals($device->token_hash, hash('sha256', $token))) {
            return null;
        }

        return $device;
    }

    public function seen(CashierDevice $device, array $info = [])
    {
        $device->fill(array_filter($this->installationInfo($info)));
        $device->last_seen_at = \Carbon::now();
        $device->last_ip = request()->ip();
        $device->save();
    }

    public function installationInfo(array $info)
    {
        $limits = ['device_name' => 191, 'platform' => 50, 'os_version' => 191, 'app_version' => 50];
        $clean = [];
        foreach ($limits as $key => $length) {
            if (isset($info[$key]) && is_scalar($info[$key])) {
                $clean[$key] = mb_substr(trim((string) $info[$key]), 0, $length);
            }
        }

        return $clean;
    }

    public function log(CashierDevice $device, $action, $details = null, $user_id = null)
    {
        DB::table('cashier_device_logs')->insert([
            'cashier_device_id' => $device->id,
            'business_id' => $device->business_id,
            'action' => $action,
            'details' => $details ? mb_substr($details, 0, 500) : null,
            'user_id' => $user_id,
            'created_at' => \Carbon::now(),
        ]);
    }

    public function locationsFor($user, $business_id)
    {
        $permitted = $user->permitted_locations($business_id);

        return BusinessLocation::where('business_id', $business_id)->Active()
            ->when($permitted != 'all', function ($query) use ($permitted) {
                $query->whereIn('id', $permitted);
            })
            ->pluck('name', 'id');
    }
}
