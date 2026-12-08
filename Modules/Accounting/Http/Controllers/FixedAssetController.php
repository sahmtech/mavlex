<?php

namespace Modules\Accounting\Http\Controllers;

use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\FixedAsset;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Services\FixedAssetDepreciationService;
use Modules\Accounting\Services\LedgerService;

class FixedAssetController extends Controller
{
    use AuthorizesAccounting;

    public function __construct(
        protected FixedAssetDepreciationService $service,
        protected Util $util
    ) {
    }

    public function index()
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();

        $assets = FixedAsset::with(['assetAccount', 'accumulatedAccount', 'expenseAccount'])
            ->where('business_id', $business_id)
            ->orderBy('status')->orderBy('name')
            ->get()
            ->map(function ($asset) {
                $schedule = $this->service->schedule($asset);
                $last = collect($schedule)->filter(fn ($r) => ! empty($r['posted']))->last();
                $next = collect($schedule)->first(fn ($r) => empty($r['posted']));
                $asset->accumulated = $this->service->accumulated($asset);
                $asset->book_value = round((float) $asset->cost - $asset->accumulated, 2);
                $asset->monthly = $this->service->monthlyAmount($asset);
                $asset->last_period = $last ? sprintf('%04d-%02d', $last['year'], $last['month']) : null;
                $asset->next_period = $next ? sprintf('%04d-%02d', $next['year'], $next['month']) : null;

                return $asset;
            });

        $totals = [
            'cost' => round($assets->sum('cost'), 2),
            'accumulated' => round($assets->sum('accumulated'), 2),
            'book_value' => round($assets->where('status', 'active')->sum('book_value'), 2),
        ];

        return view('accounting::fixed_asset.index', compact('assets', 'totals'));
    }

    public function create()
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();

        $asset_accounts = FixedAssetDepreciationService::leafAccounts($business_id, ['asset']);
        $expense_accounts = FixedAssetDepreciationService::leafAccounts($business_id, ['expenses']);
        $credit_accounts = FixedAssetDepreciationService::leafAccounts($business_id, ['asset', 'liability', 'equity']);

        return view('accounting::fixed_asset.create', compact('asset_accounts', 'expense_accounts', 'credit_accounts'));
    }

    public function store(Request $request)
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();

        $request->merge([
            'cost' => $this->util->num_uf($request->input('cost')),
            'salvage_value' => $this->util->num_uf($request->input('salvage_value') ?: 0),
        ]);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'acquisition_date' => 'required|date',
            'cost' => 'required|numeric|gt:0',
            'salvage_value' => 'nullable|numeric|min:0',
            'useful_life_months' => 'required|integer|min:1|max:1200',
            'asset_account_id' => 'required|integer',
            'accumulated_depreciation_account_id' => 'required|integer|different:asset_account_id',
            'depreciation_expense_account_id' => 'required|integer',
            'notes' => 'nullable|string|max:1000',
        ]);
        $data['salvage_value'] = $data['salvage_value'] ?? 0;
        $credit_account_id = $request->input('post_acquisition') ? (int) $request->input('credit_account_id') : null;
        if ($request->input('post_acquisition') && empty($credit_account_id)) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => __('accounting::lang.fa_credit_account_required')]);
        }

        try {
            $asset = $this->service->create($business_id, $data, $credit_account_id, (int) auth()->id());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => LedgerService::userMessage($e)]);
        }

        return redirect()
            ->action([self::class, 'show'], $asset->id)
            ->with('status', ['success' => 1, 'msg' => __('lang_v1.added_success')]);
    }

    public function show($id)
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();

        $asset = FixedAsset::with(['assetAccount', 'accumulatedAccount', 'expenseAccount'])
            ->where('business_id', $business_id)->findOrFail($id);
        $schedule = $this->service->schedule($asset);
        $mapping_ids = collect($schedule)->pluck('posted.acc_trans_mapping_id')
            ->push($asset->acquisition_mapping_id)->push($asset->disposal_mapping_id)->filter()->all();
        $refs = AccountingAccTransMapping::whereIn('id', $mapping_ids)->pluck('ref_no', 'id');
        $accumulated = $this->service->accumulated($asset);
        $monthly = $this->service->monthlyAmount($asset);
        $proceeds_accounts = FixedAssetDepreciationService::leafAccounts($business_id, ['asset']);
        $gain_loss_accounts = FixedAssetDepreciationService::leafAccounts($business_id, ['income', 'expenses']);

        return view('accounting::fixed_asset.show', compact('asset', 'schedule', 'refs', 'accumulated', 'monthly', 'proceeds_accounts', 'gain_loss_accounts'));
    }

    /**
     * Posts the next month of one asset.
     */
    public function depreciate(Request $request, $id)
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();
        $asset = FixedAsset::where('business_id', $business_id)->findOrFail($id);

        $request->validate([
            'period_year' => 'required|integer|min:2000|max:2100',
            'period_month' => 'required|integer|min:1|max:12',
        ]);
        try {
            $dep = $this->service->postMonthlyDepreciation($asset, (int) $request->period_year, (int) $request->period_month, (int) auth()->id());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => LedgerService::userMessage($e)]);
        }

        return redirect()->back()->with('status', ['success' => 1, 'msg' => __('accounting::lang.fa_depreciation_posted', [
            'amount' => $this->util->num_f($dep->amount), 'period' => sprintf('%04d-%02d', $dep->period_year, $dep->period_month),
        ])]);
    }

    /**
     * Posts every missing month of every active asset up to a month.
     */
    public function depreciateAll(Request $request)
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();
        $request->validate([
            'period_year' => 'required|integer|min:2000|max:2100',
            'period_month' => 'required|integer|min:1|max:12',
        ]);

        $result = $this->service->postUpTo($business_id, (int) $request->period_year, (int) $request->period_month, (int) auth()->id());
        $msg = __('accounting::lang.fa_run_result', ['count' => $result['posted'], 'amount' => $this->util->num_f($result['amount'])]);
        if (! empty($result['errors'])) {
            $msg .= '<br>'.implode('<br>', array_map('e', $result['errors']));
        }

        return redirect()->back()->with('status', ['success' => empty($result['errors']) ? 1 : 0, 'msg' => $msg]);
    }

    public function reverseLast($id)
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();
        $asset = FixedAsset::where('business_id', $business_id)->findOrFail($id);

        try {
            $reversal = $this->service->reverseLastDepreciation($asset, (int) auth()->id());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => LedgerService::userMessage($e)]);
        }

        return redirect()->back()->with('status', ['success' => 1, 'msg' => __('accounting::lang.entry_reversed_success', ['ref' => optional($reversal)->ref_no])]);
    }

    public function dispose(Request $request, $id)
    {
        $this->authorizeAccounting(['accounting.fixed_assets']);
        $business_id = $this->accountingBusinessId();
        $asset = FixedAsset::where('business_id', $business_id)->findOrFail($id);

        $request->validate(['disposal_date' => 'required|date']);
        try {
            $mapping = $this->service->dispose(
                $asset,
                $request->input('disposal_date'),
                (float) $this->util->num_uf($request->input('proceeds') ?: 0),
                $request->input('proceeds_account_id') ?: null,
                $request->input('gain_loss_account_id') ?: null,
                (int) auth()->id()
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => LedgerService::userMessage($e)]);
        }

        return redirect()->back()->with('status', ['success' => 1, 'msg' => __('accounting::lang.fa_disposed_success', ['ref' => $mapping->ref_no])]);
    }
}
