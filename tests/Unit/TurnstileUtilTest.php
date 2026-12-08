<?php

namespace Tests\Unit;

use App\Utils\TurnstileUtil;
use PHPUnit\Framework\TestCase;

class TurnstileUtilTest extends TestCase
{
    public function test_turnstile_is_active_only_when_enabled_and_both_keys_exist(): void
    {
        $util = new TurnstileUtil();

        $this->assertFalse($util->isActiveFrom([
            'enable_turnstile' => 1,
            'turnstile_site_key' => '',
            'turnstile_secret_key' => 'secret',
        ]));

        $this->assertFalse($util->isActiveFrom([
            'enable_turnstile' => 0,
            'turnstile_site_key' => 'site',
            'turnstile_secret_key' => 'secret',
        ]));

        $this->assertTrue($util->isActiveFrom([
            'enable_turnstile' => 1,
            'turnstile_site_key' => 'site',
            'turnstile_secret_key' => 'secret',
        ]));
    }

    public function test_only_a_successful_cloudflare_response_is_accepted(): void
    {
        $util = new TurnstileUtil();

        $this->assertTrue($util->acceptedResponse(['success' => true]));
        $this->assertFalse($util->acceptedResponse(['success' => false]));
        $this->assertFalse($util->acceptedResponse(null));
    }
}
