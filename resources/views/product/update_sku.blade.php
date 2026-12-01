@extends('layouts.app')
@section('title', __('lang_v1.update_product_sku'))

@section('content')

<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.update_product_sku')</h1>
</section>

<section class="content">
    @if (session('notification') || !empty($notification))
        <div class="row">
            <div class="col-sm-12">
                <div class="alert alert-danger alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                    @if(!empty($notification['msg']))
                        {{$notification['msg']}}
                    @elseif(session('notification.msg'))
                        {{ session('notification.msg') }}
                    @endif
                </div>
            </div>
        </div>
    @endif

    @component('components.widget', ['class' => 'box-primary', 'title' => __('lang_v1.update_product_sku')])
        <div class="row">
            <div class="col-sm-6">
                {!! Form::open(['url' => action([\App\Http\Controllers\UpdateProductSkuController::class, 'export']), 'method' => 'get']) !!}
                <div class="form-group">
                    {!! Form::label('export_location_id', __('business.business_location') . ':') !!}
                    {!! Form::select('location_id', $locations, null, [
                        'class' => 'form-control select2',
                        'id' => 'export_location_id',
                        'required' => 'required',
                        'placeholder' => __('messages.please_select'),
                        'style' => 'width:100%',
                    ]) !!}
                </div>
                <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('lang_v1.export_product_skus')</button>
                {!! Form::close() !!}
            </div>
            <div class="col-sm-6">
                {!! Form::open(['url' => action([\App\Http\Controllers\UpdateProductSkuController::class, 'import']), 'method' => 'post', 'enctype' => 'multipart/form-data']) !!}
                <div class="form-group">
                    {!! Form::label('import_location_id', __('business.business_location') . ':') !!}
                    {!! Form::select('location_id', $locations, null, [
                        'class' => 'form-control select2',
                        'id' => 'import_location_id',
                        'required' => 'required',
                        'placeholder' => __('messages.please_select'),
                        'style' => 'width:100%',
                    ]) !!}
                </div>
                <div class="form-group">
                    {!! Form::label('product_skus', __('product.file_to_import') . ':') !!}
                    {!! Form::file('product_skus', ['required' => 'required', 'accept' => '.xlsx,.xls,.csv']) !!}
                </div>
                <div class="form-group">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('lang_v1.import_product_skus')</button>
                </div>
                {!! Form::close() !!}

                <h4>@lang('lang_v1.sku_import_instructions'):</h4>
                <ol>
                    <li>@lang('lang_v1.sku_import_instruction_1')</li>
                    <li>@lang('lang_v1.sku_import_instruction_2')</li>
                    <li>@lang('lang_v1.sku_import_instruction_3')</li>
                    <li>@lang('lang_v1.sku_import_instruction_4')</li>
                    <li>@lang('lang_v1.sku_import_instruction_5')</li>
                    <li>@lang('lang_v1.sku_import_instruction_6')</li>
                </ol>
            </div>
        </div>
    @endcomponent
</section>
@endsection
