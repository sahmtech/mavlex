<?php

namespace App\Utils;

use App\System;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MaintenanceModeUtil
{
    private static ?array $cachedSettings = null;

    public function settings(): array
    {
        if (self::$cachedSettings !== null) {
            return self::$cachedSettings;
        }

        $stored = System::getProperties([
            'maintenance_mode',
            'enable_maintenance_countdown',
            'maintenance_duration',
            'maintenance_duration_unit',
            'maintenance_started_at',
        ], true);

        $value = function (string $key, $default = null) use ($stored) {
            if ($stored instanceof Collection) {
                return $stored->has($key) ? $stored->get($key) : $default;
            }

            return $stored[$key] ?? $default;
        };

        $unit = $value('maintenance_duration_unit', 'minutes');
        if (! in_array($unit, ['minutes', 'hours', 'days'], true)) {
            $unit = 'minutes';
        }

        self::$cachedSettings = [
            'maintenance_mode' => (int) $value('maintenance_mode', 0),
            'enable_maintenance_countdown' => (int) $value('enable_maintenance_countdown', 0),
            'maintenance_duration' => max(1, (int) ($value('maintenance_duration', 60) ?: 60)),
            'maintenance_duration_unit' => $unit,
            'maintenance_started_at' => trim((string) $value('maintenance_started_at', '')),
        ];

        return self::$cachedSettings;
    }

    public function forgetCachedSettings(): void
    {
        self::$cachedSettings = null;
    }

    public function isEnabled(): bool
    {
        return ! empty($this->settings()['maintenance_mode']);
    }

    public function countdownEnabled(): bool
    {
        return ! empty($this->settings()['enable_maintenance_countdown']);
    }

    public function endsAt(): ?Carbon
    {
        $settings = $this->settings();
        if (! $this->countdownEnabled() || $settings['maintenance_started_at'] === '') {
            return null;
        }

        try {
            return $this->endsAtFrom(
                Carbon::parse($settings['maintenance_started_at']),
                (int) $settings['maintenance_duration'],
                $settings['maintenance_duration_unit']
            );
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function endsAtFrom(Carbon $startedAt, int $duration, string $unit): Carbon
    {
        $end = $startedAt->copy();
        $duration = max(1, $duration);

        if ($unit === 'hours') {
            return $end->addHours($duration);
        }

        if ($unit === 'days') {
            return $end->addDays($duration);
        }

        return $end->addMinutes($duration);
    }

    public function hasEnded(?Carbon $now = null): bool
    {
        $endsAt = $this->endsAt();
        if ($endsAt === null) {
            return false;
        }

        return ($now ?? now())->gte($endsAt);
    }

    public function disable(): void
    {
        System::addProperty('maintenance_mode', 0);
        System::addProperty('maintenance_started_at', '');
        $this->forgetCachedSettings();
    }
}
