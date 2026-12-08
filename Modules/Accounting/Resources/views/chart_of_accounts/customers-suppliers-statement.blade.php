@extends('layouts.app')

@section('title', __('accounting::lang.customers_and_suppliers_statement_of_account_report'))

@php
    $contact_name = Lang::has('accounting::lang.' . $contact->name) ? __('accounting::lang.' . $contact->name) : ($contact->name ?: $contact->supplier_business_name);
@endphp

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.customers_and_suppliers_statement_of_account_report') - {{ $contact_name }} ({{ $contact->contact_id }})</h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-md-5">
                <div class="box box-solid">
                    <div class="box-body">
                        <table class="table table-condensed">
                            <tr>
                                <th>@lang('user.name'):</th>
                                <td>{{ $contact_name }} ({{ $contact->contact_id }})</td>
                            </tr>
                            <tr>
                                <th>@lang('accounting::lang.contact_ledger_accounts'):</th>
                                <td>
                                    @forelse ($contact_accounts as $contact_account)
                                        <a href="{{ route('accounting.ledger', $contact_account->id) }}">{{ $contact_account->gl_code }} - {{ $contact_account->name }}</a><br>
                                    @empty
                                        <span class="text-danger">@lang('accounting::lang.contact_has_no_ledger')</span>
                                    @endforelse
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
                        <div class="row">
                            <div class="col-sm-12">
                                <div class="form-group">
                                    {!! Form::label('contact_filter', __('accounting::lang.suppliers_and_customers') . ':') !!}
                                    {!! Form::select('contact_filter', $contact_dropdown, $contact->id, [
                                        'class' => 'form-control',
                                        'style' => 'width:100%',
                                        'id' => 'contact_filter',
                                    ]) !!}
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    {!! Form::label('start_date_filter', __('accounting::lang.from_date') . ':') !!}
                                    {!! Form::date('start_date_filter', $period['start'], ['class' => 'form-control', 'id' => 'start_date_filter']) !!}
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    {!! Form::label('end_date_filter', __('accounting::lang.to_date') . ':') !!}
                                    {!! Form::date('end_date_filter', $period['end'], ['class' => 'form-control', 'id' => 'end_date_filter']) !!}
                                </div>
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
    <script>
        $(document).ready(function() {
            $('#contact_filter').select2();
            $('#contact_filter').change(function() {
                window.location = base_path + '/accounting/reports/customers-suppliers-statement/' + $(this).val();
            });

            statement_table = init_statement_table(
                '{{ action([\Modules\Accounting\Http\Controllers\ReportController::class, 'customersSuppliersStatement'], [$contact->id]) }}',
                function(d) {
                    d.start_date = $('#start_date_filter').val();
                    d.end_date = $('#end_date_filter').val();
                }
            );

            $('#end_date_filter, #start_date_filter').on('change', function() {
                statement_table.ajax.reload();
            });
        });
    </script>
    @include('accounting::chart_of_accounts.partials.statement_js')
@stop
