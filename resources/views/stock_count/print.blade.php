@php
    $util = app(\App\Utils\Util::class);
    $rtl = in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur']);
    $q = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 4, '.', ','), '0'), '.');
    $m = fn ($n) => $util->num_f($n);
    $reasons = collect(\App\StockCount::REASONS)->mapWithKeys(fn ($r) => [$r => __('stock_count.reason_' . $r)]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $sheet ? __('stock_count.count_sheet') : __('stock_count.variance_report') }} {{ $count->ref_no }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Tahoma, Arial, sans-serif; font-size: 12px; color: #111; margin: 18px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 14px; margin: 0; color: #444; font-weight: normal; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #333; padding-bottom: 8px; margin-bottom: 10px; }
        .meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px 16px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 4px 6px; text-align: {{ $rtl ? 'right' : 'left' }}; vertical-align: top; }
        th { background: #eee; }
        td.n { text-align: center; white-space: nowrap; }
        .neg { color: #b00; } .pos { color: #070; }
        .summary { display: flex; gap: 10px; margin: 10px 0; flex-wrap: wrap; }
        .summary div { border: 1px solid #bbb; padding: 6px 10px; min-width: 120px; }
        .summary b { display: block; font-size: 14px; }
        .sign { display: grid; grid-template-columns: repeat(3, 1fr); gap: 30px; margin-top: 40px; }
        .sign div { border-top: 1px solid #333; padding-top: 4px; text-align: center; }
        .blank { height: 22px; }
        @media print { .no-print { display: none; } body { margin: 6mm; } thead { display: table-header-group; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:10px;"><button onclick="window.print()">{{ __('messages.print') }}</button></div>

    <div class="head">
        <div>
            <h1>{{ $sheet ? __('stock_count.count_sheet') : __('stock_count.variance_report') }}</h1>
            <h2>{{ $business->name ?? '' }} — {{ optional($count->location)->name }}</h2>
        </div>
        <div style="text-align:center">
            <div dir="ltr" style="font-size:16px;font-weight:bold">{{ $count->ref_no }}</div>
            <div>{{ __('stock_count.status_' . $count->status) }}</div>
        </div>
    </div>

    <div class="meta">
        <div><b>{{ __('stock_count.count_date') }}:</b> {{ $util->format_date($count->count_date, true) }}</div>
        <div><b>{{ __('stock_count.scope') }}:</b> {{ $scope_label }}</div>
        <div><b>{{ __('lang_v1.added_by') }}:</b> {{ optional($count->creator)->user_full_name }}</div>
        @if($count->approved_at)
            <div><b>{{ __('stock_count.approved_by') }}:</b> {{ optional($count->approver)->user_full_name }} — {{ $util->format_date($count->approved_at, true) }}</div>
        @endif
        @if($count->notes)
            <div style="grid-column: span 3"><b>{{ __('stock_count.notes') }}:</b> {{ $count->notes }}</div>
        @endif
    </div>

    @if(!$sheet)
        <div class="summary">
            <div>{{ __('stock_count.items') }}<b>{{ $summary['items'] }}</b></div>
            <div>{{ __('stock_count.counted_items') }}<b>{{ $summary['counted'] }}</b></div>
            <div>{{ __('stock_count.matched_items') }}<b>{{ $summary['matched_items'] }}</b></div>
            <div>{{ __('stock_count.shortage') }}<b class="neg">{{ $summary['shortage_items'] }}@if($see_cost) — {{ $m($summary['shortage_value']) }}@endif</b></div>
            <div>{{ __('stock_count.surplus') }}<b class="pos">{{ $summary['surplus_items'] }}@if($see_cost) — {{ $m($summary['surplus_value']) }}@endif</b></div>
            @if($see_cost)
                <div>{{ __('stock_count.net_value') }}<b class="{{ $summary['net_value'] < 0 ? 'neg' : 'pos' }}">{{ $m($summary['net_value']) }}</b></div>
            @endif
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width:30px">#</th>
                <th>{{ __('product.sku') }}</th>
                <th>{{ __('sale.product') }}</th>
                <th>{{ __('product.unit') }}</th>
                @if($sheet)
                    <th style="width:110px">{{ __('stock_count.counted_qty') }}</th>
                    <th style="width:160px">{{ __('stock_count.note') }}</th>
                @else
                    <th>{{ __('stock_count.system_qty') }}</th>
                    <th>{{ __('stock_count.counted_qty') }}</th>
                    <th>{{ __('stock_count.difference') }}</th>
                    @if($see_cost)
                        <th>{{ __('stock_count.unit_cost') }}</th>
                        <th>{{ __('stock_count.difference_value') }}</th>
                    @endif
                    <th>{{ __('stock_count.reason') }}</th>
                    <th>{{ __('stock_count.note') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php $i = 0; @endphp
            @foreach($lines as $l)
                @php
                    // The report lists only the counted items with a variance; the sheet lists everything
                    if (!$sheet && ($l['counted_qty'] === null || (float) $l['difference'] == 0) && request()->input('all') != 1) continue;
                    $i++;
                @endphp
                <tr>
                    <td class="n">{{ $i }}</td>
                    <td dir="ltr">{{ $l['sku'] }}</td>
                    <td>{{ $l['name'] }}</td>
                    <td>{{ $l['unit'] }}</td>
                    @if($sheet)
                        <td class="blank"></td>
                        <td></td>
                    @else
                        <td class="n">{{ $q($l['book_qty'] ?? $l['system_qty']) }}</td>
                        <td class="n">{{ $q($l['counted_qty']) }}</td>
                        <td class="n {{ $l['difference'] < 0 ? 'neg' : ($l['difference'] > 0 ? 'pos' : '') }}">{{ $l['counted_qty'] === null ? '' : $q($l['difference']) }}</td>
                        @if($see_cost)
                            <td class="n">{{ $m($l['unit_cost']) }}</td>
                            <td class="n {{ $l['difference_value'] < 0 ? 'neg' : ($l['difference_value'] > 0 ? 'pos' : '') }}">{{ $l['counted_qty'] === null ? '' : $m($l['difference_value']) }}</td>
                        @endif
                        <td>{{ $l['reason'] ? ($reasons[$l['reason']] ?? '') : '' }}</td>
                        <td>{{ $l['note'] }}</td>
                    @endif
                </tr>
            @endforeach
            @if($i == 0)
                <tr><td colspan="12" style="text-align:center">{{ __('stock_count.no_variances') }}</td></tr>
            @endif
        </tbody>
    </table>

    @if(!$sheet && request()->input('all') != 1)
        <p class="no-print"><a href="?all=1">{{ __('stock_count.print_all_items') }}</a></p>
    @endif

    <div class="sign">
        <div>{{ __('stock_count.sign_counter') }}</div>
        <div>{{ __('stock_count.sign_reviewer') }}</div>
        <div>{{ __('stock_count.sign_approver') }}</div>
    </div>
</body>
</html>
