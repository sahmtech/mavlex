@extends('layouts.app')

@section('title', __('accounting::lang.ledger'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.ledger') - {{ $account->name }}</h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-md-5">
                <div class="box box-solid">
                    <div class="box-body">
                        <table class="table table-condensed">
                            <tr>
                                <th>@lang('user.name'):</th>
                                <td>
                                    {{ $account->name }}
                                    @if (!empty($account->gl_code))
                                        ({{ $account->gl_code }})
                                    @endif
                                    @if ($is_parent)
                                        <br><small class="text-muted">@lang('accounting::lang.statement_includes_sub_accounts')</small>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th>@lang('accounting::lang.account_type'):</th>
                                <td>
                                    @if (!empty($account->account_primary_type))
                                        {{ __('accounting::lang.' . $account->account_primary_type) }}
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th>@lang('accounting::lang.account_sub_type'):</th>
                                <td>
                                    @if (!empty($account->account_sub_type))
                                        {{ __('accounting::lang.' . $account->account_sub_type->name) }}
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th>@lang('accounting::lang.current_balance'):</th>
                                <td><b>@format_currency($current_bal['amount'])</b> {{ $current_bal['side'] }}</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-md-7">
                <div class="box box-solid">
                    <div class="box-header">
                        <h3 class="box-title"> <i class="fa fa-filter" aria-hidden="true"></i> @lang('report.filters'):</h3>
                    </div>
                    <div class="box-body">
                        <div class="col-sm-6">
                            <div class="form-group">
                                {!! Form::label('transaction_date_range', __('report.date_range') . ':') !!}
                                <div class="input-group">
                                    <span class="input-group-addon"><i class="fa fa-calendar"></i></span>
                                    {!! Form::text('transaction_date_range', null, [
                                        'class' => 'form-control',
                                        'readonly',
                                        'placeholder' => __('report.date_range'),
                                    ]) !!}
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                {!! Form::label('all_accounts', __('accounting::lang.account') . ':') !!}
                                {!! Form::select('account_filter', [$account->id => $account->name], $account->id, [
                                    'class' => 'form-control accounts-dropdown',
                                    'style' => 'width:100%',
                                    'id' => 'account_filter',
                                    'data-default' => $account->id,
                                ]) !!}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-sm-12">
                <div class="box">
                    <div class="box-body">
                        @include('accounting::chart_of_accounts.partials.statement_table')
                    </div>
                </div>
            </div>
        </div>
    </section>
@stop

@section('javascript')
    @include('accounting::accounting.common_js')
    <script>
        $(document).ready(function() {
            $('#account_filter').change(function() {
                window.location = base_path + '/accounting/ledger/' + $(this).val();
            });

            dateRangeSettings.startDate = moment('{{ $period['start'] }}');
            dateRangeSettings.endDate = moment('{{ $period['end'] }}');
            $('#transaction_date_range').daterangepicker(
                dateRangeSettings,
                function(start, end) {
                    $('#transaction_date_range').val(start.format(moment_date_format) + ' ~ ' + end.format(moment_date_format));
                    statement_table.ajax.reload();
                }
            );
            $('#transaction_date_range').val(
                moment('{{ $period['start'] }}').format(moment_date_format) + ' ~ ' +
                moment('{{ $period['end'] }}').format(moment_date_format)
            );
            $('#transaction_date_range').on('cancel.daterangepicker', function() {
                $('#transaction_date_range').val('');
                statement_table.ajax.reload();
            });

            statement_table = init_statement_table(
                '{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'ledger'], [$account->id]) }}',
                function(d) {
                    if ($('#transaction_date_range').val()) {
                        var picker = $('input#transaction_date_range').data('daterangepicker');
                        d.start_date = picker.startDate.format('YYYY-MM-DD');
                        d.end_date = picker.endDate.format('YYYY-MM-DD');
                    }
                }
            );
        });
    </script>
    @include('accounting::chart_of_accounts.partials.statement_js')
@stop
