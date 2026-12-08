@extends('layouts.app')
@section('title', __('accounting::lang.bank_reconciliation'))

@section('content')
    @php $is_open = $recon->status == 'open'; @endphp
    <section class="content-header">
        <h1>@lang('accounting::lang.bank_reconciliation') #{{ $recon->id }}
            <small>{{ optional($recon->account)->gl_code }} - {{ optional($recon->account)->name }} / {{ $recon->statement_date->format('Y-m-d') }}</small>
            @if ($is_open)
                <span class="label label-warning">@lang('accounting::lang.br_status_open')</span>
            @else
                <span class="label label-success">@lang('accounting::lang.br_status_closed')</span>
            @endif
        </h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-md-5">
                @component('components.widget', ['class' => 'box-primary', 'title' => __('accounting::lang.br_summary')])
                    <table class="table table-condensed" id="br_summary">
                        <tr><th>@lang('accounting::lang.statement_balance')</th><td class="text-right" id="s_statement">{{ number_format($summary['statement_balance'], 2) }}</td></tr>
                        <tr><th>+ @lang('accounting::lang.br_deposits_in_transit')</th><td class="text-right" id="s_transit">{{ number_format($summary['deposits_in_transit'], 2) }}</td></tr>
                        <tr><th>- @lang('accounting::lang.br_outstanding_payments')</th><td class="text-right" id="s_outstanding">{{ number_format($summary['outstanding_payments'], 2) }}</td></tr>
                        <tr class="active"><th>= @lang('accounting::lang.br_adjusted_bank_balance')</th><td class="text-right" id="s_adjusted">{{ number_format($summary['adjusted_bank_balance'], 2) }}</td></tr>
                        <tr><th>@lang('accounting::lang.book_balance')</th><td class="text-right" id="s_book">{{ number_format($summary['book_balance'], 2) }}</td></tr>
                        <tr id="diff_row" class="{{ abs($summary['difference']) < 0.005 ? 'success' : 'danger' }}">
                            <th>@lang('accounting::lang.br_difference')</th><td class="text-right"><strong id="s_diff">{{ number_format($summary['difference'], 2) }}</strong></td>
                        </tr>
                    </table>
                    @if ($recon->notes)
                        <p><strong>@lang('accounting::lang.additional_notes'):</strong> {{ $recon->notes }}</p>
                    @endif
                    @if (! $is_open && $recon->completed_at)
                        <p class="text-muted">@lang('accounting::lang.br_completed_at'): {{ $recon->completed_at }}</p>
                    @endif
                @endcomponent
            </div>
            <div class="col-md-7">
                <div class="callout callout-info">
                    <p>@lang('accounting::lang.br_show_help')</p>
                </div>
            </div>
        </div>

        {!! Form::open(['url' => route('accounting.bank-reconciliation.items', $recon->id), 'method' => 'post', 'id' => 'br_form']) !!}
        @component('components.widget', ['class' => 'box-solid', 'title' => __('accounting::lang.br_lines')])
            @if ($is_open)
                <div style="margin-bottom:10px">
                    <button type="button" class="btn btn-xs btn-default" id="check_all">@lang('accounting::lang.br_check_all')</button>
                    <button type="button" class="btn btn-xs btn-default" id="uncheck_all">@lang('accounting::lang.br_uncheck_all')</button>
                </div>
            @endif
            <div class="table-responsive">
                <table class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th style="width:60px">@lang('accounting::lang.cleared')</th>
                            <th>@lang('messages.date')</th>
                            <th>@lang('accounting::lang.reference')</th>
                            <th>@lang('lang_v1.description')</th>
                            <th>@lang('accounting::lang.br_deposit')</th>
                            <th>@lang('accounting::lang.br_withdrawal')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" name="cleared[]" value="{{ $item->id }}" class="cleared_cb"
                                        data-type="{{ $item->type }}" data-amount="{{ (float) $item->amount }}"
                                        {{ $item->is_cleared ? 'checked' : '' }} {{ $is_open ? '' : 'disabled' }}>
                                </td>
                                <td>{{ \Carbon\Carbon::parse($item->operation_date)->format('Y-m-d') }}</td>
                                <td>{{ $item->ref_no }}</td>
                                <td>{{ $item->label }}{{ $item->doc_note ? ' - ' . $item->doc_note : '' }}</td>
                                <td class="text-right">{{ $item->type == 'debit' ? number_format($item->amount, 2) : '' }}</td>
                                <td class="text-right">{{ $item->type == 'credit' ? number_format($item->amount, 2) : '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center">@lang('accounting::lang.br_no_lines')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($is_open)
                <button type="submit" class="btn btn-primary">@lang('accounting::lang.br_save_progress')</button>
                <button type="submit" name="complete" value="1" class="btn btn-success" id="complete_btn">
                    <i class="fas fa-check"></i> @lang('accounting::lang.mark_reconciled')
                </button>
            @endif
        @endcomponent
        {!! Form::close() !!}

        <a href="{{ action([\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'index']) }}" class="btn btn-default">@lang('messages.back')</a>
    </section>
@endsection

@section('javascript')
    <script type="text/javascript">
        (function() {
            var statement = {{ $summary['statement_balance'] }};
            var book = {{ $summary['book_balance'] }};

            function fmt(n) {
                return (Math.round(n * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            }

            function recalc() {
                var transit = 0, outstanding = 0;
                $('.cleared_cb').each(function() {
                    if (this.checked) return;
                    var amount = parseFloat($(this).data('amount')) || 0;
                    if ($(this).data('type') == 'debit') transit += amount; else outstanding += amount;
                });
                var adjusted = statement + transit - outstanding;
                var diff = Math.round((book - adjusted) * 100) / 100;
                $('#s_transit').text(fmt(transit));
                $('#s_outstanding').text(fmt(outstanding));
                $('#s_adjusted').text(fmt(adjusted));
                $('#s_diff').text(fmt(diff));
                $('#diff_row').toggleClass('success', diff === 0).toggleClass('danger', diff !== 0);
                $('#complete_btn').prop('disabled', diff !== 0);
            }

            $(document).on('change', '.cleared_cb', recalc);
            $('#check_all').on('click', function() { $('.cleared_cb').prop('checked', true); recalc(); });
            $('#uncheck_all').on('click', function() { $('.cleared_cb').prop('checked', false); recalc(); });
            @if ($is_open) recalc(); @endif
        })();
    </script>
@endsection
