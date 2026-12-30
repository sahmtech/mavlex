<?php

namespace App\Utils;

use App\System;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class TwoFactorUtil
{
    private static ?array $cachedSettings = null;

    public function settings(): array
    {
        if (self::$cachedSettings !== null) {
            return self::$cachedSettings;
        }

        $keys = [
            'enable_2fa',
            'force_2fa',
            'recommend_2fa',
            'force_otp_after_social_login',
            'allow_disable_2fa',
            'disable_2fa_duration',
            'disable_2fa_unit',
            'force_2fa_after_date',
        ];

        $stored = System::getProperties($keys, true);
        $value = function (string $key, $default = null) use ($stored) {
            if ($stored instanceof Collection) {
                return $stored->has($key) ? $stored->get($key) : $default;
            }

            return $stored[$key] ?? $default;
        };

        $unit = $value('disable_2fa_unit', 'minutes');
        if (! in_array($unit, ['minutes', 'hours', 'days'], true)) {
            $unit = 'minutes';
        }

        self::$cachedSettings = [
            'enable_2fa' => (int) $value('enable_2fa', 0),
            'force_2fa' => (int) $value('force_2fa', 0),
            'recommend_2fa' => (int) $value('recommend_2fa', 0),
            'force_otp_after_social_login' => (int) $value('force_otp_after_social_login', 0),
            'allow_disable_2fa' => (int) $value('allow_disable_2fa', 0),
            'disable_2fa_duration' => max(1, (int) ($value('disable_2fa_duration', 30) ?: 30)),
            'disable_2fa_unit' => $unit,
            'force_2fa_after_date' => (string) $value('force_2fa_after_date', ''),
        ];

        return self::$cachedSettings;
    }

    public function forgetCachedSettings(): void
    {
        self::$cachedSettings = null;
    }

    public function isEnabled(): bool
    {
        return ! empty($this->settings()['enable_2fa']);
    }

    public function hasConfirmed(User $user): bool
    {
        return ! empty($user->two_factor_confirmed_at) && $this->decryptSecret($user) !== null;
    }

    public function isPaused(User $user): bool
    {
        if (empty($user->two_factor_disabled_until)) {
            return false;
        }

        return now()->lt(Carbon::parse($user->two_factor_disabled_until));
    }

    public function needsChallenge(User $user): bool
    {
        return $this->isEnabled() && $this->hasConfirmed($user) && ! $this->isPaused($user);
    }

    public function mustSetup(User $user): bool
    {
        if (! $this->isEnabled() || $this->hasConfirmed($user)) {
            return false;
        }

        $settings = $this->settings();
        if (! empty($settings['force_2fa'])) {
            return true;
        }

        if ($settings['force_2fa_after_date'] === '') {
            return false;
        }

        try {
            return now()->gte(Carbon::parse($settings['force_2fa_after_date']));
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function notice(User $user): ?string
    {
        if (! $this->isEnabled() || $this->hasConfirmed($user)) {
            return null;
        }

        if (request()->is('user/two-factor', 'user/two-factor/*')) {
            return null;
        }

        if ($this->mustSetup($user) || ! empty($this->settings()['recommend_2fa'])) {
            return __('two_factor.recommend_banner');
        }

        return null;
    }

    public function pauseUntil(): Carbon
    {
        $settings = $this->settings();

        return $this->pauseUntilFrom(
            (int) $settings['disable_2fa_duration'],
            $settings['disable_2fa_unit'],
            now()
        );
    }

    public function pauseUntilFrom(int $duration, string $unit, Carbon $from): Carbon
    {
        $duration = max(1, $duration);
        $until = $from->copy();

        if ($unit === 'hours') {
            return $until->addHours($duration);
        }

        if ($unit === 'days') {
            return $until->addDays($duration);
        }

        return $until->addMinutes($duration);
    }

    public function redirectPath(User $user): string
    {
        if (! $user->can('superadmin') && ! $user->can('dashboard.data') && $user->can('sell.create')) {
            return '/pos/create';
        }

        if ($user->user_type == 'user_customer') {
            return '/contact/contact-dashboard';
        }

        return '/home';
    }

    public function generateSecret(int $length = 16): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $secret;
    }

    public function provisioningUri(User $user, string $secret): string
    {
        $issuer = (string) config('app.name', 'Mavlex');
        $label = rawurlencode($issuer.':'.$user->username);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'digits' => 6,
            'period' => 30,
        ], '', '&', PHP_QUERY_RFC3986);

        return 'otpauth://totp/'.$label.'?'.$query;
    }

    public function encryptSecret(string $secret): string
    {
        return Crypt::encryptString($secret);
    }

    public function decryptSecret(User $user): ?string
    {
        if (empty($user->two_factor_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString($user->two_factor_secret);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function codeAt(string $secret, int $timestamp): string
    {
        $counter = intdiv($timestamp, 30);

        return $this->codeForCounter($secret, $counter);
    }

    public function verifyCode(string $secret, string $code, ?int $timestamp = null, int $window = 1): bool
    {
        return $this->matchingTimestep($secret, $code, $timestamp, $window) !== null;
    }

    public function matchingTimestep(string $secret, string $code, ?int $timestamp = null, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', (string) $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $timestamp = $timestamp ?? time();
        $counter = intdiv($timestamp, 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $counter + $offset;
            if ($step < 0) {
                continue;
            }

            if (hash_equals($this->codeForCounter($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public function verifyUserCode(User $user, string $code): bool
    {
        $secret = $this->decryptSecret($user);
        if ($secret === null) {
            return false;
        }

        $step = $this->matchingTimestep($secret, $code);
        if ($step === null) {
            return false;
        }

        if ($user->two_factor_last_timestep !== null && $step <= (int) $user->two_factor_last_timestep) {
            return false;
        }

        $user->two_factor_last_timestep = $step;
        $user->save();

        return true;
    }

    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $left = strtoupper(substr(bin2hex(random_bytes(4)), 0, 4));
            $right = strtoupper(substr(bin2hex(random_bytes(4)), 0, 4));
            $codes[] = $left.'-'.$right;
        }

        return $codes;
    }

    public function hashedRecoveryCodes(array $codes): string
    {
        $hashes = [];
        foreach ($codes as $code) {
            $hashes[] = Hash::make($this->normalizeRecoveryCode($code));
        }

        return json_encode($hashes);
    }

    public function normalizeRecoveryCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $normalized = $this->normalizeRecoveryCode($code);
        if (strlen($normalized) < 8) {
            return false;
        }

        $hashes = json_decode((string) $user->two_factor_recovery_codes, true);
        if (! is_array($hashes)) {
            return false;
        }

        foreach ($hashes as $index => $hash) {
            if (! is_string($hash) || ! Hash::check($normalized, $hash)) {
                continue;
            }

            unset($hashes[$index]);
            $user->two_factor_recovery_codes = json_encode(array_values($hashes));
            $user->save();

            return true;
        }

        return false;
    }

    public function clear(User $user): void
    {
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_disabled_until = null;
        $user->two_factor_last_timestep = null;
        $user->save();
    }

    public function codeForCounter(string $secret, int $counter): string
    {
        $binaryCounter = pack('N', ($counter >> 32) & 0xFFFFFFFF).pack('N', $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $binaryCounter, $this->base32Decode($secret), true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function base32Decode(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper((string) preg_replace('/[^A-Z2-7]/i', '', $secret));
        $bits = '';
        $output = '';

        $length = strlen($secret);
        for ($i = 0; $i < $length; $i++) {
            $position = strpos($alphabet, $secret[$i]);
            if ($position === false) {
                continue;
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr(bindec($byte));
            }
        }

        return $output;
    }
}
