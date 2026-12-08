<?php

namespace Tests\Unit;

use App\Utils\MaintenanceModeUtil;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class MaintenanceModeUtilTest extends TestCase
{
    public function test_countdown_end_follows_the_selected_unit(): void
    {
        $util = new MaintenanceModeUtil();
        $started = Carbon::parse('2026-12-02 12:00:00');

        $this->assertSame('2026-12-02 13:00:00', $util->endsAtFrom($started, 60, 'minutes')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 14:00:00', $util->endsAtFrom($started, 2, 'hours')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 12:00:00', $util->endsAtFrom($started, 1, 'days')->format('Y-m-d H:i:s'));
    }
}
