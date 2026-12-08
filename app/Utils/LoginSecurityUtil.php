<?php

namespace App\Utils;

use App\Exceptions\DisposableEmailException;
use App\System;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class LoginSecurityUtil
{
    private static ?array $cachedSettings = null;

    public function settings(): array
    {
        if (self::$cachedSettings !== null) {
            return self::$cachedSettings;
        }

        $stored = System::getProperties([
            'enable_user_lock',
            'maximum_login_attempts',
            'force_email_verification',
            'lock_duration',
            'lock_duration_unit',
            'prevent_disposable_emails',
        ], true);

        $value = function (string $key, $default = null) use ($stored) {
            if ($stored instanceof Collection) {
                return $stored->has($key) ? $stored->get($key) : $default;
            }

            return $stored[$key] ?? $default;
        };

        $unit = $value('lock_duration_unit', 'minutes');
        if (! in_array($unit, ['minutes', 'hours', 'days'], true)) {
            $unit = 'minutes';
        }

        self::$cachedSettings = [
            'enable_user_lock' => (int) $value('enable_user_lock', 0),
            'maximum_login_attempts' => max(1, (int) ($value('maximum_login_attempts', 4) ?: 4)),
            'force_email_verification' => (int) $value('force_email_verification', 0),
            'lock_duration' => max(1, (int) ($value('lock_duration', 20) ?: 20)),
            'lock_duration_unit' => $unit,
            'prevent_disposable_emails' => (int) $value('prevent_disposable_emails', 0),
        ];

        return self::$cachedSettings;
    }

    public function forgetCachedSettings(): void
    {
        self::$cachedSettings = null;
    }

    public function isLockEnabled(): bool
    {
        return ! empty($this->settings()['enable_user_lock']);
    }

    public function requiresEmailVerification(): bool
    {
        return ! empty($this->settings()['force_email_verification']);
    }

    public function preventsDisposableEmails(): bool
    {
        return ! empty($this->settings()['prevent_disposable_emails']);
    }

    public function maxAttempts(): int
    {
        return (int) $this->settings()['maximum_login_attempts'];
    }

    public function shouldLock(int $attempts, int $max): bool
    {
        return $attempts >= max(1, $max);
    }

    public function lockUntil(): Carbon
    {
        $settings = $this->settings();

        return $this->lockUntilFrom((int) $settings['lock_duration'], $settings['lock_duration_unit'], now());
    }

    public function lockUntilFrom(int $duration, string $unit, Carbon $from): Carbon
    {
        $until = $from->copy();
        $duration = max(1, $duration);

        if ($unit === 'hours') {
            return $until->addHours($duration);
        }

        if ($unit === 'days') {
            return $until->addDays($duration);
        }

        return $until->addMinutes($duration);
    }

    public function isLocked(User $user): bool
    {
        if (empty($user->login_locked_until)) {
            return false;
        }

        if (now()->gte(Carbon::parse($user->login_locked_until))) {
            $this->clearFailures($user);

            return false;
        }

        return true;
    }

    public function registerFailure(User $user): bool
    {
        if (! $this->isLockEnabled() || $this->isLocked($user)) {
            return $this->isLocked($user);
        }

        $user->failed_login_attempts = (int) $user->failed_login_attempts + 1;
        $locked = $this->shouldLock((int) $user->failed_login_attempts, $this->maxAttempts());
        if ($locked) {
            $user->login_locked_until = $this->lockUntil();
        }
        $user->save();

        return $locked;
    }

    public function clearFailures(User $user): void
    {
        if ((int) $user->failed_login_attempts === 0 && empty($user->login_locked_until)) {
            return;
        }

        $user->failed_login_attempts = 0;
        $user->login_locked_until = null;
        $user->save();
    }

    public function mustVerifyEmail(User $user): bool
    {
        return $this->requiresEmailVerification() && empty($user->email_verified_at);
    }

    public function emailDomain(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));
        if (! str_contains($email, '@')) {
            return null;
        }

        $domain = substr(strrchr($email, '@'), 1);
        $domain = trim($domain, ". \t\n\r\0\x0B");

        return $domain !== '' ? $domain : null;
    }

    public function isListedDomain(?string $domain, array $blocked): bool
    {
        if ($domain === null || $domain === '') {
            return false;
        }

        return in_array(strtolower($domain), $blocked, true);
    }

    public function builtinDisposableDomains(): array
    {
        return [
            'mailinator.com',
            'guerrillamail.com',
            'guerrillamailblock.com',
            'sharklasers.com',
            'tempmail.com',
            'temp-mail.org',
            '10minutemail.com',
            'yopmail.com',
            'trashmail.com',
            'getnada.com',
            'dispostable.com',
            'maildrop.cc',
            'fakeinbox.com',
            'throwawaymail.com',
        ];
    }

    public function isDisposable(?string $email): bool
    {
        if (! $this->preventsDisposableEmails()) {
            return false;
        }

        $domain = $this->emailDomain($email);
        if ($domain === null) {
            return false;
        }

        if ($this->isListedDomain($domain, $this->builtinDisposableDomains())) {
            return true;
        }

        return DB::table('disposable_email_domains')->where('domain', $domain)->exists();
    }

    public function assertEmailAllowed(?string $email): void
    {
        if ($this->isDisposable($email)) {
            throw new DisposableEmailException(__('login_security.disposable_email'));
        }
    }

    public function syncDisposableDomains(): int
    {
        $response = Http::timeout(30)
            ->accept('text/plain')
            ->get('https://raw.githubusercontent.com/disposable-email-domains/disposable-email-domains/master/disposable_email_blocklist.conf');

        if (! $response->successful()) {
            throw new \RuntimeException(__('login_security.sync_failed'));
        }

        $domains = [];
        foreach (preg_split('/\r\n|\n|\r/', $response->body()) as $line) {
            $line = strtolower(trim($line));
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $line)) {
                $domains[$line] = true;
            }
        }

        $domains = array_keys($domains);
        DB::transaction(function () use ($domains) {
            DB::table('disposable_email_domains')->delete();
            foreach (array_chunk($domains, 500) as $chunk) {
                $rows = [];
                foreach ($chunk as $domain) {
                    $rows[] = ['domain' => $domain];
                }
                if (! empty($rows)) {
                    DB::table('disposable_email_domains')->insert($rows);
                }
            }
        });

        return count($domains);
    }
}
