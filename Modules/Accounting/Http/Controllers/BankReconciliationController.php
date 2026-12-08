<?php

namespace Modules\Accounting\Http\Controllers;

use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\BankReconciliation;
use Modules\Accounting\Entities\BankReconciliationItem;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Utils\FinancialReports;

/**
 * Bank reconciliation: the ledger lines of a bank account up to the statement date are ticked when
 * they appear on the bank statement. Unticked lines are deposits in transit (debits) and outstanding
 * payments (credits):
 *
 *   statement balance + deposits in transit - outstanding payments = book balance
 *
 * A reconciliation can only be completed when the difference is zero. Lines cleared in a completed
 * reconciliation do not come back; uncleared ones carry over to the next one.
 */
class BankReconciliationController extends Controller
{
    use AuthorizesAccounting;

    public function __construct(protected Util $util)
    {
    }

    public function index()
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();

        $rows = BankReconciliation::with('account')
            ->where('business_id', $business_id)
            ->orderByDesc('statement_date')->orderByDesc('id')
            ->paginate(30);

        return view('accounting::bank_reconciliation.index', compact('rows'));
    }

    public function create()
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();
        $accounts = $this->cashAccounts($business_id);

        return view('accounting::bank_reconciliation.create', compact('accounts'));
    }

    public function store(Request $request)
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();

        $request->merge(['statement_balance' => $this->util->num_uf($request->input('statement_balance'))]);
        $data = $request->validate([
            'accounting_account_id' => 'required|integer',
            'statement_date' => 'required|date',
            'statement_balance' => 'required|numeric',
            'notes' => 'nullable|string|max:1000',
        ]);
        $account = AccountingAccount::where('business_id', $business_id)->findOrFail($data['accounting_account_id']);

        $open = BankReconciliation::where('business_id', $business_id)
            ->where('accounting_account_id', $account->id)->where('status', 'open')->first();
        if ($open) {
            return redirect()->action([self::class, 'show'], $open->id)
                ->with('status', ['success' => 0, 'msg' => __('accounting::lang.br_open_exists')]);
        }
        $last_closed = BankReconciliation::where('business_id', $business_id)
            ->where('accounting_account_id', $account->id)->where('status', 'closed')->max('statement_date');
        if ($last_closed && Carbon::parse($data['statement_date'])->lt(Carbon::parse($last_closed))) {
            return redirect()->back()->withInput()
                ->with('status', ['success' => 0, 'msg' => __('accounting::lang.br_date_before_last', ['date' => Carbon::parse($last_closed)->format('Y-m-d')])]);
        }

        $recon = BankReconciliation::create([
            'business_id' => $business_id,
            'accounting_account_id' => $account->id,
            'statement_date' => $data['statement_date'],
            'statement_balance' => $data['statement_balance'],
            'book_balance' => $this->bookBalanceAt($business_id, $account->id, $data['statement_date']),
            'status' => 'open',
            'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);
        LedgerService::audit($business_id, 'created', 'bank_reconciliation', $recon->id, $account->gl_code.' '.$data['statement_date'],
            __('accounting::lang.audit_br_created_desc', ['account' => $account->name, 'date' => $data['statement_date']]));

        return redirect()->action([self::class, 'show'], $recon->id)
            ->with('status', ['success' => 1, 'msg' => __('lang_v1.added_success')]);
    }

    public function show($id)
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();

        $recon = BankReconciliation::with('account')->where('business_id', $business_id)->findOrFail($id);
        if ($recon->status == 'open') {
            $this->syncItems($recon);
            $recon->book_balance = $this->bookBalanceAt($business_id, $recon->accounting_account_id, $recon->statement_date->format('Y-m-d'));
            $recon->save();
        }

        $items = $this->itemRows($recon);
        $summary = $this->summary($recon, $items);

        return view('accounting::bank_reconciliation.show', compact('recon', 'items', 'summary'));
    }

    public function updateItems(Request $request, $id)
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();
        $recon = BankReconciliation::where('business_id', $business_id)->where('status', 'open')->findOrFail($id);

        $this->saveCleared($recon, (array) $request->input('cleared', []));

        if ($request->input('complete')) {
            return $this->complete($id);
        }

        return redirect()->action([self::class, 'show'], $recon->id)
            ->with('status', ['success' => 1, 'msg' => __('lang_v1.updated_success')]);
    }

    public function complete($id)
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();
        $recon = BankReconciliation::with('account')->where('business_id', $business_id)->where('status', 'open')->findOrFail($id);

        $this->syncItems($recon);
        $recon->book_balance = $this->bookBalanceAt($business_id, $recon->accounting_account_id, $recon->statement_date->format('Y-m-d'));
        $summary = $this->summary($recon, $this->itemRows($recon));
        if (abs($summary['difference']) >= 0.005) {
            return redirect()->action([self::class, 'show'], $recon->id)
                ->with('status', ['success' => 0, 'msg' => __('accounting::lang.br_difference_not_zero', ['diff' => $this->util->num_f($summary['difference'])])]);
        }

        $recon->status = 'closed';
        $recon->completed_at = Carbon::now();
        $recon->completed_by = auth()->id();
        $recon->save();
        LedgerService::audit($business_id, 'completed', 'bank_reconciliation', $recon->id, optional($recon->account)->gl_code.' '.$recon->statement_date->format('Y-m-d'),
            __('accounting::lang.audit_br_completed_desc', ['account' => optional($recon->account)->name, 'date' => $recon->statement_date->format('Y-m-d')]),
            null, $summary);

        return redirect()->action([self::class, 'index'])
            ->with('status', ['success' => 1, 'msg' => __('accounting::lang.br_completed_success')]);
    }

    /**
     * An open reconciliation is a working paper (no ledger data): it can be discarded.
     */
    public function destroy($id)
    {
        $this->authorizeAccounting(['accounting.bank_reconciliation']);
        $business_id = $this->accountingBusinessId();
        $recon = BankReconciliation::where('business_id', $business_id)->where('status', 'open')->findOrFail($id);

        DB::transaction(function () use ($recon) {
            BankReconciliationItem::where('reconciliation_id', $recon->id)->delete();
            $recon->delete();
        });
        LedgerService::audit($business_id, 'deleted', 'bank_reconciliation', $id, $recon->statement_date->format('Y-m-d'),
            __('accounting::lang.audit_br_deleted_desc'));

        return redirect()->action([self::class, 'index'])
            ->with('status', ['success' => 1, 'msg' => __('lang_v1.deleted_success')]);
    }

    /* ------------------------------------------------------------------ */

    protected function saveCleared(BankReconciliation $recon, array $cleared_ids)
    {
        $cleared_ids = array_map('intval', $cleared_ids);
        DB::transaction(function () use ($recon, $cleared_ids) {
            BankReconciliationItem::where('reconciliation_id', $recon->id)->update(['is_cleared' => false]);
            if (! empty($cleared_ids)) {
                BankReconciliationItem::where('reconciliation_id', $recon->id)->whereIn('id', $cleared_ids)->update(['is_cleared' => true]);
            }
        });
    }

    /**
     * Ledger lines of the account up to the statement date that were not cleared in a completed
     * reconciliation become items of this one; lines no longer in range (date changed, entry gone)
     * are dropped.
     */
    protected function syncItems(BankReconciliation $recon)
    {
        $line_ids = $this->candidateLines($recon)->pluck('l.id')->all();

        BankReconciliationItem::where('reconciliation_id', $recon->id)->whereNotIn('gl_line_id', $line_ids ?: [0])->delete();
        $existing = BankReconciliationItem::where('reconciliation_id', $recon->id)->pluck('gl_line_id')->all();
        $now = Carbon::now();
        $new = array_map(fn ($line_id) => [
            'reconciliation_id' => $recon->id, 'gl_line_id' => $line_id, 'is_cleared' => false, 'created_at' => $now, 'updated_at' => $now,
        ], array_values(array_diff($line_ids, $existing)));
        foreach (array_chunk($new, 500) as $chunk) {
            BankReconciliationItem::insert($chunk);
        }
    }

    protected function candidateLines(BankReconciliation $recon)
    {
        return DB::table('accounting_accounts_transactions as l')
            ->where('l.accounting_account_id', $recon->accounting_account_id)
            ->whereDate('l.operation_date', '<=', $recon->statement_date->format('Y-m-d'))
            ->whereNotExists(function ($q) use ($recon) {
                $q->select(DB::raw(1))
                    ->from('accounting_bank_reconciliation_items as i')
                    ->join('accounting_bank_reconciliations as r', 'r.id', '=', 'i.reconciliation_id')
                    ->whereColumn('i.gl_line_id', 'l.id')
                    ->where('i.is_cleared', 1)
                    ->where('r.status', 'closed')
                    ->where('r.id', '!=', $recon->id);
            });
    }

    protected function itemRows(BankReconciliation $recon)
    {
        return DB::table('accounting_bank_reconciliation_items as i')
            ->join('accounting_accounts_transactions as l', 'l.id', '=', 'i.gl_line_id')
            ->leftJoin('accounting_acc_trans_mappings as m', 'm.id', '=', 'l.acc_trans_mapping_id')
            ->where('i.reconciliation_id', $recon->id)
            ->orderBy('l.operation_date')->orderBy('l.id')
            ->get(['i.id', 'i.is_cleared', 'l.type', 'l.amount', 'l.operation_date', 'l.sub_type', 'l.note',
                'm.ref_no', 'm.note as doc_note', DB::raw('NULL as invoice_no'), DB::raw('m.ref_no as doc_ref'), DB::raw('NULL as transaction_ref')])
            ->map(function ($row) {
                [$label] = FinancialReports::lineTitle($row);
                $row->label = $label;

                return $row;
            });
    }

    protected function summary(BankReconciliation $recon, $items)
    {
        $in_transit = round($items->where('is_cleared', 0)->where('type', 'debit')->sum('amount'), 2);
        $outstanding = round($items->where('is_cleared', 0)->where('type', 'credit')->sum('amount'), 2);
        $adjusted = round((float) $recon->statement_balance + $in_transit - $outstanding, 2);
        $book = round((float) $recon->book_balance, 2);

        return [
            'statement_balance' => round((float) $recon->statement_balance, 2),
            'deposits_in_transit' => $in_transit,
            'outstanding_payments' => $outstanding,
            'adjusted_bank_balance' => $adjusted,
            'book_balance' => $book,
            'difference' => round($book - $adjusted, 2),
        ];
    }

    protected function bookBalanceAt($business_id, $account_id, $date)
    {
        $row = DB::table('accounting_accounts_transactions')
            ->where('accounting_account_id', $account_id)
            ->whereDate('operation_date', '<=', $date)
            ->selectRaw("COALESCE(SUM(IF(type = 'debit', amount, -amount)), 0) as balance")
            ->first();

        return round((float) $row->balance, 4);
    }

    /**
     * Postable cash and bank accounts (current asset leaves).
     */
    protected function cashAccounts($business_id)
    {
        return AccountingAccount::where('business_id', $business_id)
            ->where('status', 'active')
            ->where('account_primary_type', 'asset')
            ->where(function ($q) {
                $q->where('gl_code', 'like', '111%')->orWhere('gl_code', 'like', '112%')
                    ->orWhere('name', 'like', '%بنك%')->orWhere('name', 'like', '%bank%')
                    ->orWhere('name', 'like', '%صندوق%')->orWhere('name', 'like', '%cash%');
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('accounting_accounts as children')
                    ->whereColumn('children.parent_account_id', 'accounting_accounts.id');
            })
            ->orderBy('gl_code')
            ->get(['id', 'name', 'gl_code'])
            ->mapWithKeys(fn ($a) => [$a->id => $a->gl_code.' - '.$a->name])
            ->all();
    }
}
