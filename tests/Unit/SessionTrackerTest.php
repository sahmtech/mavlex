<?php

namespace Tests\Unit;

use App\Utils\SessionTracker;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class SessionTrackerTest extends TestCase
{
    public function test_device_label_names_desktop_chrome_and_mobile_edge(): void
    {
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
        $edgeMobile = 'Mozilla/5.0 (Linux; Android 13; Pixel) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36 EdgA/120.0.0.0';

        $this->assertSame(['mobile' => false, 'browser' => 'Chrome'], SessionTracker::deviceParts($chrome));
        $this->assertSame(['mobile' => true, 'browser' => 'Edge'], SessionTracker::deviceParts($edgeMobile));
    }

    public function test_unknown_route_falls_back_to_the_path(): void
    {
        $this->assertSame('/pos/create', SessionTracker::pageLabel(null, '/pos/create'));
    }

    public function test_active_window_follows_the_session_lifetime(): void
    {
        $tracker = new SessionTracker();

        $this->assertSame(
            '2026-12-02 10:00:00',
            $tracker->activeSince(Carbon::parse('2026-12-02 12:00:00'), 120)->format('Y-m-d H:i:s')
        );
    }
}
