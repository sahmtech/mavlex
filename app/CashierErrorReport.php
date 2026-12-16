<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class CashierErrorReport extends Model
{
    const TYPES = ['crash', 'upload', 'print', 'backup'];

    const KEEP_DAYS = 90;

    public $timestamps = false;

    protected $guarded = ['id'];

    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function device()
    {
        return $this->belongsTo(CashierDevice::class, 'cashier_device_id')->withTrashed();
    }

    /**
     * Dates are stored in UTC; show them in the timezone of the page.
     */
    public function local($column)
    {
        $value = $this->getRawOriginal($column);

        return $value ? \Carbon::parse($value, 'UTC')->setTimezone(date_default_timezone_get()) : null;
    }

    public static function prune()
    {
        static::where('last_at', '<', \Carbon::now('UTC')->subDays(self::KEEP_DAYS)->toDateTimeString())->delete();
    }
}
