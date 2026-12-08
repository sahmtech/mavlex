@extends('layouts.app')
@section('title', __('accounting::lang.fixed_assets_module'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.fixed_assets_module')</h1>
    </section>

    <section class="content">
        @component('components.widget', ['class' => 'box-primary'])
            <div class="row">
                <div class="col-sm-4">
                    <a class="btn btn-primary" href="{{ action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'create']) }}">
                        <i class="fas fa-plus"></i> @lang('accounting::lang.fa_add')
                    </a>
                </div>
                <div class="col-sm-8">
                    {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'depreciateAll']), 'method' => 'post', 'class' => 'form-inline pull-right', 'id' => 'run_form']) !!}
                    {!! Form::label('period_year', __('accounting::lang.fa_run_up_to') . ':') !!}
                    {!! Form::number('period_year', date('Y'), ['class' => 'form-control', 'min' => 2000, 'max' => 2100, 'style' => 'width:90px']) !!}
                    {!! Form::number('period_month', date('n'), ['class' => 'form-control', 'min' => 1, 'max' => 12, 'style' => 'width:70px']) !!}
                    <button type="submit" class="btn btn-warning"><i class="fas fa-calculator"></i> @lang('accounting::lang.fa_run_depreciation')</button>
                    {!! Form::close() !!}
                </div>
            </div>
            <p class="help-block"><i class="fas fa-info-circle"></i> @lang('accounting::lang.fa_help')</p>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid'])
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>@lang('user.name')</th>
                            <th>@lang('accounting::lang.asset_account')</th>
                            <th>@lang('accounting::lang.acquisition_date')</th>
                            <th>@lang('accounting::lang.cost')</th>
                            <th>@lang('accounting::lang.fa_monthly')</th>
                            <th>@lang('accounting::lang.fa_accumulated')</th>
                            <th>@lang('accounting::lang.fa_book_value')</th>
                            <th>@lang('accounting::lang.fa_last_period')</th>
                            <th>@lang('sale.status')</th>
                            <th>@lang('messages.action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($assets as $asset)
                            <tr>
                                <td>{{ $asset->name }}</td>
                                <td>{{ optional($asset->assetAccount)->gl_code }} - {{ optional($asset->assetAccount)->name }}</td>
                                <td>{{ $asset->acquisition_date->format('Y-m-d') }}</td>
                                <td class="text-right">@format_currency($asset->cost)</td>
                                <td class="text-right">@format_currency($asset->monthly)</td>
                                <td class="text-right">@format_currency($asset->accumulated)</td>
                                <td class="text-right">@format_currency($asset->book_value)</td>
                                <td>{{ $asset->last_period ?: '-' }}</td>
                                <td>
                                    @if ($asset->status == 'active')
                                        <span class="label label-success">@lang('accounting::lang.fa_status_active')</span>
                                    @else
                                        <span class="label label-default">@lang('accounting::lang.fa_status_disposed')</span>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'show'], $asset->id) }}" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> @lang('messages.view')</a>
                                    @if ($asset->status == 'active' && $asset->next_period)
                                        @php [$ny, $nm] = explode('-', $asset->next_period); @endphp
                                        {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'depreciate'], $asset->id), 'method' => 'post', 'style' => 'display:inline']) !!}
                                        {!! Form::hidden('period_year', (int) $ny) !!}
                                        {!! Form::hidden('period_month', (int) $nm) !!}
                                        <button type="submit" class="btn btn-xs btn-primary"><i class="fas fa-calculator"></i> @lang('accounting::lang.post_depreciation') {{ $asset->next_period }}</button>
                                        {!! Form::close() !!}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center">@lang('accounting::lang.no_fixed_assets')</td></tr>
                        @endforelse
                    </tbody>
                    @if ($assets->count())
                        <tfoot>
                            <tr class="bg-gray font-17">
                                <th colspan="3">@lang('sale.total')</th>
                                <th class="text-right">@format_currency($totals['cost'])</th>
                                <th></th>
                                <th class="text-right">@format_currency($totals['accumulated'])</th>
                                <th class="text-right">@format_currency($totals['book_value'])</th>
                                <th colspan="3"></th>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endcomponent
    </section>
@endsection
