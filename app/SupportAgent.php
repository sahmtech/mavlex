<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * Employees of the support team: they see and answer the tickets of every business, and nothing else of
 * the superadmin pages. Only the superadmin chooses them.
 */
class SupportAgent extends Model
{
    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function allows(?User $user): bool
    {
        return ! empty($user) && ($user->can('superadmin') || static::where('user_id', $user->id)->exists());
    }

    public static function superadmins()
    {
        $usernames = array_filter(array_map('trim', explode(',', (string) config('constants.administrator_usernames'))));

        return User::whereIn('username', $usernames)->where('status', 'active')->get();
    }

    /** Only colleagues of the superadmin, so that a client can never be chosen by mistake */
    public static function candidates()
    {
        return User::whereIn('business_id', static::superadmins()->pluck('business_id'))
            ->where('status', 'active')->where('allow_login', 1)
            ->orderBy('username')->get()
            ->reject(fn (User $user) => $user->can('superadmin'))
            ->values();
    }
}
