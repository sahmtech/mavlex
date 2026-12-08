<?php

namespace Tests\Unit;

use Modules\Accounting\Utils\AccountingUtil;
use PHPUnit\Framework\TestCase;

class ContactLedgerCodeTest extends TestCase
{
    public function test_first_child_code_appends_two_digits(): void
    {
        $this->assertSame('1130101', AccountingUtil::formatNextChildGlCode('11301', null));
        $this->assertSame('2110101', AccountingUtil::formatNextChildGlCode('21101', null));
    }

    public function test_next_child_code_follows_the_highest_suffix(): void
    {
        $this->assertSame('1130104', AccountingUtil::formatNextChildGlCode('11301', 3));
        $this->assertSame('21101100', AccountingUtil::formatNextChildGlCode('21101', 99));
    }
}
