@extends('layouts.app')
@section('title', __('table_orders.table_orders'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('table_orders.table_orders')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('table_orders.subtitle')</small>
    </h1>
</section>

<section class="content">
    @component('components.filters', ['title' => __('report.filters')])
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('to_location_id', __('purchase.business_location') . ':') !!}
                {!! Form::select('to_location_id', $business_locations, null, ['class' => 'form-control select2', 'style' => 'width:100%']) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('to_status', __('sale.status') . ':') !!}
                {!! Form::select('to_status', $statuses, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('lang_v1.all')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('to_source', __('table_orders.source') . ':') !!}
                {!! Form::select('to_source', $sources, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('lang_v1.all')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('to_date_range', __('report.date_range') . ':') !!}
                {!! Form::text('to_date_range', null, ['placeholder' => __('lang_v1.select_a_date_range'), 'class' => 'form-control', 'readonly']) !!}
            </div>
        </div>
    @endcomponent

    @component('components.widget', ['class' => 'box-primary', 'title' => __('table_orders.all_orders')])
        @slot('tool')
            <div class="box-tools">
                <label style="font-weight:normal; margin:0 12px;">
                    <input type="checkbox" id="to_auto_refresh" checked> @lang('table_orders.auto_refresh')
                </label>
            </div>
        @endslot
        <div class="table-responsive">
            <table class="table table-bordered table-striped" id="table_orders_table" style="width:100%">
                <thead>
                    <tr>
                        <th>@lang('messages.action')</th>
                        <th>@lang('table_orders.order_no')</th>
                        <th>@lang('messages.date')</th>
                        <th>@lang('business.location')</th>
                        <th>@lang('table_orders.table')</th>
                        <th>@lang('table_orders.source')</th>
                        <th>@lang('table_orders.staff')</th>
                        <th>@lang('sale.total')</th>
                        <th>@lang('sale.status')</th>
                        <th>@lang('sale.invoice_no')</th>
                    </tr>
                </thead>
            </table>
        </div>
    @endcomponent
</section>

<div class="modal fade table_order_modal" tabindex="-1" role="dialog"></div>
@stop

@section('javascript')
<script>
$(document).ready(function () {
    $('#to_date_range').daterangepicker(dateRangeSettings, function (start, end) {
        $('#to_date_range').val(start.format(moment_date_format) + ' ~ ' + end.format(moment_date_format));
        table_orders_table.ajax.reload();
    });
    $('#to_date_range').val('').on('cancel.daterangepicker', function () {
        $(this).val('');
        table_orders_table.ajax.reload();
    });

    var table_orders_table = $('#table_orders_table').DataTable({
        processing: true,
        serverSide: true,
        fixedHeader: false,
        aaSorting: [[2, 'desc']],
        ajax: {
            url: '{{ action([\App\Http\Controllers\Restaurant\TableOrderController::class, 'index']) }}',
            data: function (d) {
                d.location_id = $('#to_location_id').val();
                d.status = $('#to_status').val();
                d.source = $('#to_source').val();
                if ($('#to_date_range').val()) {
                    d.start_date = $('#to_date_range').data('daterangepicker').startDate.format('YYYY-MM-DD');
                    d.end_date = $('#to_date_range').data('daterangepicker').endDate.format('YYYY-MM-DD');
                }
            }
        },
        columns: [
            { data: 'action', name: 'action', orderable: false, searchable: false },
            { data: 'order_no', name: 'table_orders.order_no' },
            { data: 'created_at', name: 'table_orders.created_at', searchable: false },
            { data: 'location_name', name: 'BL.name' },
            { data: 'table_name', name: 'T.name' },
            { data: 'source', name: 'table_orders.source', searchable: false },
            { data: 'staff', name: 'staff' },
            { data: 'amount', name: 'amount', searchable: false },
            { data: 'status', name: 'table_orders.status', searchable: false },
            { data: 'invoice_no', name: 'table_orders.invoice_no' }
        ]
    });

    $('#to_location_id, #to_status, #to_source').change(function () {
        table_orders_table.ajax.reload();
    });

    // New orders appear without reloading the page
    var loading = false;
    $('#table_orders_table').on('preXhr.dt', function () { loading = true; }).on('xhr.dt', function () { loading = false; });
    setInterval(function () {
        if ($('#to_auto_refresh').is(':checked') && !document.hidden && !loading) {
            table_orders_table.ajax.reload(null, false);
        }
    }, 10000);
});
</script>
@endsection
