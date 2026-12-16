<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashierDevice extends Model
{
    use SoftDeletes;

    // The cashier reports every 3 minutes; two missed reports mean it is offline.
    const ONLINE_MINUTES = 7;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'used_code'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_blocked' => 'boolean',
        'installed_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function linkedBy()
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    public function isLinked()
    {
        return ! empty($this->token_hash);
    }

    /**
     * The API saves last_seen_at in the timezone of the client, while the
     * superadmin pages run in another one.
     */
    public function lastSeen()
    {
        $value = $this->getRawOriginal('last_seen_at');

        return $value ? \Carbon::parse($value, $this->business->time_zone ?? config('app.timezone')) : null;
    }

    public function isOnline()
    {
        $seen = $this->lastSeen();

        return $this->isLinked() && $seen && $seen->gt(\Carbon::now()->subMinutes(self::ONLINE_MINUTES));
    }

    public function canWork()
    {
        return $this->is_active && ! $this->is_blocked;
    }
}
