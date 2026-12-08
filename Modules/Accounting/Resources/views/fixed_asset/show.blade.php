@extends('layouts.app')
@section('title', $asset->name)

@section('content')
    <section class="content-header">
        <h1>{{ $asset->name }}
            @if ($asset->status == 'active')
                <span class="label label-success">@lang('accounting::lang.fa_status_active')</span>
            @else
                <span class="label label-default">@lang('accounting::lang.fa_status_disposed')</span>
            @endif
        </h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-md-6">
                @component('components.widget', ['class' => 'box-primary', 'title' => __('accounting::lang.fa_details')])
                    <table class="table table-condensed">
                        <tr><th>@lang('accounting::lang.acquisition_date')</th><td>{{ $asset->acquisition_date->format('Y-m-d') }}</td></tr>
                        <tr><th>@lang('accounting::lang.cost')</th><td>@format_currency($asset->cost)</td></tr>
                        <tr><th>@lang('accounting::lang.salvage_value')</th><td>@format_currency($asset->salvage_value)</td></tr>
                        <tr><th>@lang('accounting::lang.useful_life_months')</th><td>{{ $asset->useful_life_months }}</td></tr>
                        <tr><th>@lang('accounting::lang.fa_monthly')</th><td>@format_currency($monthly)</td></tr>
                        <tr><th>@lang('accounting::lang.fa_accumulated')</th><td>@format_currency($accumulated)</td></tr>
                        <tr><th>@lang('accounting::lang.fa_book_value')</th><td><strong>@format_currency((float) $asset->cost - $accumulated)</strong></td></tr>
                        <tr><th>@lang('accounting::lang.asset_account')</th><td>{{ optional($asset->assetAccount)->gl_code }} - {{ optional($asset->assetAccount)->name }}</td></tr>
                        <tr><th>@lang('accounting::lang.accumulated_depreciation_account')</th><td>{{ optional($asset->accumulatedAccount)->gl_code }} - {{ optional($asset->accumulatedAccount)->name }}</td></tr>
                        <tr><th>@lang('accounting::lang.depreciation_expense_account')</th><td>{{ optional($asset->expenseAccount)->gl_code }} - {{ optional($asset->expenseAccount)->name }}</td></tr>
                        <tr><th>@lang('accounting::lang.fa_acquisition_entry')</th><td>{{ $refs[$asset->acquisition_mapping_id] ?? __('accounting::lang.fa_not_posted') }}</td></tr>
                        @if ($asset->status != 'active')
                            <tr><th>@lang('accounting::lang.fa_disposal_date')</th><td>{{ $asset->disposal_date }}</td></tr>
                            <tr><th>@lang('accounting::lang.fa_proceeds')</th><td>@format_currency($asset->disposal_proceeds)</td></tr>
                            <tr><th>@lang('accounting::lang.fa_disposal_entry')</th><td>{{ $refs[$asset->disposal_mapping_id] ?? '-' }}</td></tr>
                        @endif
                        @if ($asset->notes)
                            <tr><th>@lang('accounting::lang.additional_notes')</th><td>{{ $asset->notes }}</td></tr>
                        @endif
                    </table>
                @endcomponent
            </div>
            @if ($asset->status == 'active')
                <div class="col-md-6">
                    @component('components.widget', ['class' => 'box-warning', 'title' => __('accounting::lang.fa_dispose')])
                        {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'dispose'], $asset->id), 'method' => 'post', 'id' => 'dispose_form']) !!}
                        <p class="help-block">@lang('accounting::lang.fa_dispose_help')</p>
                        <div class="form-group">
                            {!! Form::label('disposal_date', __('accounting::lang.fa_disposal_date') . ':*') !!}
                            {!! Form::date('disposal_date', date('Y-m-d'), ['class' => 'form-control', 'required']) !!}
                        </div>
                        <div class="form-group">
                            {!! Form::label('proceeds', __('accounting::lang.fa_proceeds') . ':') !!}
                            {!! Form::text('proceeds', 0, ['class' => 'form-control input_number']) !!}
                        </div>
                        <div class="form-group">
                            {!! Form::label('proceeds_account_id', __('accounting::lang.fa_proceeds_account') . ':') !!}
                            {!! Form::select('proceeds_account_id', $proceeds_accounts, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('messages.please_select')]) !!}
                        </div>
                        <div class="form-group">
                            {!! Form::label('gain_loss_account_id', __('accounting::lang.fa_gain_loss_account') . ':') !!}
                            {!! Form::select('gain_loss_account_id', $gain_loss_accounts, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('messages.please_select')]) !!}
                        </div>
                        <button type="submit" class="btn btn-warning">@lang('accounting::lang.fa_dispose')</button>
                        {!! Form::close() !!}
                    @endcomponent
                </div>
            @endif
        </div>

        @component('components.widget', ['class' => 'box-solid', 'title' => __('accounting::lang.fa_schedule')])
            @if ($asset->status == 'active')
                {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'reverseLast'], $asset->id), 'method' => 'post', 'style' => 'margin-bottom:10px', 'id' => 'reverse_last_form']) !!}
                <button type="submit" class="btn btn-xs btn-default"><i class="fas fa-undo"></i> @lang('accounting::lang.fa_reverse_last')</button>
                {!! Form::close() !!}
            @endif
            <div class="table-responsive" style="max-height:500px;overflow:auto">
                <table class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th>@lang('accounting::lang.month')</th>
                            <th>@lang('accounting::lang.fa_amount')</th>
                            <th>@lang('accounting::lang.fa_accumulated')</th>
                            <th>@lang('accounting::lang.fa_book_value')</th>
                            <th>@lang('accounting::lang.fa_entry')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $next_marked = false; @endphp
                        @foreach ($schedule as $row)
                            <tr class="{{ $row['posted'] ? 'success' : '' }}">
                                <td>{{ sprintf('%04d-%02d', $row['year'], $row['month']) }}</td>
                                <td class="text-right">@format_currency($row['amount'])</td>
                                <td class="text-right">@format_currency($row['accumulated'])</td>
                                <td class="text-right">@format_currency((float) $asset->cost - $row['accumulated'])</td>
                                <td>
                                    @if ($row['posted'])
                                        <i class="fas fa-check text-success"></i> {{ $refs[$row['posted']->acc_trans_mapping_id] ?? '' }}
                                    @elseif ($asset->status == 'active' && ! $next_marked)
                                        @php $next_marked = true; @endphp
                                        {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'depreciate'], $asset->id), 'method' => 'post', 'style' => 'display:inline']) !!}
                                        {!! Form::hidden('period_year', $row['year']) !!}
                                        {!! Form::hidden('period_month', $row['month']) !!}
                                        <button type="submit" class="btn btn-xs btn-primary">@lang('accounting::lang.post_depreciation')</button>
                                        {!! Form::close() !!}
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endcomponent
        <a href="{{ action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'index']) }}" class="btn btn-default">@lang('messages.back')</a>
    </section>
@endsection

@section('javascript')
    <script type="text/javascript">
        $('#dispose_form, #reverse_last_form').on('submit', function(e) {
            if (!confirm(LANG.sure)) {
                e.preventDefault();
            }
        });
    </script>
@endsection
