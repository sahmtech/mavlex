<?php

namespace Modules\Superadmin\Entities;

use App\User;
use Illuminate\Database\Eloquent\Model;

class SuperadminCommunicatorRecipient extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'viewed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function log()
    {
        return $this->belongsTo(SuperadminCommunicatorLog::class, 'log_id');
    }

    public static function markViewed($logId, $userId): void
    {
        if (empty($logId) || empty($userId)) {
            return;
        }

        static::where('log_id', $logId)
            ->where('user_id', $userId)
            ->whereNull('viewed_at')
            ->update(['viewed_at' => now()]);
    }
}
