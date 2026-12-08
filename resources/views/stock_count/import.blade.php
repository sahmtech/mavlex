@extends('layouts.app')
@section('title', __('stock_count.import_page'))

@section('content')
@php $C = \App\Http\Controllers\StockCountController::class; @endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('stock_count.import_page')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('stock_count.import_subtitle')</small>
    </h1>
</section>

<section class="content">
    @if(session('import_errors'))
        <div class="alert alert-danger">
            <b>@lang('stock_count.import_errors_title')</b>
            <ul style="margin:6px 0 0;">
                @foreach(session('import_errors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @component('components.widget', ['class' => 'box-primary'])
        {!! Form::open(['url' => action([$C, 'importStore']), 'method' => 'post', 'files' => true, 'id' => 'sc_import_form']) !!}
        <div class="row">
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('location_id', __('purchase.business_location') . ':*') !!}
                    {!! Form::select('location_id', $business_locations, old('location_id'), ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('messages.please_select'), 'required']) !!}
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('count_date', __('stock_count.count_date') . ':*') !!}
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fa fa-calendar"></i></span>
                        {!! Form::text('count_date', old('count_date', @format_datetime('now')), ['class' => 'form-control', 'id' => 'count_date', 'readonly', 'required']) !!}
                    </div>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('count_file', __('stock_count.import_file') . ':*') !!}
                    {!! Form::file('count_file', ['accept' => '.xlsx,.xls,.csv', 'required', 'class' => 'form-control']) !!}
                </div>
            </div>
            <div class="col-sm-8">
                <div class="form-group">
                    {!! Form::label('notes', __('stock_count.notes') . ':') !!}
                    {!! Form::text('notes', old('notes'), ['class' => 'form-control']) !!}
                </div>
            </div>
            @if($can_approve)
                <div class="col-sm-4">
                    <div class="checkbox" style="margin-top:28px;">
                        <label>{!! Form::checkbox('approve_now', 1, false) !!} @lang('stock_count.import_approve_now')</label>
                    </div>
                </div>
            @endif
        </div>
        <div class="row">
            <div class="col-sm-12">
                <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white"><i class="fa fa-upload"></i> @lang('stock_count.import')</button>
                <a href="{{ action([$C, 'importTemplate']) }}" class="tw-dw-btn tw-dw-btn-success tw-text-white"><i class="fa fa-download"></i> @lang('stock_count.download_template')</a>
                <a href="{{ action([$C, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('stock_count.back_to_list')</a>
            </div>
        </div>
        {!! Form::close() !!}
    @endcomponent

    @component('components.widget', ['class' => 'box-solid', 'title' => __('stock_count.import_steps_title')])
        <ol style="line-height:1.9;">
            <li>@lang('stock_count.import_step1')</li>
            <li>@lang('stock_count.import_step2')</li>
            <li>@lang('stock_count.import_step3')</li>
            <li>@lang('stock_count.import_step4')</li>
        </ol>
    @endcomponent

    @component('components.widget', ['class' => 'box-solid', 'title' => __('stock_count.import_columns_title')])
        <div class="table-responsive">
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th style="width:70px">@lang('stock_count.col_letter')</th>
                        <th style="width:170px">@lang('stock_count.col_title')</th>
                        <th style="width:110px">@lang('stock_count.col_required')</th>
                        <th>@lang('stock_count.col_desc')</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="text-center"><b>A</b></td>
                        <td>@lang('stock_count.col_sku')</td>
                        <td><span class="label bg-red">@lang('stock_count.required')</span></td>
                        <td>@lang('stock_count.col_sku_desc')</td>
                    </tr>
                    <tr>
                        <td class="text-center"><b>B</b></td>
                        <td>@lang('stock_count.col_name')</td>
                        <td><span class="label bg-gray">@lang('stock_count.info_only')</span></td>
                        <td>@lang('stock_count.col_name_desc')</td>
                    </tr>
                    <tr>
                        <td class="text-center"><b>C</b></td>
                        <td>@lang('stock_count.col_unit')</td>
                        <td><span class="label bg-gray">@lang('stock_count.info_only')</span></td>
                        <td>@lang('stock_count.col_unit_desc')</td>
                    </tr>
                    <tr>
                        <td class="text-center"><b>D</b></td>
                        <td>@lang('stock_count.col_counted')</td>
                        <td><span class="label bg-red">@lang('stock_count.required')</span></td>
                        <td>@lang('stock_count.col_counted_desc')</td>
                    </tr>
                    <tr>
                        <td class="text-center"><b>E</b></td>
                        <td>@lang('stock_count.col_reason')</td>
                        <td><span class="label bg-blue">@lang('stock_count.optional')</span></td>
                        <td>
                            @lang('stock_count.col_reason_desc')
                            <div style="margin-top:4px;">
                                @foreach($reasons as $code => $label)
                                    <span class="label label-default" style="display:inline-block;margin:2px;">{{ $label }}</span>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-center"><b>F</b></td>
                        <td>@lang('stock_count.col_note')</td>
                        <td><span class="label bg-blue">@lang('stock_count.optional')</span></td>
                        <td>@lang('stock_count.col_note_desc')</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h4 style="margin-top:18px;">@lang('stock_count.import_example_title')</h4>
        <div class="table-responsive">
            <table class="table table-bordered table-condensed" style="max-width:900px;">
                <thead>
                    <tr style="background:#DDEBF7;">
                        <th>A — @lang('stock_count.col_sku')</th>
                        <th>B — @lang('stock_count.col_name')</th>
                        <th>C — @lang('stock_count.col_unit')</th>
                        <th style="background:#FFF5CC;">D — @lang('stock_count.col_counted')</th>
                        <th>E — @lang('stock_count.col_reason')</th>
                        <th>F — @lang('stock_count.col_note')</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td dir="ltr">1001</td><td>@lang('stock_count.example_item1')</td><td>Pc(s)</td><td style="background:#FFF5CC;">48</td><td>{{ $reasons['damaged'] }}</td><td>@lang('stock_count.example_note1')</td></tr>
                    <tr><td dir="ltr">1002</td><td>@lang('stock_count.example_item2')</td><td>Pc(s)</td><td style="background:#FFF5CC;">120</td><td></td><td></td></tr>
                    <tr><td dir="ltr">1002</td><td>@lang('stock_count.example_item2')</td><td>Pc(s)</td><td style="background:#FFF5CC;">15</td><td></td><td>@lang('stock_count.example_note2')</td></tr>
                    <tr class="text-muted"><td dir="ltr">1003</td><td>@lang('stock_count.example_item3')</td><td>Pc(s)</td><td style="background:#FFF5CC;"></td><td></td><td></td></tr>
                </tbody>
            </table>
        </div>
        <p class="help-block"><i class="fa fa-info-circle"></i> @lang('stock_count.import_example_help')</p>
    @endcomponent
</section>
@stop

@section('javascript')
<script>
$(document).ready(function () {
    $('#count_date').datetimepicker({ format: moment_date_format + ' ' + moment_time_format, ignoreReadonly: true });
    $('#sc_import_form').on('submit', function () {
        $(this).find('button[type=submit]').prop('disabled', true);
    });
});
</script>
@endsection
