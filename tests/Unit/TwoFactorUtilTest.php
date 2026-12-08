<?php

namespace Tests\Unit;

use App\Utils\TwoFactorUtil;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class TwoFactorUtilTest extends TestCase
{
    public function test_rfc6238_sha1_vector(): void
    {
        $util = new TwoFactorUtil();
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('081804', $util->codeAt($secret, 1111111109));
        $this->assertTrue($util->verifyCode($secret, '081804', 1111111109));
        $this->assertFalse($util->verifyCode($secret, '000000', 1111111109, 0));
    }

    public function test_generated_code_is_accepted_inside_the_time_window(): void
    {
        $util = new TwoFactorUtil();
        $secret = $util->generateSecret();
        $timestamp = 1700000000;
        $code = $util->codeAt($secret, $timestamp);

        $this->assertTrue($util->verifyCode($secret, $code, $timestamp + 30));
        $this->assertFalse($util->verifyCode($secret, $code, $timestamp + 90, 0));
        $this->assertSame(16, strlen($secret));
    }

    public function test_pause_duration_uses_the_selected_unit(): void
    {
        $util = new TwoFactorUtil();
        $from = Carbon::parse('2026-12-02 12:00:00');

        $this->assertSame('2026-12-02 12:30:00', $util->pauseUntilFrom(30, 'minutes', $from)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 14:00:00', $util->pauseUntilFrom(2, 'hours', $from)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04 12:00:00', $util->pauseUntilFrom(2, 'days', $from)->format('Y-m-d H:i:s'));
    }

    public function test_recovery_code_normalization_strips_separators(): void
    {
        $util = new TwoFactorUtil();

        $this->assertSame('ABCD1234', $util->normalizeRecoveryCode(' abcd-1234 '));
    }
}
