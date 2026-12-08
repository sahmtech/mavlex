<?php

namespace App\Utils;

use App\System;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class TurnstileUtil
{
    private static ?array $cachedSettings = null;

    public function settings(): array
    {
        if (self::$cachedSettings !== null) {
            return self::$cachedSettings;
        }

        $stored = System::getProperties([
            'enable_turnstile',
            'turnstile_site_key',
            'turnstile_secret_key',
        ], true);

        $value = function (string $key, $default = null) use ($stored) {
            if ($stored instanceof Collection) {
                return $stored->has($key) ? $stored->get($key) : $default;
            }

            return $stored[$key] ?? $default;
        };

        self::$cachedSettings = [
            'enable_turnstile' => (int) $value('enable_turnstile', 0),
            'turnstile_site_key' => trim((string) $value('turnstile_site_key', '')),
            'turnstile_secret_key' => trim((string) $value('turnstile_secret_key', '')),
        ];

        return self::$cachedSettings;
    }

    public function isActive(): bool
    {
        return $this->isActiveFrom($this->settings());
    }

    public function isActiveFrom(array $settings): bool
    {
        return ! empty($settings['enable_turnstile'])
            && trim((string) ($settings['turnstile_site_key'] ?? '')) !== ''
            && trim((string) ($settings['turnstile_secret_key'] ?? '')) !== '';
    }

    public function siteKey(): string
    {
        return $this->settings()['turnstile_site_key'];
    }

    public function verify(?string $token, ?string $remoteIp = null): bool
    {
        $token = trim((string) $token);
        $secret = $this->settings()['turnstile_secret_key'];
        if ($token === '' || $secret === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(8)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $remoteIp,
                ]);
        } catch (\Throwable $e) {
            return false;
        }

        return $this->acceptedResponse($response->json());
    }

    public function acceptedResponse($body): bool
    {
        return is_array($body) && ! empty($body['success']);
    }
}
