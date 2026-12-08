@extends('layouts.app')
@section('title', __('accounting::lang.br_new'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.br_new')</h1>
    </section>

    <section class="content">
        @component('components.widget', ['class' => 'box-primary'])
            {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'store']), 'method' => 'post']) !!}
            <div class="row">
                <div class="col-sm-6 form-group">
                    {!! Form::label('accounting_account_id', __('accounting::lang.bank_gl_account') . ':*') !!}
                    {!! Form::select('accounting_account_id', $accounts, null, ['class' => 'form-control select2', 'required', 'style' => 'width:100%;', 'placeholder' => __('messages.please_select')]) !!}
                </div>
                <div class="col-sm-3 form-group">
                    {!! Form::label('statement_date', __('accounting::lang.statement_date') . ':*') !!}
                    {!! Form::date('statement_date', old('statement_date', date('Y-m-d')), ['class' => 'form-control', 'required']) !!}
                </div>
                <div class="col-sm-3 form-group">
                    {!! Form::label('statement_balance', __('accounting::lang.statement_balance') . ':*') !!}
                    {!! Form::text('statement_balance', null, ['class' => 'form-control input_number', 'required']) !!}
                    <p class="help-block">@lang('accounting::lang.statement_balance_help')</p>
                </div>
                <div class="col-sm-12 form-group">
                    {!! Form::label('notes', __('accounting::lang.additional_notes') . ':') !!}
                    {!! Form::textarea('notes', null, ['class' => 'form-control', 'rows' => 2]) !!}
                </div>
            </div>
            <button type="submit" class="btn btn-primary">@lang('accounting::lang.br_start')</button>
            <a href="{{ action([\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'index']) }}" class="btn btn-default">@lang('messages.cancel')</a>
            {!! Form::close() !!}
        @endcomponent
    </section>
@endsection
