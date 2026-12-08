@extends('layouts.app')
@section('title', __('stock_count.stock_counts'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('stock_count.stock_counts')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('stock_count.subtitle')</small>
    </h1>
</section>

<section class="content">
    @component('components.filters', ['title' => __('report.filters')])
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('sc_location_id', __('purchase.business_location') . ':') !!}
                {!! Form::select('sc_location_id', $business_locations, null, ['class' => 'form-control select2', 'style' => 'width:100%']) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('sc_status', __('sale.status') . ':') !!}
                {!! Form::select('sc_status', $statuses, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('lang_v1.all')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('sc_date_range', __('report.date_range') . ':') !!}
                {!! Form::text('sc_date_range', null, ['placeholder' => __('lang_v1.select_a_date_range'), 'class' => 'form-control', 'readonly']) !!}
            </div>
        </div>
    @endcomponent

    @component('components.widget', ['class' => 'box-primary', 'title' => __('stock_count.all_counts')])
        @can('stock_count.create')
            @slot('tool')
                <div class="box-tools">
                    <button type="button" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full pull-right btn-modal"
                        data-href="{{ action([\App\Http\Controllers\StockCountController::class, 'create']) }}" data-container=".stock_count_modal">
                        <i class="fa fa-plus"></i> @lang('stock_count.new_count')
                    </button>
                    <a href="{{ action([\App\Http\Controllers\StockCountController::class, 'importForm']) }}"
                        class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-success tw-rounded-full pull-right" style="margin-left:8px;">
                        <i class="fa fa-file-excel-o"></i> @lang('stock_count.import_page')
                    </a>
                </div>
            @endslot
        @endcan
        <div class="table-responsive">
            <table class="table table-bordered table-striped" id="stock_count_table" style="width:100%">
                <thead>
                    <tr>
                        <th>@lang('messages.action')</th>
                        <th>@lang('purchase.ref_no')</th>
                        <th>@lang('messages.date')</th>
                        <th>@lang('business.location')</th>
                        <th>@lang('sale.status')</th>
                        <th>@lang('stock_count.progress')</th>
                        <th>@lang('stock_count.shortage_value')</th>
                        <th>@lang('stock_count.surplus_value')</th>
                        <th>@lang('stock_count.net_value')</th>
                        <th>@lang('lang_v1.added_by')</th>
                    </tr>
                </thead>
            </table>
        </div>
    @endcomponent
</section>

<div class="modal fade stock_count_modal" tabindex="-1" role="dialog"></div>
@stop

@section('javascript')
<script>
$(document).ready(function () {
    $('#sc_date_range').daterangepicker(dateRangeSettings, function (start, end) {
        $('#sc_date_range').val(start.format(moment_date_format) + ' ~ ' + end.format(moment_date_format));
        stock_count_table.ajax.reload();
    });
    $('#sc_date_range').on('cancel.daterangepicker', function () {
        $(this).val('');
        stock_count_table.ajax.reload();
    });

    var stock_count_table = $('#stock_count_table').DataTable({
        processing: true,
        serverSide: true,
        fixedHeader: false,
        aaSorting: [[2, 'desc']],
        ajax: {
            url: '{{ action([\App\Http\Controllers\StockCountController::class, 'index']) }}',
            data: function (d) {
                d.location_id = $('#sc_location_id').val();
                d.status = $('#sc_status').val();
                if ($('#sc_date_range').val()) {
                    d.start_date = $('#sc_date_range').data('daterangepicker').startDate.format('YYYY-MM-DD');
                    d.end_date = $('#sc_date_range').data('daterangepicker').endDate.format('YYYY-MM-DD');
                }
            }
        },
        columns: [
            { data: 'action', name: 'action', orderable: false, searchable: false },
            { data: 'ref_no', name: 'stock_counts.ref_no' },
            { data: 'count_date', name: 'stock_counts.count_date' },
            { data: 'location_name', name: 'location_name' },
            { data: 'status', name: 'stock_counts.status' },
            { data: 'progress', name: 'progress', orderable: false, searchable: false },
            { data: 'shortage', name: 'shortage', orderable: false, searchable: false },
            { data: 'surplus', name: 'surplus', orderable: false, searchable: false },
            { data: 'net', name: 'net', orderable: false, searchable: false },
            { data: 'added_by', name: 'added_by' }
        ]
    });

    $('#sc_location_id, #sc_status').change(function () {
        stock_count_table.ajax.reload();
    });

    $(document).on('click', '.delete_stock_count', function () {
        var href = $(this).data('href');
        swal({ title: LANG.sure, icon: 'warning', buttons: true, dangerMode: true }).then(function (ok) {
            if (!ok) return;
            $.ajax({
                method: 'DELETE', url: href, dataType: 'json',
                success: function (r) {
                    if (r.success) { toastr.success(r.msg); stock_count_table.ajax.reload(); }
                    else { toastr.error(r.msg); }
                }
            });
        });
    });

    $('.stock_count_modal').on('shown.bs.modal', function () {
        var $m = $(this);
        $m.find('.select2').select2({ dropdownParent: $m });
        $m.find('#count_date').datetimepicker({ format: moment_date_format + ' ' + moment_time_format, ignoreReadonly: true });
        var toggleScope = function () {
            var t = $m.find('#scope_type').val();
            $m.find('.scope-category').toggle(t === 'category');
            $m.find('.scope-brand').toggle(t === 'brand');
            $m.find('.scope-manual-help').toggle(t === 'manual');
        };
        $m.find('#scope_type').on('change', toggleScope);
        toggleScope();
    });
});
</script>
@endsection
