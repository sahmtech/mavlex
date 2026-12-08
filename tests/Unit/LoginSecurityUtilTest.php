<?php

namespace Tests\Unit;

use App\Utils\LoginSecurityUtil;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class LoginSecurityUtilTest extends TestCase
{
    public function test_account_locks_when_attempts_reach_the_maximum(): void
    {
        $util = new LoginSecurityUtil();

        $this->assertFalse($util->shouldLock(3, 4));
        $this->assertTrue($util->shouldLock(4, 4));
    }

    public function test_lock_duration_follows_the_selected_unit(): void
    {
        $util = new LoginSecurityUtil();
        $from = Carbon::parse('2026-12-02 12:00:00');

        $this->assertSame('2026-12-02 12:20:00', $util->lockUntilFrom(20, 'minutes', $from)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 14:00:00', $util->lockUntilFrom(2, 'hours', $from)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 12:00:00', $util->lockUntilFrom(1, 'days', $from)->format('Y-m-d H:i:s'));
    }

    public function test_disposable_domain_is_read_from_the_email(): void
    {
        $util = new LoginSecurityUtil();

        $this->assertSame('mailinator.com', $util->emailDomain(' Person@Mailinator.com '));
        $this->assertNull($util->emailDomain('not-an-email'));
        $this->assertTrue($util->isListedDomain('mailinator.com', $util->builtinDisposableDomains()));
        $this->assertFalse($util->isListedDomain('company.com', $util->builtinDisposableDomains()));
    }
}
