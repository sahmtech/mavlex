@php
    $is_receipt = $voucher->voucher_type == \Modules\Accounting\Entities\AccountingVoucher::TYPE_RECEIPT;
    $util = app(\App\Utils\Util::class);
    $party = $voucher->contact
        ? ($voucher->contact->name ?: $voucher->contact->supplier_business_name)
        : ($voucher->account ? $voucher->account->gl_code . ' - ' . $voucher->account->name : '-');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), config('constants.langs_rtl', ['ar'])) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $is_receipt ? __('accounting::lang.receipt_voucher') : __('accounting::lang.payment_voucher') }} {{ $voucher->voucher_no }}</title>
    <style>
        body { font-family: Tahoma, Arial, sans-serif; font-size: 14px; color: #222; margin: 24px; }
        .doc { max-width: 780px; margin: 0 auto; border: 2px solid #333; padding: 24px; position: relative; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #999; padding-bottom: 12px; }
        .head h1 { margin: 0; font-size: 24px; }
        .head .biz { font-size: 16px; font-weight: bold; }
        table.info { width: 100%; margin-top: 16px; border-collapse: collapse; }
        table.info th { text-align: start; width: 28%; padding: 7px; background: #f3f3f3; border: 1px solid #ccc; }
        table.info td { padding: 7px; border: 1px solid #ccc; }
        .amount { font-size: 20px; font-weight: bold; }
        table.lines { width: 100%; margin-top: 16px; border-collapse: collapse; font-size: 13px; }
        table.lines th, table.lines td { border: 1px solid #ccc; padding: 5px; }
        table.lines th { background: #f3f3f3; }
        .num { text-align: end; white-space: nowrap; }
        .sign { display: flex; justify-content: space-between; margin-top: 48px; }
        .sign div { width: 30%; text-align: center; border-top: 1px solid #555; padding-top: 6px; }
        .cancelled { position: absolute; top: 40%; left: 10%; right: 10%; text-align: center; font-size: 64px; color: rgba(200, 0, 0, .25); transform: rotate(-18deg); font-weight: bold; pointer-events: none; }
        .no-print { text-align: center; margin: 16px; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button onclick="window.print()">@lang('messages.print')</button></div>
    <div class="doc">
        @if ($voucher->isCancelled())
            <div class="cancelled">@lang('accounting::lang.voucher_cancelled')</div>
        @endif
        <div class="head">
            <div>
                <div class="biz">{{ optional($business)->name }}</div>
                @if (optional($business)->tax_number_1)
                    <div>{{ $business->tax_label_1 }}: {{ $business->tax_number_1 }}</div>
                @endif
            </div>
            <div style="text-align:center">
                <h1>{{ $is_receipt ? __('accounting::lang.receipt_voucher') : __('accounting::lang.payment_voucher') }}</h1>
                <div style="font-size:18px">{{ $voucher->voucher_no }}</div>
            </div>
            <div>{{ $util->format_date($voucher->voucher_date, true) }}</div>
        </div>

        <table class="info">
            <tr><th>{{ $is_receipt ? __('accounting::lang.received_from') : __('accounting::lang.paid_to') }}</th><td>{{ $party }}</td></tr>
            <tr><th>@lang('accounting::lang.amount')</th><td class="amount">{{ $util->num_f($voucher->amount, true) }}</td></tr>
            @if ($voucher->method)
                <tr><th>@lang('accounting::lang.payment_method')</th><td>{{ $methods[$voucher->method] ?? $voucher->method }}</td></tr>
            @endif
            @if ($voucher->cashAccount)
                <tr><th>{{ $is_receipt ? __('accounting::lang.deposit_to') : __('accounting::lang.paid_from') }}</th><td>{{ $voucher->cashAccount->gl_code }} - {{ $voucher->cashAccount->name }}</td></tr>
            @endif
            @if ($voucher->transaction)
                <tr><th>@lang('accounting::lang.invoice_no')</th><td>{{ $voucher->transaction->invoice_no ?: $voucher->transaction->ref_no }}</td></tr>
            @endif
            @if ($voucher->note)
                <tr><th>@lang('accounting::lang.note')</th><td>{{ $voucher->note }}</td></tr>
            @endif
            @if ($voucher->isCancelled())
                <tr><th>@lang('accounting::lang.voucher_cancel_reason')</th><td>{{ $voucher->cancel_reason }} ({{ $util->format_date($voucher->cancelled_at, true) }})</td></tr>
            @endif
        </table>

        @if ($lines->count())
            <table class="lines">
                <thead>
                    <tr>
                        <th colspan="3" style="text-align:start">@lang('accounting::lang.voucher_entry') {{ optional($mapping)->ref_no }}</th>
                    </tr>
                    <tr>
                        <th>@lang('accounting::lang.account')</th>
                        <th>@lang('accounting::lang.debit')</th>
                        <th>@lang('accounting::lang.credit')</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr>
                            <td>{{ optional($line->account)->gl_code }} - {{ optional($line->account)->name }}</td>
                            <td class="num">{{ $line->type == 'debit' ? $util->num_f($line->amount) : '' }}</td>
                            <td class="num">{{ $line->type == 'credit' ? $util->num_f($line->amount) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="sign">
            <div>@lang('accounting::lang.prepared_by'): {{ optional($voucher->creator)->first_name }} {{ optional($voucher->creator)->last_name }}</div>
            <div>@lang('accounting::lang.accountant')</div>
            <div>{{ $is_receipt ? __('accounting::lang.receiver_signature') : __('accounting::lang.recipient_signature') }}</div>
        </div>
    </div>
    <script>window.onload = function() { setTimeout(function() { window.print(); }, 300); };</script>
</body>
</html>
