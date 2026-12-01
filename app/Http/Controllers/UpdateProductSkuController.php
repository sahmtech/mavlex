<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Product;
use App\Utils\Util;
use App\Variation;
use Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateProductSkuController extends Controller
{
    protected $commonUtil;

    public function __construct(Util $commonUtil)
    {
        $this->commonUtil = $commonUtil;
    }

    public function index()
    {
        if (! auth()->user()->can('product.create') && ! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $locations = BusinessLocation::forDropdown($business_id);

        return view('product.update_sku')->with(compact('locations'));
    }

    public function export(Request $request)
    {
        if (! auth()->user()->can('product.create') && ! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $location = $this->findLocation($business_id, $request->input('location_id'));
        if (empty($location)) {
            return redirect('update-product-sku')->with('notification', [
                'success' => 0,
                'msg' => __('lang_v1.sku_invalid_location'),
            ]);
        }

        $products = $this->productsForLocation($business_id, $location->id);

        if ($products->isEmpty()) {
            return redirect('update-product-sku')->with('notification', [
                'success' => 0,
                'msg' => __('lang_v1.sku_export_empty'),
            ]);
        }

        $export_data = [];
        foreach ($products as $product) {
            $export_data[] = [
                'اسم الصنف' => $product->name,
                'SKU' => $product->sku,
            ];
        }

        if (ob_get_contents()) {
            ob_end_clean();
        }
        ob_start();

        return collect($export_data)->downloadExcel(
            'product_skus.xlsx',
            null,
            true
        );
    }

    public function import(Request $request)
    {
        if (! auth()->user()->can('product.create') && ! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $notAllowed = $this->commonUtil->notAllowedInDemo();
            if (! empty($notAllowed)) {
                return $notAllowed;
            }

            ini_set('max_execution_time', 0);
            ini_set('memory_limit', -1);

            $business_id = $request->session()->get('user.business_id');
            $location = $this->findLocation($business_id, $request->input('location_id'));
            if (empty($location)) {
                return redirect('update-product-sku')->with('notification', [
                    'success' => 0,
                    'msg' => __('lang_v1.sku_invalid_location'),
                ]);
            }

            if (! $request->hasFile('product_skus')) {
                return redirect('update-product-sku')->with('notification', [
                    'success' => 0,
                    'msg' => __('lang_v1.sku_import_empty'),
                ]);
            }

            $parsed_array = Excel::toArray([], $request->file('product_skus'));
            $rows = $parsed_array[0] ?? [];
            array_shift($rows);

            $parsed_rows = [];
            foreach ($rows as $row) {
                $name = trim(preg_replace('/\s+/u', ' ', (string) ($row[0] ?? '')));
                $sku = $this->normalizeSku($row[1] ?? '');
                if ($name === '' && $sku === '') {
                    continue;
                }
                $parsed_rows[] = [
                    'name' => $name,
                    'sku' => $sku,
                ];
            }

            if (empty($parsed_rows)) {
                return redirect('update-product-sku')->with('notification', [
                    'success' => 0,
                    'msg' => __('lang_v1.sku_import_empty'),
                ]);
            }

            $products = $this->productsForLocation($business_id, $location->id);
            $by_name = [];
            foreach ($products as $product) {
                $key = $this->nameKey($product->name);
                $by_name[$key][] = $product;
            }

            $file_sku_counts = [];
            foreach ($parsed_rows as $row) {
                if ($row['sku'] === '') {
                    continue;
                }
                $file_sku_counts[$row['sku']] = ($file_sku_counts[$row['sku']] ?? 0) + 1;
            }

            $errors = [];
            $updates = [];
            foreach ($parsed_rows as $row) {
                if ($row['name'] === '') {
                    $errors[] = $this->errorRow($row, __('lang_v1.sku_error_name_mismatch'));
                    continue;
                }

                $matches = $by_name[$this->nameKey($row['name'])] ?? [];
                if (count($matches) === 0) {
                    $errors[] = $this->errorRow($row, __('lang_v1.sku_error_name_mismatch'));
                    continue;
                }
                if (count($matches) > 1) {
                    $errors[] = $this->errorRow($row, __('lang_v1.sku_error_duplicate_name'));
                    continue;
                }

                if ($row['sku'] === '') {
                    $errors[] = $this->errorRow($row, __('lang_v1.sku_error_empty_sku'));
                    continue;
                }

                $product = $matches[0];
                if ($this->skuKey($product->sku) === $row['sku']) {
                    continue;
                }

                if (($file_sku_counts[$row['sku']] ?? 0) > 1) {
                    $errors[] = $this->errorRow($row, __('lang_v1.sku_error_duplicate_file'));
                    continue;
                }

                if ($this->skuTakenByAnother($business_id, $product, $row['sku'])) {
                    $errors[] = $this->errorRow($row, __('lang_v1.sku_error_duplicate'));
                    continue;
                }

                $updates[] = [
                    'product' => $product,
                    'sku' => $row['sku'],
                ];
            }

            DB::beginTransaction();
            foreach ($updates as $update) {
                $this->applySku($update['product'], $update['sku']);
            }
            DB::commit();

            if (! empty($errors)) {
                if (ob_get_contents()) {
                    ob_end_clean();
                }
                ob_start();

                return collect($errors)->downloadExcel(
                    'sku_import_errors.xlsx',
                    null,
                    true
                );
            }

            return redirect('update-product-sku')->with('status', [
                'success' => 1,
                'msg' => __('lang_v1.sku_updated_successfully'),
            ]);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect('update-product-sku')->with('notification', [
                'success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ]);
        }
    }

    private function productsForLocation($business_id, $location_id)
    {
        return Product::where('business_id', $business_id)
            ->where('type', '!=', 'modifier')
            ->whereHas('product_locations', function ($query) use ($location_id) {
                $query->where('product_locations.location_id', $location_id);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'type']);
    }

    private function findLocation($business_id, $location_id)
    {
        if (empty($location_id)) {
            return null;
        }

        $query = BusinessLocation::where('business_id', $business_id)
            ->where('id', $location_id)
            ->Active();

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('id', $permitted_locations);
        }

        return $query->first();
    }

    private function applySku(Product $product, string $newSku)
    {
        $oldSku = $this->skuKey($product->sku);
        $product->sku = $newSku;
        $product->save();

        if ($product->type !== 'variable') {
            $variation_ids = Variation::where('product_id', $product->id)->pluck('id');
            if ($variation_ids->count() === 1) {
                Variation::where('id', $variation_ids->first())->update(['sub_sku' => $newSku]);

                return;
            }
        }

        if ($oldSku !== '') {
            Variation::where('product_id', $product->id)
                ->where('sub_sku', $oldSku)
                ->update(['sub_sku' => $newSku]);
        }
    }

    private function skuTakenByAnother($business_id, Product $product, string $newSku)
    {
        $productTaken = Product::where('business_id', $business_id)
            ->where('id', '!=', $product->id)
            ->where('sku', $newSku)
            ->exists();
        if ($productTaken) {
            return true;
        }

        $overwrite_ids = collect();
        if ($product->type !== 'variable') {
            $variation_ids = Variation::where('product_id', $product->id)->pluck('id');
            if ($variation_ids->count() === 1) {
                $overwrite_ids = $variation_ids;
            }
        }
        if ($overwrite_ids->isEmpty() && $this->skuKey($product->sku) !== '') {
            $overwrite_ids = Variation::where('product_id', $product->id)
                ->where('sub_sku', $this->skuKey($product->sku))
                ->pluck('id');
        }

        return Variation::where('sub_sku', $newSku)
            ->when($overwrite_ids->isNotEmpty(), function ($query) use ($overwrite_ids) {
                $query->whereNotIn('id', $overwrite_ids);
            })
            ->whereHas('product', function ($query) use ($business_id) {
                $query->where('business_id', $business_id);
            })
            ->exists();
    }

    private function errorRow(array $row, string $reason)
    {
        return [
            'اسم الصنف' => $row['name'],
            'SKU' => $row['sku'],
            'الخطأ' => $reason,
        ];
    }

    private function nameKey($name)
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));

        return mb_strtolower($name);
    }

    private function skuKey($sku)
    {
        return $this->normalizeSku($sku);
    }

    private function normalizeSku($value)
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return number_format($value, 0, '.', '');
        }

        $sku = trim((string) $value);
        if ($sku !== '' && preg_match('/^\d+\.0+$/', $sku)) {
            return (string) (int) $sku;
        }

        return $sku;
    }
}
