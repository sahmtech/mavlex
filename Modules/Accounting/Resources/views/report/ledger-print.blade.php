@php
    $side = function ($balance) {
        return \Modules\Accounting\Utils\FinancialReports::sideLabel($balance);
    };
    $opening = $side($statement['opening']);
    $closing = $side($statement['closing']);
    $fmt = fn ($date) => app(\App\Utils\Util::class)->format_date($date);
@endphp
<div class="modal-dialog modal-lg" role="document" style="width: 95%; max-width: 1200px">
    <div class="modal-content" style="padding: 0px 20px">
        <div class="modal-header">
            <button type="button" class="close no-print" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">
                @lang('accounting::lang.account_statement'):
                {{ $account->gl_code }} - {{ $account->name }}
            </h4>
            <small class="text-muted">
                @if ($start_date || $end_date)
                    {{ $start_date ? $fmt($start_date) : '...' }} ~ {{ $end_date ? $fmt($end_date) : '...' }}
                @endif
            </small>
        </div>
        <div class="modal-body">
            <table class="table table-bordered table-condensed" style="font-size: 12px">
                <thead>
                    <tr style="background: #1e3a8a; color: #fff">
                        <th>@lang('messages.date')</th>
                        <th>@lang('lang_v1.description')</th>
                        <th>@lang('brand.note')</th>
                        <th>@lang('accounting::lang.cost_center')</th>
                        <th>@lang('account.debit')</th>
                        <th>@lang('account.credit')</th>
                        <th>@lang('lang_v1.balance')</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="background: #f1f5f9; font-weight: bold">
                        <td colspan="6">@lang('accounting::lang.balance_before_period')</td>
                        <td style="white-space: nowrap">@format_currency($opening['amount']) <small>{{ $opening['side'] }}</small></td>
                    </tr>
                    @foreach ($transactions as $transaction)
                        @php
                            [$label, $ref] = \Modules\Accounting\Utils\FinancialReports::lineTitle($transaction);
                            $balance = $side($transaction->balance);
                        @endphp
                        <tr>
                            <td style="white-space: nowrap">
                                {{ str_starts_with((string) $transaction->operation_date, '0000') ? '-' : $fmt($transaction->operation_date) }}
                            </td>
                            <td><b>{{ $label }}</b>@if ($ref)<br><small>{{ $ref }}</small>@endif</td>
                            <td>{{ $transaction->note }}</td>
                            <td>{{ $transaction->cost_center_name }}</td>
                            <td>@if ($transaction->debit > 0) @format_currency($transaction->debit) @endif</td>
                            <td>@if ($transaction->credit > 0) @format_currency($transaction->credit) @endif</td>
                            <td style="white-space: nowrap">@format_currency($balance['amount']) <small>{{ $balance['side'] }}</small></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr style="background: #eef2ff; font-weight: bold">
                        <td colspan="4">@lang('accounting::lang.period_total')</td>
                        <td>@format_currency($statement['total_debit'])</td>
                        <td>@format_currency($statement['total_credit'])</td>
                        <td style="white-space: nowrap">@format_currency($closing['amount']) <small>{{ $closing['side'] }}</small></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary no-print" aria-label="Print"
                onclick="$(this).closest('div.modal').printThis();">
                <i class="fa fa-print"></i> @lang('messages.print')
            </button>
            <button type="button" class="btn btn-default no-print" data-dismiss="modal">@lang('messages.close')</button>
        </div>
    </div>
</div>
