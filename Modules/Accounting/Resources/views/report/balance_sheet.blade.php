@extends('layouts.app')

@section('title', __('accounting::lang.balance_sheet'))

@section('css')
    <style>
        .bs-table td, .bs-table th { padding: 5px 8px !important; }
        .bs-section { background: #1e3a8a; color: #fff; font-size: 15px; }
        .bs-total { background: #eef2ff; font-weight: bold; }
        .bs-parent { font-weight: bold; }
        .bs-amount { text-align: left; white-space: nowrap; width: 170px; }
        .bs-grand { background: #1e3a8a; color: #fff; font-weight: bold; font-size: 15px; }
    </style>
@stop

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.balance_sheet')</h1>
    </section>

    <section class="content">
        @component('components.filters', ['title' => __('report.filters'), 'class' => 'box-solid'])
            <form method="GET" action="{{ route('accounting.balanceSheet') }}">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            {!! Form::label('end_date', __('accounting::lang.as_of_date') . ':') !!}
                            {!! Form::date('end_date', $as_of, ['class' => 'form-control', 'id' => 'end_date']) !!}
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            {!! Form::label('level', __('accounting::lang.account_level') . ':') !!}
                            {!! Form::select('level', $levels, $level, ['class' => 'form-control', 'id' => 'level']) !!}
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary" style="margin-top: 24px">
                            <i class="fa fa-filter"></i> @lang('accounting::lang.apply')
                        </button>
                    </div>
                </div>
            </form>
        @endcomponent

        <div class="box box-warning">
            <div class="box-header with-border text-center">
                <h2 class="box-title">@lang('accounting::lang.balance_sheet')</h2>
                <p class="text-muted" style="margin: 4px 0 0">@lang('accounting::lang.as_of_date') {{ @format_date($as_of) }}</p>
            </div>

            @if ($difference == 0)
                <div class="text-success text-center" style="margin-top: 8px">
                    <i class="fas fa-check-circle"></i> @lang('accounting::lang.balance_sheet_balanced')
                </div>
            @else
                <div class="alert alert-danger" style="margin: 10px 15px 0">
                    <i class="fas fa-exclamation-triangle"></i>
                    {{ __('accounting::lang.balance_sheet_unbalanced', ['difference' => number_format(abs($difference), 2)]) }}
                </div>
            @endif

            <div class="box-body">
                <div class="row">
                    @foreach ([['asset'], ['liability', 'equity']] as $column)
                        <div class="col-md-6">
                            <table class="table table-bordered bs-table">
                                @foreach ($column as $type)
                                    <tr class="bs-section">
                                        <th colspan="2">
                                            @if ($type == 'asset')
                                                @lang('accounting::lang.assets')
                                            @elseif ($type == 'liability')
                                                @lang('accounting::lang.liabilities')
                                            @else
                                                @lang('accounting::lang.equity')
                                            @endif
                                        </th>
                                    </tr>
                                    @forelse ($sections[$type] as $row)
                                        <tr class="{{ $row->is_leaf ? '' : 'bs-parent' }}">
                                            <td style="padding-right: {{ 8 + ($row->depth - 1) * 18 }}px !important">
                                                <span class="text-muted">{{ $row->gl_code }}</span> {{ $row->name }}
                                            </td>
                                            <td class="bs-amount">@format_currency($row->balance)</td>
                                        </tr>
                                    @empty
                                        @if ($type != 'equity')
                                            <tr><td colspan="2" class="text-muted">-</td></tr>
                                        @endif
                                    @endforelse

                                    @if ($type == 'equity')
                                        <tr class="bs-parent">
                                            <td style="padding-right: 8px !important">@lang('accounting::lang.previous_years_profit')</td>
                                            <td class="bs-amount">@format_currency($previous_profit)</td>
                                        </tr>
                                        <tr class="bs-parent">
                                            <td style="padding-right: 8px !important">
                                                @lang('accounting::lang.current_year_profit')
                                                <small class="text-muted">({{ @format_date($fy_start) }} ~ {{ @format_date($as_of) }})</small>
                                            </td>
                                            <td class="bs-amount">@format_currency($current_profit)</td>
                                        </tr>
                                    @endif

                                    <tr class="bs-total">
                                        <td>
                                            @if ($type == 'asset')
                                                @lang('accounting::lang.total_assets')
                                            @elseif ($type == 'liability')
                                                @lang('accounting::lang.total_liabilities')
                                            @else
                                                @lang('accounting::lang.total_equity')
                                            @endif
                                        </td>
                                        <td class="bs-amount">
                                            @if ($type == 'asset')
                                                @format_currency($total_assets)
                                            @elseif ($type == 'liability')
                                                @format_currency($total_liabilities)
                                            @else
                                                @format_currency($total_equity)
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                <tr class="bs-grand">
                                    @if ($column[0] == 'asset')
                                        <td>@lang('accounting::lang.total_assets')</td>
                                        <td class="bs-amount">@format_currency($total_assets)</td>
                                    @else
                                        <td>@lang('accounting::lang.total_liab_owners')</td>
                                        <td class="bs-amount">@format_currency($total_liabilities + $total_equity)</td>
                                    @endif
                                </tr>
                            </table>
                        </div>
                    @endforeach
                </div>
                <p class="text-muted" style="font-size: 12px">
                    <i class="fas fa-info-circle"></i> @lang('accounting::lang.balance_sheet_note')
                </p>
            </div>
        </div>
    </section>
@stop
