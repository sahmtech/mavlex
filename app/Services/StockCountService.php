<?php

namespace App\Services;

use App\Business;
use App\PurchaseLine;
use App\StockAdjustmentLine;
use App\StockCount;
use App\StockCountLine;
use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stocktake (فروقات الجرد).
 *
 * A count is opened for one branch with a snapshot of the system quantities. Each counted quantity is
 * compared with the system quantity at the moment it was entered (book_qty), so the sales and purchases
 * made while the count is running do not distort the variance. On approval:
 *  - the shortages become one stock adjustment (sub_type stock_count) taken from the purchase layers with
 *    the accounting method of the business (average cost), and
 *  - the surpluses become one stock receipt (opening_stock, sub_type stock_count) valued at the average
 *    cost of the item in the branch, so later sales take their cost from it.
 * The accounting engine posts both (shortage / surplus rules).
 */
class StockCountService
{
    const SUB_TYPE = 'stock_count';

    const REF_TYPE = 'stock_count';

    const REF_PREFIX = 'ST';

    /** @var ProductUtil */
    protected $productUtil;

    /** @var TransactionUtil */
    protected $transactionUtil;

    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
    }

    /* ------------------------------------------------------------------ */
    /* Opening a count                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array  $data  location_id, count_date (Y-m-d H:i:s), scope_type, scope_id, notes
     */
    public function create($business_id, $user_id, array $data)
    {
        return DB::transaction(function () use ($business_id, $user_id, $data) {
            $count_no = $this->productUtil->setAndGetReferenceCount(self::REF_TYPE, $business_id);
            $ref_no = $this->productUtil->generateReferenceNumber(self::REF_TYPE, $count_no, $business_id, self::REF_PREFIX);

            $count = StockCount::create([
                'business_id' => $business_id,
                'location_id' => $data['location_id'],
                'ref_no' => $ref_no,
                'count_date' => $data['count_date'],
                'status' => StockCount::STATUS_COUNTING,
                'scope_type' => $data['scope_type'],
                'scope_id' => in_array($data['scope_type'], ['category', 'brand']) ? $data['scope_id'] : null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user_id,
            ]);

            if ($count->scope_type != 'manual') {
                $variations = $this->scopeVariations($business_id, $count->location_id, $count->scope_type, $count->scope_id);
                $this->insertLines($count, $variations);
            }

            $this->audit($count, 'created', __('stock_count.audit_created', ['ref' => $count->ref_no]));

            return $count;
        });
    }

    /**
     * Stock-managed variations of the scope that belong to the branch (assigned to it or with stock in it).
     *
     * @return \Illuminate\Support\Collection of {product_id, variation_id}
     */
    public function scopeVariations($business_id, $location_id, $scope_type, $scope_id = null, $variation_ids = null)
    {
        return DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $business_id)
            ->where('p.enable_stock', 1)
            ->whereIn('p.type', ['single', 'variable'])
            ->whereNull('v.deleted_at')
            ->when($scope_type == 'category', function ($q) use ($scope_id) {
                $q->where(function ($q) use ($scope_id) {
                    $q->where('p.category_id', $scope_id)->orWhere('p.sub_category_id', $scope_id);
                });
            })
            ->when($scope_type == 'brand', function ($q) use ($scope_id) {
                $q->where('p.brand_id', $scope_id);
            })
            ->when($variation_ids !== null, function ($q) use ($variation_ids) {
                $q->whereIn('v.id', $variation_ids);
            })
            ->where(function ($q) use ($location_id) {
                $q->whereExists(function ($sub) use ($location_id) {
                    $sub->select(DB::raw(1))->from('product_locations as pl')
                        ->whereColumn('pl.product_id', 'p.id')
                        ->where('pl.location_id', $location_id);
                })->orWhereExists(function ($sub) use ($location_id) {
                    $sub->select(DB::raw(1))->from('variation_location_details as vld')
                        ->whereColumn('vld.variation_id', 'v.id')
                        ->where('vld.location_id', $location_id);
                });
            })
            ->orderBy('p.name')
            ->orderBy('v.id')
            ->get(['p.id as product_id', 'v.id as variation_id']);
    }

    protected function insertLines(StockCount $count, $variations)
    {
        $variations = collect($variations)->unique('variation_id');
        $existing = StockCountLine::where('stock_count_id', $count->id)->pluck('variation_id')->all();
        $variations = $variations->reject(fn ($v) => in_array($v->variation_id, $existing));
        if ($variations->isEmpty()) {
            return 0;
        }

        $quantities = $this->currentQuantities($count->location_id, $variations->pluck('variation_id')->all());
        $now = Carbon::now();
        foreach ($variations->chunk(500) as $chunk) {
            StockCountLine::insert($chunk->map(fn ($v) => [
                'stock_count_id' => $count->id,
                'product_id' => $v->product_id,
                'variation_id' => $v->variation_id,
                'system_qty' => $quantities[$v->variation_id] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all());
        }

        return $variations->count();
    }

    /**
     * Adds an item to a running count (scanned / searched item outside the scope).
     */
    public function addVariation(StockCount $count, $variation_id)
    {
        $line = StockCountLine::where('stock_count_id', $count->id)->where('variation_id', $variation_id)->first();
        if (! empty($line)) {
            return $line;
        }
        $variation = DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $count->business_id)
            ->where('p.enable_stock', 1)
            ->whereIn('p.type', ['single', 'variable'])
            ->whereNull('v.deleted_at')
            ->where('v.id', $variation_id)
            ->first(['p.id as product_id', 'v.id as variation_id']);
        if (empty($variation)) {
            return null;
        }
        $this->insertLines($count, [$variation]);

        return StockCountLine::where('stock_count_id', $count->id)->where('variation_id', $variation_id)->first();
    }

    /**
     * Stock-managed variation of the business with this barcode / SKU.
     */
    public function findVariationByCode($business_id, $code)
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }
        $base = fn () => DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $business_id)
            ->where('p.enable_stock', 1)
            ->whereIn('p.type', ['single', 'variable'])
            ->whereNull('v.deleted_at');

        $id = $base()->where('v.sub_sku', $code)->value('v.id');
        if (empty($id)) {
            // A single product is often scanned with the product SKU
            $id = $base()->where('p.sku', $code)->where('p.type', 'single')->value('v.id');
        }

        return $id;
    }

    /* ------------------------------------------------------------------ */
    /* Import from an Excel file (new count)                               */
    /* ------------------------------------------------------------------ */

    /** Columns of the import file (0-based), see the import page */
    const IMPORT_COL_SKU = 0;

    const IMPORT_COL_COUNTED = 3;

    const IMPORT_COL_REASON = 4;

    const IMPORT_COL_NOTE = 5;

    /**
     * Stock items of the business for the import template: [sku, name, unit].
     */
    public function templateRows($business_id)
    {
        return DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $business_id)
            ->where('p.enable_stock', 1)
            ->whereIn('p.type', ['single', 'variable'])
            ->whereNull('v.deleted_at')
            ->orderBy('p.name')
            ->orderBy('v.id')
            ->get(['v.sub_sku', 'p.name', 'p.type', 'pv.name as group_name', 'v.name as variation', 'u.short_name as unit'])
            ->map(fn ($r) => [
                (string) $r->sub_sku,
                $r->name.($r->type == 'variable' ? ' - '.$r->group_name.': '.$r->variation : ''),
                (string) $r->unit,
            ])
            ->all();
    }

    /**
     * Reads the rows of an import sheet (header row excluded). Rows without a counted quantity are skipped;
     * the same item on several rows (several shelves) is added up.
     *
     * @return array{rows: array<int, array{variation_id:int, product_id:int, counted:float, reason:?string, note:?string}>, errors: string[], skipped: int}
     */
    public function parseImportRows($business_id, array $sheet)
    {
        $reasons = [];
        foreach (StockCount::REASONS as $r) {
            $reasons[mb_strtolower($r)] = $r;
            foreach (['ar', 'en'] as $locale) {
                $reasons[mb_strtolower(trim(__('stock_count.reason_'.$r, [], $locale)))] = $r;
            }
        }

        $rows = [];
        $errors = [];
        $skipped = 0;
        foreach ($sheet as $index => $r) {
            $row_no = $index + 2; // the header is row 1
            $sku = trim((string) ($r[self::IMPORT_COL_SKU] ?? ''));
            $counted = $r[self::IMPORT_COL_COUNTED] ?? null;
            $counted = is_string($counted) ? trim(str_replace(',', '', $counted)) : $counted;

            if ($sku === '' && ($counted === null || $counted === '')) {
                continue; // empty row
            }
            if ($counted === null || $counted === '') {
                $skipped++;

                continue; // not counted
            }
            if ($sku === '') {
                $errors[] = __('stock_count.import_err_sku_missing', ['row' => $row_no]);

                continue;
            }
            if (! is_numeric($counted)) {
                $errors[] = __('stock_count.import_err_qty', ['row' => $row_no, 'value' => (string) $counted]);

                continue;
            }
            if ((float) $counted < 0) {
                $errors[] = __('stock_count.import_err_negative', ['row' => $row_no]);

                continue;
            }

            $variation_id = $this->findVariationByCode($business_id, $sku);
            if (empty($variation_id)) {
                $errors[] = __('stock_count.import_err_sku', ['row' => $row_no, 'sku' => $sku]);

                continue;
            }

            $reason = null;
            $reason_text = trim((string) ($r[self::IMPORT_COL_REASON] ?? ''));
            if ($reason_text !== '') {
                $reason = $reasons[mb_strtolower($reason_text)] ?? null;
                if ($reason === null) {
                    $errors[] = __('stock_count.import_err_reason', ['row' => $row_no, 'value' => $reason_text]);

                    continue;
                }
            }
            $note = trim((string) ($r[self::IMPORT_COL_NOTE] ?? ''));

            if (isset($rows[$variation_id])) {
                $rows[$variation_id]['counted'] = round($rows[$variation_id]['counted'] + (float) $counted, 4);
                $rows[$variation_id]['reason'] = $rows[$variation_id]['reason'] ?: $reason;
                $rows[$variation_id]['note'] = trim($rows[$variation_id]['note'].' '.$note) ?: null;
            } else {
                $rows[$variation_id] = [
                    'variation_id' => (int) $variation_id,
                    'counted' => round((float) $counted, 4),
                    'reason' => $reason,
                    'note' => $note !== '' ? $note : null,
                ];
            }
        }

        return ['rows' => $rows, 'errors' => $errors, 'skipped' => $skipped];
    }

    /**
     * Creates a count of the branch with the imported items and their counted quantities.
     *
     * @param  array  $data  location_id, count_date, notes
     * @param  array  $rows  from parseImportRows()
     */
    public function createFromImport($business_id, $user_id, array $data, array $rows)
    {
        if (empty($rows)) {
            throw new \RuntimeException(__('stock_count.import_nothing'));
        }

        return DB::transaction(function () use ($business_id, $user_id, $data, $rows) {
            $count = $this->create($business_id, $user_id, [
                'location_id' => $data['location_id'],
                'count_date' => $data['count_date'],
                'scope_type' => 'manual',
                'scope_id' => null,
                'notes' => $data['notes'] ?? null,
            ]);

            $variations = DB::table('variations')->whereIn('id', array_keys($rows))->get(['id as variation_id', 'product_id']);
            $this->insertLines($count, $variations);

            $line_ids = StockCountLine::where('stock_count_id', $count->id)->pluck('id', 'variation_id');
            $counts = [];
            foreach ($rows as $variation_id => $row) {
                $counts[$line_ids[$variation_id]] = [
                    'counted_qty' => (string) $row['counted'],
                    'reason' => $row['reason'],
                    'note' => $row['note'],
                ];
            }
            $this->saveCounts($count, $counts, $user_id);

            return $count;
        });
    }

    /* ------------------------------------------------------------------ */
    /* Counting                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Saves counted quantities.
     *
     * @param  array  $rows  line_id => [counted_qty => '' | plain number (not business formatted), reason, note]
     * @return int lines changed
     */
    public function saveCounts(StockCount $count, array $rows, $user_id)
    {
        if (! $count->isCounting()) {
            throw new \RuntimeException(__('stock_count.not_counting'));
        }

        return DB::transaction(function () use ($count, $rows, $user_id) {
            $lines = StockCountLine::where('stock_count_id', $count->id)
                ->whereIn('id', array_keys($rows))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $quantities = $this->currentQuantities($count->location_id, $lines->pluck('variation_id')->all());
            $costs = $this->averageCosts($count->business_id, $count->location_id, $lines->pluck('variation_id')->all());

            $changed = 0;
            foreach ($rows as $line_id => $row) {
                $line = $lines->get($line_id);
                if (empty($line)) {
                    continue;
                }
                $row = (array) $row;

                if (array_key_exists('counted_qty', $row)) {
                    $raw = trim((string) $row['counted_qty']);
                    if ($raw !== '' && ! is_numeric($raw)) {
                        throw new \RuntimeException(__('stock_count.invalid_qty'));
                    }
                    $counted = $raw === '' ? null : round((float) $raw, 4);
                    if ($counted !== null && $counted < 0) {
                        throw new \RuntimeException(__('stock_count.negative_count'));
                    }
                    $old = $line->counted_qty === null ? null : round((float) $line->counted_qty, 4);
                    if ($counted !== $old) {
                        $line->counted_qty = $counted;
                        $line->book_qty = $counted === null ? null : ($quantities[$line->variation_id] ?? 0);
                        $line->counted_at = $counted === null ? null : Carbon::now();
                        $line->counted_by = $counted === null ? null : $user_id;
                    }
                }
                if (array_key_exists('reason', $row)) {
                    $line->reason = in_array($row['reason'], StockCount::REASONS) ? $row['reason'] : null;
                }
                if (array_key_exists('note', $row)) {
                    $line->note = mb_substr(trim((string) $row['note']), 0, 500) ?: null;
                }

                $this->computeLine($line, $costs[$line->variation_id] ?? 0);
                if ($line->isDirty()) {
                    $line->save();
                    $changed++;
                }
            }
            $count->touch();

            return $changed;
        });
    }

    protected function computeLine(StockCountLine $line, $unit_cost)
    {
        if ($line->counted_qty === null) {
            $line->difference = 0;
            $line->difference_value = 0;
            $line->unit_cost = round((float) $unit_cost, 4);

            return;
        }
        $difference = round((float) $line->counted_qty - (float) $line->book_qty, 4);
        $line->difference = $difference;
        $line->unit_cost = round((float) $unit_cost, 4);
        $line->difference_value = round($difference * (float) $unit_cost, 4);
    }

    /**
     * Refreshes the estimated cost of a running count (the average cost moves with purchases and sales).
     */
    public function refreshCosts(StockCount $count)
    {
        if (! $count->isCounting()) {
            return;
        }
        $lines = StockCountLine::where('stock_count_id', $count->id)->get();
        $costs = $this->averageCosts($count->business_id, $count->location_id, $lines->pluck('variation_id')->all());
        foreach ($lines as $line) {
            $this->computeLine($line, $costs[$line->variation_id] ?? 0);
            if ($line->isDirty()) {
                $line->save();
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Approval                                                            */
    /* ------------------------------------------------------------------ */

    public function approve(StockCount $count, $user_id)
    {
        $this->assertPeriodOpen($count->business_id, $count->count_date);

        $result = DB::transaction(function () use ($count, $user_id) {
            $count = StockCount::where('id', $count->id)->lockForUpdate()->first();
            if (empty($count) || ! $count->isCounting()) {
                throw new \RuntimeException(__('stock_count.not_counting'));
            }

            $business = Business::find($count->business_id);
            $lines = StockCountLine::where('stock_count_id', $count->id)
                ->whereNotNull('counted_qty')
                ->get()
                ->filter(fn ($l) => round((float) $l->counted_qty - (float) $l->book_qty, 4) != 0);

            $costs = $this->averageCosts($count->business_id, $count->location_id, $lines->pluck('variation_id')->all());
            foreach ($lines as $line) {
                $this->computeLine($line, $costs[$line->variation_id] ?? 0);
            }

            $shortages = $lines->filter(fn ($l) => $l->difference < 0);
            $surpluses = $lines->filter(fn ($l) => $l->difference > 0);

            $this->ensurePostingRules($count->business_id, $user_id);

            $shortage = $shortages->isNotEmpty() ? $this->createShortage($count, $business, $shortages, $user_id) : null;
            $surplus = $surpluses->isNotEmpty() ? $this->createSurplus($count, $surpluses, $user_id) : null;

            foreach ($lines as $line) {
                $line->save();
            }

            $count->status = StockCount::STATUS_APPROVED;
            $count->approved_by = $user_id;
            $count->approved_at = Carbon::now();
            $count->shortage_transaction_id = optional($shortage)->id;
            $count->surplus_transaction_id = optional($surplus)->id;
            $count->shortage_value = $shortage ? (float) $shortage->final_total : 0;
            $count->surplus_value = $surplus ? (float) $surplus->final_total : 0;
            $count->save();

            $this->audit($count, 'approved', __('stock_count.audit_approved', [
                'ref' => $count->ref_no,
                'shortage' => number_format((float) $count->shortage_value, 2),
                'surplus' => number_format((float) $count->surplus_value, 2),
            ]), null, [
                'shortage_transaction_id' => $count->shortage_transaction_id,
                'surplus_transaction_id' => $count->surplus_transaction_id,
                'shortage_value' => (float) $count->shortage_value,
                'surplus_value' => (float) $count->surplus_value,
            ]);

            return $count;
        });

        $count->refresh();

        return $result;
    }

    /**
     * The shortages leave the stock as one stock adjustment, taken from the purchase layers with the
     * accounting method of the business; its value is the cost of the layers it used.
     */
    protected function createShortage(StockCount $count, $business, $lines, $user_id)
    {
        $transaction = Transaction::create([
            'type' => 'stock_adjustment',
            'sub_type' => self::SUB_TYPE,
            'business_id' => $count->business_id,
            'location_id' => $count->location_id,
            'ref_no' => $count->ref_no,
            'transaction_date' => $count->count_date,
            'adjustment_type' => 'normal',
            'total_amount_recovered' => 0,
            'final_total' => 0,
            'additional_notes' => __('stock_count.adjustment_note', ['ref' => $count->ref_no]),
            'created_by' => $user_id,
        ]);

        foreach ($lines as $line) {
            $quantity = abs((float) $line->difference);
            $transaction->stock_adjustment_lines()->create([
                'product_id' => $line->product_id,
                'variation_id' => $line->variation_id,
                'quantity' => $quantity,
                'unit_price' => (float) $line->unit_cost,
            ]);
            $this->productUtil->decreaseProductQuantity($line->product_id, $line->variation_id, $count->location_id, $quantity);
        }

        $adjustment_lines = StockAdjustmentLine::where('transaction_id', $transaction->id)->get();
        // No overselling here: a shortage larger than the stock left is an error, never an unmapped quantity
        $this->transactionUtil->mapPurchaseSell([
            'id' => $count->business_id,
            'accounting_method' => $business->accounting_method,
            'location_id' => $count->location_id,
        ], $adjustment_lines, 'stock_adjustment', false);

        // Actual cost of the layers used
        $costs = DB::table('transaction_sell_lines_purchase_lines as m')
            ->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')
            ->whereIn('m.stock_adjustment_line_id', $adjustment_lines->pluck('id'))
            ->groupBy('m.stock_adjustment_line_id')
            ->select('m.stock_adjustment_line_id', DB::raw('SUM(m.quantity * pl.purchase_price) as cost'))
            ->pluck('cost', 'stock_adjustment_line_id');

        $total = 0;
        $by_variation = $lines->keyBy('variation_id');
        foreach ($adjustment_lines as $adjustment_line) {
            $cost = round((float) ($costs[$adjustment_line->id] ?? 0), 4);
            $quantity = (float) $adjustment_line->quantity;
            $adjustment_line->unit_price = $quantity > 0 ? round($cost / $quantity, 4) : 0;
            $adjustment_line->save();

            $line = $by_variation->get($adjustment_line->variation_id);
            $line->unit_cost = $adjustment_line->unit_price;
            $line->difference_value = -$cost;
            $total += $cost;
        }

        $transaction->final_total = round($total, 4);
        $transaction->save();

        $this->transactionUtil->activityLog($transaction, 'added', null, [], false);

        return $transaction;
    }

    /**
     * The surpluses enter the stock as one receipt valued at the average cost of each item in the branch.
     */
    protected function createSurplus(StockCount $count, $lines, $user_id)
    {
        $total = 0;
        $purchase_lines = [];
        foreach ($lines as $line) {
            $quantity = (float) $line->difference;
            $price = round((float) $line->unit_cost, 4);
            $line->difference_value = round($quantity * $price, 4);
            $total += $line->difference_value;

            $purchase_line = new PurchaseLine();
            $purchase_line->product_id = $line->product_id;
            $purchase_line->variation_id = $line->variation_id;
            $purchase_line->quantity = $quantity;
            $purchase_line->pp_without_discount = $price;
            $purchase_line->purchase_price = $price;
            $purchase_line->purchase_price_inc_tax = $price;
            $purchase_line->item_tax = 0;
            $purchase_lines[] = $purchase_line;

            $this->productUtil->updateProductQuantity($count->location_id, $line->product_id, $line->variation_id, $quantity, 0, null, false);
        }

        $transaction = Transaction::create([
            'type' => 'opening_stock',
            'sub_type' => self::SUB_TYPE,
            'status' => 'received',
            'business_id' => $count->business_id,
            'location_id' => $count->location_id,
            'ref_no' => $count->ref_no,
            'transaction_date' => $count->count_date,
            'total_before_tax' => round($total, 4),
            'final_total' => round($total, 4),
            'payment_status' => 'paid',
            'additional_notes' => __('stock_count.surplus_note', ['ref' => $count->ref_no]),
            'created_by' => $user_id,
        ]);
        $transaction->purchase_lines()->saveMany($purchase_lines);

        $this->transactionUtil->activityLog($transaction, 'added', null, [], false);

        return $transaction;
    }

    /* ------------------------------------------------------------------ */
    /* Cancel / delete                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Undoes an approved count: the shortage goes back to its layers, the surplus leaves the stock
     * (only while none of it was sold / used), and the accounting entries are removed or reversed by
     * the engine.
     */
    public function cancel(StockCount $count, $user_id, $reason)
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new \RuntimeException(__('stock_count.cancel_reason_required'));
        }

        return DB::transaction(function () use ($count, $user_id, $reason) {
            $count = StockCount::where('id', $count->id)->lockForUpdate()->first();
            if (empty($count) || ! $count->isApproved()) {
                throw new \RuntimeException(__('stock_count.not_approved'));
            }

            if (! empty($count->surplus_transaction_id)) {
                $surplus = Transaction::where('business_id', $count->business_id)
                    ->where('id', $count->surplus_transaction_id)->first();
                if (! empty($surplus)) {
                    $used = PurchaseLine::where('transaction_id', $surplus->id)
                        ->sum(DB::raw($this->productUtil->get_pl_quantity_sum_string()));
                    if ((float) $used > 0) {
                        throw new \RuntimeException(__('stock_count.surplus_used'));
                    }
                    foreach (PurchaseLine::where('transaction_id', $surplus->id)->get() as $purchase_line) {
                        $this->productUtil->decreaseProductQuantity($purchase_line->product_id, $purchase_line->variation_id,
                            $surplus->location_id, (float) $purchase_line->quantity);
                    }
                    PurchaseLine::where('transaction_id', $surplus->id)->delete();
                    $surplus->delete();
                }
            }

            if (! empty($count->shortage_transaction_id)) {
                $shortage = Transaction::where('business_id', $count->business_id)
                    ->where('id', $count->shortage_transaction_id)->first();
                if (! empty($shortage)) {
                    $adjustment_lines = StockAdjustmentLine::where('transaction_id', $shortage->id)->get();
                    foreach ($adjustment_lines as $adjustment_line) {
                        $this->productUtil->updateProductQuantity($shortage->location_id, $adjustment_line->product_id,
                            $adjustment_line->variation_id, (float) $adjustment_line->quantity, 0, null, false);
                    }
                    $this->transactionUtil->mapPurchaseQuantityForDeleteStockAdjustment($adjustment_lines->pluck('id')->all());
                    StockAdjustmentLine::where('transaction_id', $shortage->id)->delete();
                    $shortage->delete();
                }
            }

            $count->status = StockCount::STATUS_CANCELLED;
            $count->cancelled_by = $user_id;
            $count->cancelled_at = Carbon::now();
            $count->cancel_reason = mb_substr($reason, 0, 500);
            $count->save();

            $this->audit($count, 'cancelled', __('stock_count.audit_cancelled', ['ref' => $count->ref_no]).' — '.$reason);

            return $count;
        });
    }

    /**
     * Deletes a count that was never approved.
     */
    public function delete(StockCount $count)
    {
        if (! $count->isCounting()) {
            throw new \RuntimeException(__('stock_count.not_counting'));
        }
        DB::transaction(function () use ($count) {
            StockCountLine::where('stock_count_id', $count->id)->delete();
            $count->delete();
            $this->audit($count, 'deleted', __('stock_count.audit_deleted', ['ref' => $count->ref_no]));
        });
    }

    /* ------------------------------------------------------------------ */
    /* Quantities and costs                                                */
    /* ------------------------------------------------------------------ */

    /** variation_id => quantity available in the branch now */
    public function currentQuantities($location_id, array $variation_ids)
    {
        if (empty($variation_ids)) {
            return [];
        }
        $quantities = [];
        foreach (array_chunk($variation_ids, 1000) as $chunk) {
            $rows = DB::table('variation_location_details')
                ->where('location_id', $location_id)
                ->whereIn('variation_id', $chunk)
                ->groupBy('variation_id')
                ->select('variation_id', DB::raw('SUM(qty_available) as qty'))
                ->pluck('qty', 'variation_id');
            foreach ($rows as $id => $qty) {
                $quantities[$id] = round((float) $qty, 4);
            }
        }

        return $quantities;
    }

    /**
     * Unit cost of each variation in the branch: the average cost of the stock layers still available
     * there, else the last purchase price of the business, else the default purchase price of the item.
     *
     * @return array variation_id => unit cost (excluding tax)
     */
    public function averageCosts($business_id, $location_id, array $variation_ids)
    {
        $variation_ids = array_values(array_unique($variation_ids));
        if (empty($variation_ids)) {
            return [];
        }
        $used = $this->productUtil->get_pl_quantity_sum_string('PL');
        $remaining = "(PL.quantity - ($used))";
        $costs = [];

        foreach (array_chunk($variation_ids, 1000) as $chunk) {
            $average = DB::table('transactions')
                ->join('purchase_lines as PL', 'transactions.id', '=', 'PL.transaction_id')
                ->where('transactions.business_id', $business_id)
                ->where('transactions.location_id', $location_id)
                ->whereIn('transactions.type', ['purchase', 'purchase_transfer', 'opening_stock', 'production_purchase'])
                ->where('transactions.status', 'received')
                ->whereIn('PL.variation_id', $chunk)
                ->whereRaw("$remaining > 0")
                ->groupBy('PL.variation_id')
                ->select('PL.variation_id', DB::raw("SUM($remaining * PL.purchase_price) / SUM($remaining) as cost"))
                ->pluck('cost', 'variation_id');
            foreach ($average as $id => $cost) {
                $costs[$id] = round((float) $cost, 4);
            }

            $missing = array_values(array_diff($chunk, array_keys($costs)));
            if (! empty($missing)) {
                $last = DB::table('purchase_lines as PL')
                    ->join('transactions', 'transactions.id', '=', 'PL.transaction_id')
                    ->where('transactions.business_id', $business_id)
                    ->whereIn('transactions.type', ['purchase', 'opening_stock'])
                    ->whereIn('PL.variation_id', $missing)
                    ->where('PL.purchase_price', '>', 0)
                    ->orderBy('transactions.transaction_date', 'desc')
                    ->orderBy('PL.id', 'desc')
                    ->get(['PL.variation_id', 'PL.purchase_price']);
                foreach ($last as $row) {
                    if (! isset($costs[$row->variation_id])) {
                        $costs[$row->variation_id] = round((float) $row->purchase_price, 4);
                    }
                }
            }

            $missing = array_values(array_diff($chunk, array_keys($costs)));
            if (! empty($missing)) {
                foreach (Variation::withTrashed()->whereIn('id', $missing)->pluck('default_purchase_price', 'id') as $id => $price) {
                    $costs[$id] = round((float) $price, 4);
                }
            }
        }

        return $costs;
    }

    /* ------------------------------------------------------------------ */
    /* Summary                                                             */
    /* ------------------------------------------------------------------ */

    public function summary(StockCount $count)
    {
        $row = DB::table('stock_count_lines')
            ->where('stock_count_id', $count->id)
            ->selectRaw('COUNT(*) as items')
            ->selectRaw('SUM(CASE WHEN counted_qty IS NOT NULL THEN 1 ELSE 0 END) as counted')
            ->selectRaw('SUM(CASE WHEN counted_qty IS NOT NULL AND difference < 0 THEN 1 ELSE 0 END) as shortage_items')
            ->selectRaw('SUM(CASE WHEN counted_qty IS NOT NULL AND difference > 0 THEN 1 ELSE 0 END) as surplus_items')
            ->selectRaw('SUM(CASE WHEN counted_qty IS NOT NULL AND difference = 0 THEN 1 ELSE 0 END) as matched_items')
            ->selectRaw('SUM(CASE WHEN difference < 0 THEN -difference_value ELSE 0 END) as shortage_value')
            ->selectRaw('SUM(CASE WHEN difference > 0 THEN difference_value ELSE 0 END) as surplus_value')
            ->first();

        return [
            'items' => (int) $row->items,
            'counted' => (int) $row->counted,
            'shortage_items' => (int) $row->shortage_items,
            'surplus_items' => (int) $row->surplus_items,
            'matched_items' => (int) $row->matched_items,
            'shortage_value' => round((float) $row->shortage_value, 2),
            'surplus_value' => round((float) $row->surplus_value, 2),
            'net_value' => round((float) $row->surplus_value - (float) $row->shortage_value, 2),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Accounting module (optional)                                        */
    /* ------------------------------------------------------------------ */

    protected function assertPeriodOpen($business_id, $date)
    {
        if (class_exists(\Modules\Accounting\Services\LedgerService::class)) {
            \Modules\Accounting\Services\LedgerService::assertOpen($business_id, $date);
        }
    }

    protected function ensurePostingRules($business_id, $user_id)
    {
        if (class_exists(\Modules\Accounting\Utils\AutoPostingEngine::class)) {
            app(\Modules\Accounting\Utils\AutoPostingEngine::class)->ensureStockCountRules($business_id, $user_id);
        }
    }

    protected function audit(StockCount $count, $action, $description, $old = null, $new = null)
    {
        if (class_exists(\Modules\Accounting\Services\LedgerService::class)) {
            \Modules\Accounting\Services\LedgerService::audit($count->business_id, $action, 'stock_count', $count->id, $count->ref_no, $description, $old, $new);
        }
    }
}
