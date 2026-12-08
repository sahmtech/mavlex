<?php

namespace Tests\Feature\Accounting;

use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingPeriodLock;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Utils\AutoPostingEngine;
use Tests\TestCase;

/**
 * Accounting tests run on the development database, inside one business only (ACCOUNTING_TEST_BUSINESS,
 * default 131, with its chart of accounts), and every test is rolled back (DatabaseTransactions):
 * nothing a test creates is kept.
 */
abstract class AccountingTestCase extends TestCase
{
    use DatabaseTransactions;

    protected $business_id;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business_id = (int) env('ACCOUNTING_TEST_BUSINESS', 131);
        $user_id = (int) env('ACCOUNTING_TEST_USER', 339);
        $this->user = User::where('business_id', $this->business_id)->find($user_id);
        if (empty($this->user) || ! DB::table('accounting_accounts')->where('business_id', $this->business_id)->where('gl_code', '11201')->exists()) {
            $this->markTestSkipped('Accounting test business / user / chart not available');
        }

        $this->actingAs($this->user);
        // Reference numbers read the business prefixes from the request session, as in a web request
        $this->app['request']->setLaravelSession($this->app['session']->driver());
        session([
            'user.business_id' => $this->business_id,
            'user.id' => $this->user->id,
            // as after login: the business model (core code reads business.id and ->time_zone)
            'business' => \App\Business::find($this->business_id),
        ]);
        LedgerService::forgetLocks();
    }

    protected function tearDown(): void
    {
        // Pending automatic postings run inside the test transaction, before it is rolled back
        if ($this->app) {
            AutoPostingEngine::flushQueue();
        }
        LedgerService::forgetLocks();
        parent::tearDown();
    }

    protected function account($gl_code)
    {
        $id = DB::table('accounting_accounts')->where('business_id', $this->business_id)->where('gl_code', $gl_code)->value('id');
        $this->assertNotEmpty($id, "Account $gl_code not found");

        return (int) $id;
    }

    /** A month safely in the past (two months ago) and its middle date. */
    protected function pastMonth()
    {
        return Carbon::now()->startOfMonth()->subMonths(2);
    }

    protected function lock(Carbon $month)
    {
        AccountingPeriodLock::firstOrCreate(
            ['business_id' => $this->business_id, 'lock_year' => $month->year, 'lock_month' => $month->month],
            ['created_by' => $this->user->id]
        );
        LedgerService::forgetLocks($this->business_id);
    }

    /**
     * A balanced manual entry: [[gl_code, debit|credit, amount], ...]
     */
    protected function entry(array $lines, $date, $type = 'journal_entry', $ref = 'TEST-P4')
    {
        $mapping = new AccountingAccTransMapping();
        $mapping->business_id = $this->business_id;
        $mapping->ref_no = $ref;
        $mapping->type = $type;
        $mapping->note = 'phpunit';
        $mapping->created_by = $this->user->id;
        $mapping->operation_date = Carbon::parse($date)->format('Y-m-d H:i:s');
        $mapping->save();
        foreach ($lines as [$gl, $side, $amount]) {
            AccountingAccountsTransaction::create([
                'acc_trans_mapping_id' => $mapping->id,
                'accounting_account_id' => $this->account($gl),
                'type' => $side,
                'amount' => $amount,
                'sub_type' => $type,
                'created_by' => $this->user->id,
                'operation_date' => $mapping->operation_date,
            ]);
        }

        return $mapping;
    }

    protected function lineTotals($mapping_id)
    {
        $lines = DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $mapping_id)->get();

        return [
            round($lines->where('type', 'debit')->sum('amount'), 2),
            round($lines->where('type', 'credit')->sum('amount'), 2),
        ];
    }
}
