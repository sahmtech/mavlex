@extends('layouts.app')
@section('title', __('cashier_errors.title'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">
            @lang('cashier_errors.title')
            <small>@lang('cashier_errors.open_count', ['count' => $open_count])</small>
        </h1>
    </section>

    <section class="content">
        @component('components.widget')
            <form method="get" action="{{ route('superadmin.cashier-errors') }}" class="row">
                <div class="col-md-3">
                    <label for="business_id">@lang('cashier_errors.client'):</label>
                    {!! Form::select('business_id', $businesses, $filters['business_id'] ?: null, ['class' => 'form-control select2', 'style' => 'width:100%', 'id' => 'business_id', 'placeholder' => __('cashier_errors.all')]) !!}
                </div>
                <div class="col-md-2">
                    <label for="type">@lang('cashier_errors.type'):</label>
                    {!! Form::select('type', ['crash' => __('cashier_errors.type_crash'), 'upload' => __('cashier_errors.type_upload'), 'print' => __('cashier_errors.type_print'), 'backup' => __('cashier_errors.type_backup')], $filters['type'], ['class' => 'form-control', 'id' => 'type', 'placeholder' => __('cashier_errors.all')]) !!}
                </div>
                <div class="col-md-2">
                    <label for="platform">@lang('cashier_errors.platform'):</label>
                    {!! Form::select('platform', ['windows' => __('cashier_errors.windows'), 'android' => __('cashier_errors.android')], $filters['platform'], ['class' => 'form-control', 'id' => 'platform', 'placeholder' => __('cashier_errors.all')]) !!}
                </div>
                <div class="col-md-2">
                    <label for="days">@lang('cashier_errors.period'):</label>
                    {!! Form::select('days', [1 => __('cashier_errors.last_day'), 7 => __('cashier_errors.last_week'), 30 => __('cashier_errors.last_month')], $filters['days'] ?: null, ['class' => 'form-control', 'id' => 'days', 'placeholder' => __('cashier_errors.all')]) !!}
                </div>
                <div class="col-md-2">
                    <label for="state">@lang('cashier_errors.state'):</label>
                    {!! Form::select('state', ['open' => __('cashier_errors.open'), 'resolved' => __('cashier_errors.resolved'), 'all' => __('cashier_errors.all')], $filters['state'], ['class' => 'form-control', 'id' => 'state']) !!}
                </div>
                <div class="clearfix"></div>
                <div class="col-md-5" style="margin-top: 10px;">
                    <input type="text" name="search" class="form-control" value="{{ $filters['search'] }}" placeholder="@lang('cashier_errors.search')" aria-label="@lang('cashier_errors.search')">
                </div>
                <div class="col-md-2" style="margin-top: 10px;">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white tw-dw-btn-sm">@lang('cashier_errors.show')</button>
                </div>
            </form>
        @endcomponent

        @component('components.widget')
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>@lang('cashier_errors.client')</th>
                            <th>@lang('cashier_errors.device')</th>
                            <th>@lang('cashier_errors.type')</th>
                            <th style="min-width: 320px;">@lang('cashier_errors.error')</th>
                            <th>@lang('cashier_errors.occurrences')</th>
                            <th>@lang('cashier_errors.last_at')</th>
                            <th>@lang('messages.action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($reports as $report)
                            <tr>
                                <td>{{ $report->business->name ?? '' }}<br><small class="text-muted">{{ $report->location->name ?? '' }}</small></td>
                                <td>
                                    {{ $report->device->name ?? $report->device_name }}
                                    <br><small class="text-muted" dir="ltr">{{ $report->platform }} - {{ $report->app_version }}</small>
                                </td>
                                <td>
                                    <span class="label {{ ['crash' => 'label-danger', 'upload' => 'label-warning', 'print' => 'label-info', 'backup' => 'label-primary'][$report->type] ?? 'label-default' }}">@lang('cashier_errors.type_'.$report->type)</span>
                                </td>
                                <td>
                                    <div dir="auto" style="white-space: pre-wrap; word-break: break-word; max-height: 120px; overflow: auto;">{{ $report->message }}</div>
                                    @if ($report->stack)
                                        <details>
                                            <summary class="text-muted" style="cursor: pointer;">@lang('cashier_errors.details')</summary>
                                            <small class="text-muted" dir="ltr">{{ $report->os_version }}</small>
                                            <pre dir="ltr" style="text-align: left; max-height: 300px; font-size: 11px;">{{ $report->stack }}</pre>
                                        </details>
                                    @endif
                                </td>
                                <td>{{ $report->occurrences }}</td>
                                <td>
                                    <span dir="ltr">{{ $report->local('last_at')->format('Y-m-d H:i') }}</span>
                                    @if ($report->occurrences > 1)
                                        <br><small class="text-muted">@lang('cashier_errors.first_at') <span dir="ltr">{{ $report->local('first_at')->format('Y-m-d H:i') }}</span></small>
                                    @endif
                                </td>
                                <td>
                                    <form method="post" action="{{ route('superadmin.cashier-errors.toggle', [$report->id]) }}">
                                        @csrf
                                        @if ($report->resolved_at)
                                            <span class="label label-success">@lang('cashier_errors.resolved')</span>
                                            <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline">@lang('cashier_errors.reopen')</button>
                                        @else
                                            <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-accent">@lang('cashier_errors.mark_resolved')</button>
                                        @endif
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">@lang('cashier_errors.empty')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="help-block">@lang('cashier_errors.help')</p>
            {{ $reports->links() }}
        @endcomponent
    </section>
@endsection
