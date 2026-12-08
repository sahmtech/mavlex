@extends('layouts.app')
@section('title', __('accounting::lang.fa_add'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.fa_add')</h1>
    </section>

    <section class="content">
        {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'store']), 'method' => 'post']) !!}
        @component('components.widget', ['class' => 'box-primary'])
            <div class="row">
                <div class="col-sm-6 form-group">
                    {!! Form::label('name', __('user.name') . ':*') !!}
                    {!! Form::text('name', null, ['class' => 'form-control', 'required']) !!}
                </div>
                <div class="col-sm-6 form-group">
                    {!! Form::label('acquisition_date', __('accounting::lang.acquisition_date') . ':*') !!}
                    {!! Form::date('acquisition_date', old('acquisition_date', date('Y-m-d')), ['class' => 'form-control', 'required']) !!}
                </div>
                <div class="col-sm-4 form-group">
                    {!! Form::label('cost', __('accounting::lang.cost') . ':*') !!}
                    {!! Form::text('cost', null, ['class' => 'form-control input_number', 'required']) !!}
                </div>
                <div class="col-sm-4 form-group">
                    {!! Form::label('salvage_value', __('accounting::lang.salvage_value') . ':') !!}
                    {!! Form::text('salvage_value', 0, ['class' => 'form-control input_number']) !!}
                </div>
                <div class="col-sm-4 form-group">
                    {!! Form::label('useful_life_months', __('accounting::lang.useful_life_months') . ':*') !!}
                    {!! Form::number('useful_life_months', null, ['class' => 'form-control', 'required', 'min' => 1, 'max' => 1200]) !!}
                </div>
                <div class="col-sm-4 form-group">
                    {!! Form::label('asset_account_id', __('accounting::lang.asset_account') . ':*') !!}
                    {!! Form::select('asset_account_id', $asset_accounts, null, ['class' => 'form-control select2', 'required', 'style' => 'width:100%;', 'placeholder' => __('messages.please_select')]) !!}
                </div>
                <div class="col-sm-4 form-group">
                    {!! Form::label('accumulated_depreciation_account_id', __('accounting::lang.accumulated_depreciation_account') . ':*') !!}
                    {!! Form::select('accumulated_depreciation_account_id', $asset_accounts, null, ['class' => 'form-control select2', 'required', 'style' => 'width:100%;', 'placeholder' => __('messages.please_select')]) !!}
                </div>
                <div class="col-sm-4 form-group">
                    {!! Form::label('depreciation_expense_account_id', __('accounting::lang.depreciation_expense_account') . ':*') !!}
                    {!! Form::select('depreciation_expense_account_id', $expense_accounts, null, ['class' => 'form-control select2', 'required', 'style' => 'width:100%;', 'placeholder' => __('messages.please_select')]) !!}
                </div>
                <div class="col-sm-12 form-group">
                    <div class="checkbox">
                        <label>{!! Form::checkbox('post_acquisition', 1, false, ['id' => 'post_acquisition']) !!} @lang('accounting::lang.fa_post_acquisition')</label>
                    </div>
                    <p class="help-block">@lang('accounting::lang.fa_post_acquisition_help')</p>
                </div>
                <div class="col-sm-6 form-group" id="credit_account_box" style="display:none">
                    {!! Form::label('credit_account_id', __('accounting::lang.fa_credit_account') . ':*') !!}
                    {!! Form::select('credit_account_id', $credit_accounts, null, ['class' => 'form-control select2', 'style' => 'width:100%;', 'placeholder' => __('messages.please_select')]) !!}
                </div>
                <div class="col-sm-12 form-group">
                    {!! Form::label('notes', __('accounting::lang.additional_notes') . ':') !!}
                    {!! Form::textarea('notes', null, ['class' => 'form-control', 'rows' => 2]) !!}
                </div>
            </div>
            <button type="submit" class="btn btn-primary">@lang('messages.save')</button>
            <a href="{{ action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'index']) }}" class="btn btn-default">@lang('messages.cancel')</a>
        @endcomponent
        {!! Form::close() !!}
    </section>
@endsection

@section('javascript')
    <script type="text/javascript">
        $('#post_acquisition').on('change', function() {
            $('#credit_account_box').toggle(this.checked);
        });
    </script>
@endsection
