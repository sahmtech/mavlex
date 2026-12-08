<?php

namespace App\Http\Controllers;

use App\Brands;
use App\BusinessLocation;
use App\Category;
use App\Services\StockCountService;
use App\StockCount;
use App\StockCountLine;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

/**
 * Stocktake variances (فروقات الجرد).
 */
class StockCountController extends Controller
{
    /** @var StockCountService */
    protected $service;

    /** @var ProductUtil */
    protected $productUtil;

    /** @var ModuleUtil */
    protected $moduleUtil;

    public function __construct(StockCountService $service, ProductUtil $productUtil, ModuleUtil $moduleUtil)
    {
        $this->service = $service;
        $this->productUtil = $productUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /* ------------------------------------------------------------------ */
    /* Access                                                              */
    /* ------------------------------------------------------------------ */

    protected function authorizeAny(array $permissions)
    {
        foreach ($permissions as $permission) {
            if (auth()->user()->can($permission)) {
                return;
            }
        }
        abort(403, 'Unauthorized action.');
    }

    protected function businessId()
    {
        return request()->session()->get('user.business_id');
    }

    /**
     * A count of the business in a branch the user may work in.
     */
    protected function findCount($id)
    {
        $count = StockCount::where('business_id', $this->businessId())->findOrFail($id);
        $permitted = auth()->user()->permitted_locations();
        if ($permitted != 'all' && ! in_array($count->location_id, $permitted)) {
            abort(403, 'Unauthorized action.');
        }

        return $count;
    }

    protected function canSeeCost()
    {
        return auth()->user()->can('view_purchase_price');
    }

    protected function fail($e)
    {
        if (! ($e instanceof \RuntimeException)) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
        }
        $msg = $e instanceof \RuntimeException ? $e->getMessage() : __('messages.something_went_wrong');

        return ['success' => 0, 'msg' => $msg];
    }

    /* ------------------------------------------------------------------ */
    /* List                                                                */
    /* ------------------------------------------------------------------ */

    public function index()
    {
        $this->authorizeAny(['stock_count.view', 'stock_count.create', 'stock_count.approve']);
        $business_id = $this->businessId();

        if (request()->ajax()) {
            $query = StockCount::where('stock_counts.business_id', $business_id)
                ->join('business_locations as BL', 'BL.id', '=', 'stock_counts.location_id')
                ->leftJoin('users as u', 'u.id', '=', 'stock_counts.created_by')
                ->select(
                    'stock_counts.*',
                    'BL.name as location_name',
                    DB::raw("TRIM(CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,''))) as added_by"),
                    DB::raw('(SELECT COUNT(*) FROM stock_count_lines l WHERE l.stock_count_id = stock_counts.id) as items'),
                    DB::raw('(SELECT COUNT(*) FROM stock_count_lines l WHERE l.stock_count_id = stock_counts.id AND l.counted_qty IS NOT NULL) as counted'),
                    DB::raw('(SELECT COALESCE(SUM(-l.difference_value), 0) FROM stock_count_lines l WHERE l.stock_count_id = stock_counts.id AND l.counted_qty IS NOT NULL AND l.difference < 0) as est_shortage'),
                    DB::raw('(SELECT COALESCE(SUM(l.difference_value), 0) FROM stock_count_lines l WHERE l.stock_count_id = stock_counts.id AND l.counted_qty IS NOT NULL AND l.difference > 0) as est_surplus')
                );

            $permitted = auth()->user()->permitted_locations();
            if ($permitted != 'all') {
                $query->whereIn('stock_counts.location_id', $permitted);
            }
            if (! empty(request()->location_id)) {
                $query->where('stock_counts.location_id', request()->location_id);
            }
            if (! empty(request()->status)) {
                $query->where('stock_counts.status', request()->status);
            }
            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $query->whereBetween(DB::raw('date(stock_counts.count_date)'), [request()->start_date, request()->end_date]);
            }

            $see_cost = $this->canSeeCost();

            return DataTables::of($query)
                ->addColumn('action', function ($row) {
                    $html = '<a href="'.action([self::class, 'show'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary"><i class="fa fa-eye"></i> '
                        .($row->status == StockCount::STATUS_COUNTING && auth()->user()->can('stock_count.create') ? __('stock_count.continue_counting') : __('messages.view')).'</a>';
                    $html .= ' <a href="'.action([self::class, 'printCount'], [$row->id]).'" target="_blank" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info"><i class="fa fa-print"></i> '.__('messages.print').'</a>';
                    if ($row->status == StockCount::STATUS_COUNTING && auth()->user()->can('stock_count.create')) {
                        $html .= ' <button type="button" data-href="'.action([self::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error delete_stock_count"><i class="fa fa-trash"></i> '.__('messages.delete').'</button>';
                    }

                    return $html;
                })
                ->editColumn('count_date', fn ($row) => $this->productUtil->format_date($row->count_date, true))
                ->editColumn('status', fn ($row) => '<span class="label '.self::statusClass($row->status).'">'.e(__('stock_count.status_'.$row->status)).'</span>')
                ->addColumn('progress', fn ($row) => $row->counted.' / '.$row->items)
                ->addColumn('shortage', function ($row) use ($see_cost) {
                    if (! $see_cost) {
                        return '-';
                    }
                    $value = $row->status == StockCount::STATUS_COUNTING ? $row->est_shortage : $row->shortage_value;

                    return '<span class="text-danger">'.$this->productUtil->num_f($value, true).'</span>';
                })
                ->addColumn('surplus', function ($row) use ($see_cost) {
                    if (! $see_cost) {
                        return '-';
                    }
                    $value = $row->status == StockCount::STATUS_COUNTING ? $row->est_surplus : $row->surplus_value;

                    return '<span class="text-success">'.$this->productUtil->num_f($value, true).'</span>';
                })
                ->addColumn('net', function ($row) use ($see_cost) {
                    if (! $see_cost) {
                        return '-';
                    }
                    $net = $row->status == StockCount::STATUS_COUNTING ? $row->est_surplus - $row->est_shortage : $row->surplus_value - $row->shortage_value;

                    return '<span class="'.($net < 0 ? 'text-danger' : 'text-success').'">'.$this->productUtil->num_f($net, true).'</span>';
                })
                ->filterColumn('location_name', fn ($q, $k) => $q->where('BL.name', 'like', "%{$k}%"))
                ->filterColumn('added_by', fn ($q, $k) => $q->where(DB::raw("CONCAT(COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,''))"), 'like', "%{$k}%"))
                ->rawColumns(['action', 'status', 'shortage', 'surplus', 'net'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id, true);
        $statuses = collect([StockCount::STATUS_COUNTING, StockCount::STATUS_APPROVED, StockCount::STATUS_CANCELLED])
            ->mapWithKeys(fn ($s) => [$s => __('stock_count.status_'.$s)]);

        return view('stock_count.index', compact('business_locations', 'statuses'));
    }

    public static function statusClass($status)
    {
        return ['counting' => 'bg-yellow', 'approved' => 'bg-green', 'cancelled' => 'bg-gray'][$status] ?? 'bg-gray';
    }

    /* ------------------------------------------------------------------ */
    /* Create                                                              */
    /* ------------------------------------------------------------------ */

    public function create()
    {
        $this->authorizeAny(['stock_count.create']);
        $business_id = $this->businessId();

        $business_locations = BusinessLocation::forDropdown($business_id);
        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $scopes = collect(StockCount::SCOPES)->mapWithKeys(fn ($s) => [$s => __('stock_count.scope_'.$s)]);

        return view('stock_count.create', compact('business_locations', 'categories', 'brands', 'scopes'));
    }

    public function store(Request $request)
    {
        $this->authorizeAny(['stock_count.create']);
        $business_id = $this->businessId();

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([self::class, 'index']));
        }

        $request->validate([
            'location_id' => 'required|integer',
            'count_date' => 'required|string',
            'scope_type' => 'required|in:'.implode(',', StockCount::SCOPES),
            'scope_id' => 'nullable|integer|required_if:scope_type,category|required_if:scope_type,brand',
            'notes' => 'nullable|string|max:2000',
        ]);

        $location_id = (int) $request->location_id;
        if (! BusinessLocation::where('business_id', $business_id)->where('id', $location_id)->exists()) {
            abort(403, 'Unauthorized action.');
        }
        $permitted = auth()->user()->permitted_locations();
        if ($permitted != 'all' && ! in_array($location_id, $permitted)) {
            abort(403, 'Unauthorized action.');
        }
        if ($request->scope_type == 'category' && ! Category::where('business_id', $business_id)->where('id', $request->scope_id)->exists()) {
            abort(403, 'Unauthorized action.');
        }
        if ($request->scope_type == 'brand' && ! Brands::where('business_id', $business_id)->where('id', $request->scope_id)->exists()) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $count = $this->service->create($business_id, auth()->id(), [
                'location_id' => $location_id,
                'count_date' => $this->productUtil->uf_date($request->count_date, true),
                'scope_type' => $request->scope_type,
                'scope_id' => $request->scope_id,
                'notes' => $request->notes,
            ]);
        } catch (\Throwable $e) {
            return redirect()->action([self::class, 'index'])->with('status', $this->fail($e));
        }

        return redirect()->action([self::class, 'show'], [$count->id])
            ->with('status', ['success' => 1, 'msg' => __('stock_count.created', ['ref' => $count->ref_no])]);
    }

    /* ------------------------------------------------------------------ */
    /* Count screen / view                                                 */
    /* ------------------------------------------------------------------ */

    public function show($id)
    {
        $this->authorizeAny(['stock_count.view', 'stock_count.create', 'stock_count.approve']);
        $count = $this->findCount($id);
        $count->load(['location', 'creator', 'approver', 'canceller', 'shortageTransaction', 'surplusTransaction']);

        if ($count->isCounting()) {
            $this->service->refreshCosts($count);
        }

        $lines = $this->linesData($count);
        $summary = $this->service->summary($count);
        $reasons = collect(StockCount::REASONS)->mapWithKeys(fn ($r) => [$r => __('stock_count.reason_'.$r)]);
        $can_count = $count->isCounting() && auth()->user()->can('stock_count.create');
        $can_approve = $count->isCounting() && auth()->user()->can('stock_count.approve');
        $can_cancel = $count->isApproved() && auth()->user()->can('stock_count.cancel');
        $see_cost = $this->canSeeCost();
        $scope_label = $this->scopeLabel($count);

        return view('stock_count.show', compact('count', 'lines', 'summary', 'reasons', 'can_count', 'can_approve', 'can_cancel', 'see_cost', 'scope_label'));
    }

    protected function scopeLabel(StockCount $count)
    {
        $label = __('stock_count.scope_'.$count->scope_type);
        if ($count->scope_type == 'category') {
            $label .= ': '.Category::where('id', $count->scope_id)->value('name');
        } elseif ($count->scope_type == 'brand') {
            $label .= ': '.Brands::where('id', $count->scope_id)->value('name');
        }

        return $label;
    }

    /**
     * Lines of a count for the screen / exports.
     */
    protected function linesData(StockCount $count, $line_ids = null)
    {
        $see_cost = $this->canSeeCost();

        return DB::table('stock_count_lines as l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->leftJoin('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')
            ->leftJoin('units as un', 'un.id', '=', 'p.unit_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('l.stock_count_id', $count->id)
            ->when($line_ids !== null, fn ($q) => $q->whereIn('l.id', $line_ids))
            ->orderBy('p.name')
            ->orderBy('v.id')
            ->get([
                'l.id', 'l.product_id', 'l.variation_id', 'l.system_qty', 'l.book_qty', 'l.counted_qty', 'l.difference',
                'l.unit_cost', 'l.difference_value', 'l.reason', 'l.note',
                'p.name as product', 'p.type as product_type', 'p.sku', 'v.sub_sku', 'v.name as variation', 'pv.name as variation_group',
                'un.short_name as unit', 'c.name as category',
            ])
            ->map(function ($l) use ($see_cost) {
                $name = $l->product;
                if ($l->product_type == 'variable') {
                    $name .= ' - '.$l->variation_group.': '.$l->variation;
                }

                return [
                    'id' => $l->id,
                    'name' => $name,
                    'sku' => $l->sub_sku ?: $l->sku,
                    'skus' => array_values(array_filter(array_unique([(string) $l->sub_sku, $l->product_type == 'single' ? (string) $l->sku : '']))),
                    'unit' => $l->unit,
                    'category' => $l->category,
                    'system_qty' => (float) $l->system_qty,
                    'book_qty' => $l->book_qty === null ? null : (float) $l->book_qty,
                    'counted_qty' => $l->counted_qty === null ? null : (float) $l->counted_qty,
                    'difference' => (float) $l->difference,
                    'unit_cost' => $see_cost ? (float) $l->unit_cost : null,
                    'difference_value' => $see_cost ? (float) $l->difference_value : null,
                    'reason' => $l->reason,
                    'note' => $l->note,
                ];
            })
            ->values();
    }

    /**
     * Saves counted quantities (autosave of the count screen).
     */
    public function saveLines(Request $request, $id)
    {
        $this->authorizeAny(['stock_count.create']);
        $count = $this->findCount($id);

        try {
            $rows = (array) $request->input('lines', []);
            $this->service->saveCounts($count, $rows, auth()->id());

            return [
                'success' => 1,
                'lines' => $this->linesData($count, array_map('intval', array_keys($rows))),
                'summary' => $this->summaryForUser($count),
            ];
        } catch (\Throwable $e) {
            return $this->fail($e);
        }
    }

    protected function summaryForUser(StockCount $count)
    {
        $summary = $this->service->summary($count);
        if (! $this->canSeeCost()) {
            $summary['shortage_value'] = $summary['surplus_value'] = $summary['net_value'] = null;
        }

        return $summary;
    }

    /**
     * Scanned barcode / chosen item: the line of the count (added when outside the scope).
     */
    public function scan(Request $request, $id)
    {
        $this->authorizeAny(['stock_count.create']);
        $count = $this->findCount($id);
        if (! $count->isCounting()) {
            return ['success' => 0, 'msg' => __('stock_count.not_counting')];
        }

        $variation_id = $request->filled('variation_id')
            ? (int) $request->variation_id
            : $this->service->findVariationByCode($count->business_id, $request->input('code'));
        if (empty($variation_id)) {
            return ['success' => 0, 'msg' => __('stock_count.item_not_found')];
        }

        $line = $this->service->addVariation($count, $variation_id);
        if (empty($line)) {
            return ['success' => 0, 'msg' => __('stock_count.item_not_found')];
        }

        return [
            'success' => 1,
            'line' => $this->linesData($count, [$line->id])->first(),
            'summary' => $this->summaryForUser($count),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Excel                                                               */
    /* ------------------------------------------------------------------ */

    public function export($id)
    {
        $this->authorizeAny(['stock_count.view', 'stock_count.create', 'stock_count.approve']);
        $count = $this->findCount($id);
        $with_system = $count->isApproved() || request()->input('blind') != 1;

        $header = [__('stock_count.line_id'), __('product.sku'), __('sale.product'), __('product.unit')];
        if ($with_system) {
            $header[] = __('stock_count.system_qty');
        }
        $header[] = __('stock_count.counted_qty');
        $header[] = __('stock_count.reason');
        $header[] = __('stock_count.note');

        $rows = [$header];
        foreach ($this->linesData($count) as $l) {
            $row = [$l['id'], $l['sku'], $l['name'], $l['unit']];
            if ($with_system) {
                $row[] = $l['system_qty'];
            }
            $row[] = $l['counted_qty'];
            $row[] = $l['reason'] ? __('stock_count.reason_'.$l['reason']) : '';
            $row[] = $l['note'];
            $rows[] = $row;
        }

        $export = new class($rows) implements \Maatwebsite\Excel\Concerns\FromArray
        {
            protected $rows;

            public function __construct($rows)
            {
                $this->rows = $rows;
            }

            public function array(): array
            {
                return $this->rows;
            }
        };

        return Excel::download($export, str_replace('/', '-', $count->ref_no).'.xlsx');
    }

    /**
     * Imports counted quantities from the exported sheet (matched by line number, else by SKU).
     */
    public function import(Request $request, $id)
    {
        $this->authorizeAny(['stock_count.create']);
        $count = $this->findCount($id);

        try {
            $request->validate(['count_file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
            $sheet = Excel::toArray([], $request->file('count_file'))[0] ?? [];
            if (count($sheet) < 2) {
                throw new \RuntimeException(__('stock_count.import_empty'));
            }

            $header = array_map(fn ($h) => trim((string) $h), array_shift($sheet));
            $col = function ($label) use ($header) {
                $i = array_search($label, $header, true);

                return $i === false ? null : $i;
            };
            $c_id = $col(__('stock_count.line_id'));
            $c_sku = $col(__('product.sku'));
            $c_counted = $col(__('stock_count.counted_qty'));
            $c_reason = $col(__('stock_count.reason'));
            $c_note = $col(__('stock_count.note'));
            if ($c_counted === null || ($c_id === null && $c_sku === null)) {
                throw new \RuntimeException(__('stock_count.import_bad_header'));
            }

            $lines = $this->linesData($count);
            $by_id = $lines->keyBy('id');
            $by_sku = [];
            foreach ($lines as $l) {
                foreach ($l['skus'] as $sku) {
                    $by_sku[$sku] = $l['id'];
                }
            }
            $reason_by_label = collect(StockCount::REASONS)->mapWithKeys(fn ($r) => [__('stock_count.reason_'.$r) => $r, $r => $r]);

            $rows = [];
            $skipped = 0;
            foreach ($sheet as $r) {
                $counted = $r[$c_counted] ?? null;
                if ($counted === null || trim((string) $counted) === '') {
                    continue;
                }
                $line_id = null;
                if ($c_id !== null && ! empty($r[$c_id]) && $by_id->has((int) $r[$c_id])) {
                    $line_id = (int) $r[$c_id];
                } elseif ($c_sku !== null && isset($by_sku[trim((string) ($r[$c_sku] ?? ''))])) {
                    $line_id = $by_sku[trim((string) $r[$c_sku])];
                }
                if (empty($line_id) || ! is_numeric($counted)) {
                    $skipped++;

                    continue;
                }
                $row = ['counted_qty' => (string) $counted];
                if ($c_reason !== null && trim((string) ($r[$c_reason] ?? '')) !== '') {
                    $row['reason'] = $reason_by_label[trim((string) $r[$c_reason])] ?? null;
                }
                if ($c_note !== null && trim((string) ($r[$c_note] ?? '')) !== '') {
                    $row['note'] = (string) $r[$c_note];
                }
                $rows[$line_id] = $row;
            }

            $this->service->saveCounts($count, $rows, auth()->id());
            $output = ['success' => 1, 'msg' => __('stock_count.imported', ['count' => count($rows), 'skipped' => $skipped])];
        } catch (\Illuminate\Validation\ValidationException $e) {
            $output = ['success' => 0, 'msg' => implode(' ', $e->validator->errors()->all())];
        } catch (\Throwable $e) {
            $output = $this->fail($e);
        }

        return redirect()->action([self::class, 'show'], [$count->id])->with('status', $output);
    }

    /* ------------------------------------------------------------------ */
    /* Import page: a new count from an Excel file                         */
    /* ------------------------------------------------------------------ */

    public function importForm()
    {
        $this->authorizeAny(['stock_count.create']);
        $business_id = $this->businessId();

        $business_locations = BusinessLocation::forDropdown($business_id);
        $reasons = collect(StockCount::REASONS)->mapWithKeys(fn ($r) => [$r => __('stock_count.reason_'.$r)]);
        $can_approve = auth()->user()->can('stock_count.approve');

        return view('stock_count.import', compact('business_locations', 'reasons', 'can_approve'));
    }

    /**
     * Template to fill: every stock item of the business, with an empty counted quantity.
     */
    public function importTemplate()
    {
        $this->authorizeAny(['stock_count.create']);

        $rows = [[
            __('stock_count.col_sku'), __('stock_count.col_name'), __('stock_count.col_unit'),
            __('stock_count.col_counted'), __('stock_count.col_reason'), __('stock_count.col_note'),
        ]];
        foreach ($this->service->templateRows($this->businessId()) as [$sku, $name, $unit]) {
            $rows[] = [$sku, $name, $unit, null, null, null];
        }

        $rtl = in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur']);
        $export = new class($rows, $rtl) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\ShouldAutoSize, \Maatwebsite\Excel\Concerns\WithStyles, \Maatwebsite\Excel\Concerns\WithEvents, \Maatwebsite\Excel\Concerns\WithStrictNullComparison
        {
            protected $rows;

            protected $rtl;

            public function __construct($rows, $rtl)
            {
                $this->rows = $rows;
                $this->rtl = $rtl;
            }

            public function array(): array
            {
                return $this->rows;
            }

            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
            {
                return [1 => ['font' => ['bold' => true]]];
            }

            public function registerEvents(): array
            {
                return [
                    \Maatwebsite\Excel\Events\AfterSheet::class => function ($event) {
                        $sheet = $event->sheet->getDelegate();
                        $sheet->setRightToLeft($this->rtl);
                        $sheet->freezePane('A2');
                        // SKU as text, so codes such as 00123 keep their zeros
                        $last = max(2, count($this->rows));
                        $sheet->getStyle('A2:A'.$last)->getNumberFormat()->setFormatCode('@');
                        // The column to fill
                        $sheet->getStyle('D1:D'.$last)->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF5CC');
                        $sheet->getStyle('A1:F1')->getFill()->setFillType('solid')->getStartColor()->setRGB('DDEBF7');
                    },
                ];
            }
        };

        return Excel::download($export, 'stock-count-import-template.xlsx');
    }

    public function importStore(Request $request)
    {
        $this->authorizeAny(['stock_count.create']);
        $business_id = $this->businessId();

        $request->validate([
            'location_id' => 'required|integer',
            'count_date' => 'required|string',
            'count_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'notes' => 'nullable|string|max:2000',
        ]);
        $location_id = (int) $request->location_id;
        if (! BusinessLocation::where('business_id', $business_id)->where('id', $location_id)->exists()) {
            abort(403, 'Unauthorized action.');
        }
        $permitted = auth()->user()->permitted_locations();
        if ($permitted != 'all' && ! in_array($location_id, $permitted)) {
            abort(403, 'Unauthorized action.');
        }

        $back = redirect()->action([self::class, 'importForm'])->withInput($request->except('count_file'));

        try {
            $sheet = Excel::toArray([], $request->file('count_file'))[0] ?? [];
            array_shift($sheet); // header
            $parsed = $this->service->parseImportRows($business_id, $sheet);
            if (! empty($parsed['errors'])) {
                return $back->with('import_errors', $parsed['errors'])
                    ->with('status', ['success' => 0, 'msg' => __('stock_count.import_has_errors', ['count' => count($parsed['errors'])])]);
            }

            $count = $this->service->createFromImport($business_id, auth()->id(), [
                'location_id' => $location_id,
                'count_date' => $this->productUtil->uf_date($request->count_date, true),
                'notes' => $request->notes,
            ], $parsed['rows']);
        } catch (\Throwable $e) {
            return $back->with('status', $this->fail($e));
        }

        $msg = __('stock_count.import_done', ['ref' => $count->ref_no, 'count' => count($parsed['rows']), 'skipped' => $parsed['skipped']]);

        // Optional: approve right away (the count stays open for review when the approval fails)
        if ($request->boolean('approve_now') && auth()->user()->can('stock_count.approve')) {
            try {
                $this->service->approve($count, auth()->id());
                $msg .= ' — '.__('stock_count.approved_msg', ['ref' => $count->ref_no]);
            } catch (\Throwable $e) {
                return redirect()->action([self::class, 'show'], [$count->id])
                    ->with('status', ['success' => 0, 'msg' => $msg.' — '.$this->fail($e)['msg']]);
            }
        }

        return redirect()->action([self::class, 'show'], [$count->id])->with('status', ['success' => 1, 'msg' => $msg]);
    }

    /* ------------------------------------------------------------------ */
    /* Print                                                               */
    /* ------------------------------------------------------------------ */

    public function printCount($id)
    {
        $this->authorizeAny(['stock_count.view', 'stock_count.create', 'stock_count.approve']);
        $count = $this->findCount($id);
        $count->load(['location', 'creator', 'approver']);
        // Count sheet: blank quantities without the system quantity (blind count)
        $sheet = $count->isCounting() && request()->input('sheet') == 1;
        $lines = $this->linesData($count);
        $summary = $this->service->summary($count);
        $see_cost = $this->canSeeCost() && ! $sheet;
        $scope_label = $this->scopeLabel($count);
        $business = \App\Business::find($count->business_id);

        return view('stock_count.print', compact('count', 'lines', 'summary', 'sheet', 'see_cost', 'scope_label', 'business'));
    }

    /* ------------------------------------------------------------------ */
    /* Approve / cancel / delete                                           */
    /* ------------------------------------------------------------------ */

    public function approve($id)
    {
        $this->authorizeAny(['stock_count.approve']);
        $count = $this->findCount($id);

        try {
            $this->service->approve($count, auth()->id());
            $output = ['success' => 1, 'msg' => __('stock_count.approved_msg', ['ref' => $count->ref_no])];
        } catch (\Throwable $e) {
            $output = $this->fail($e);
        }

        return $output;
    }

    public function cancel(Request $request, $id)
    {
        $this->authorizeAny(['stock_count.cancel']);
        $count = $this->findCount($id);

        try {
            $this->service->cancel($count, auth()->id(), $request->input('reason'));
            $output = ['success' => 1, 'msg' => __('stock_count.cancelled_msg', ['ref' => $count->ref_no])];
        } catch (\Throwable $e) {
            $output = $this->fail($e);
        }

        return $output;
    }

    public function destroy($id)
    {
        $this->authorizeAny(['stock_count.create']);
        $count = $this->findCount($id);

        try {
            $this->service->delete($count);
            $output = ['success' => 1, 'msg' => __('stock_count.deleted_msg')];
        } catch (\Throwable $e) {
            $output = $this->fail($e);
        }

        return $output;
    }
}
