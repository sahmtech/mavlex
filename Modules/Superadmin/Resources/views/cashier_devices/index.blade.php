@extends('layouts.app')
@section('title', __('cashier_devices.title'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('cashier_devices.title')</h1>
    </section>

    <section class="content">
        @component('components.widget')
            <form method="get" action="{{ route('superadmin.cashier-devices') }}" class="row">
                <div class="col-md-4">
                    <label for="business_id">@lang('cashier_devices.client'):</label>
                    {!! Form::select('business_id', $businesses, $client->id ?? null, ['class' => 'form-control select2', 'style' => 'width:100%', 'id' => 'business_id', 'placeholder' => __('cashier_devices.all_clients'), 'onchange' => 'this.form.submit()']) !!}
                </div>
            </form>

            @if ($client)
                <hr>
                <form method="post" action="{{ route('superadmin.cashier-devices.limit', [$client->id]) }}" class="form-inline">
                    @csrf
                    <label for="cashier_device_limit">@lang('cashier_devices.client_limit'):</label>
                    <input type="number" min="0" name="cashier_device_limit" id="cashier_device_limit" class="form-control" style="width: 110px;" value="{{ $client->cashier_device_limit }}">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white tw-dw-btn-sm">@lang('cashier_devices.save')</button>
                    <span class="help-block">@lang('cashier_devices.client_limit_help')</span>
                </form>
                <p>
                    @if ($limit > 0)
                        <span class="label label-info">@lang('cashier_devices.used_of', ['used' => $used, 'limit' => $limit])</span>
                        @if ($used > $limit) <span class="label label-danger">@lang('cashier_devices.over_limit')</span> @endif
                    @else
                        <span class="label label-info">@lang('cashier_devices.used_unlimited', ['used' => $used])</span>
                    @endif
                    <span class="label label-default">@lang('cashier_devices.unlinks_30_days', ['count' => $unlinks])</span>
                </p>
            @endif
        @endcomponent

        @component('components.widget')
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>@lang('cashier_devices.client')</th>
                            <th>@lang('cashier_devices.branch')</th>
                            <th>@lang('cashier_devices.name')</th>
                            <th>@lang('cashier_devices.status')</th>
                            <th>@lang('cashier_devices.connection')</th>
                            <th>@lang('cashier_devices.installation')</th>
                            <th>@lang('cashier_devices.version')</th>
                            <th>@lang('cashier_devices.installed_at')</th>
                            <th>@lang('cashier_devices.last_seen')</th>
                            <th>@lang('messages.action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($devices as $device)
                            <tr>
                                <td>{{ $device->business->name ?? '' }}</td>
                                <td>{{ $device->location->name ?? '' }}</td>
                                <td>{{ $device->name }}</td>
                                <td>
                                    @if ($device->is_blocked)
                                        <span class="label label-danger">@lang('cashier_devices.state_blocked')</span>
                                    @elseif (! $device->is_active)
                                        <span class="label label-warning">@lang('cashier_devices.state_stopped')</span>
                                    @elseif ($device->isLinked())
                                        <span class="label label-success">@lang('cashier_devices.state_working')</span>
                                    @else
                                        <span class="label label-default">@lang('cashier_devices.state_waiting')</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($device->isOnline())
                                        <span class="label label-success"><i class="fa fa-wifi"></i> @lang('cashier_devices.online')</span>
                                    @elseif ($device->isLinked())
                                        <span class="label label-default">@lang('cashier_devices.offline')</span>
                                        @if ($device->lastSeen())
                                            <br><small class="text-muted">{{ $device->lastSeen()->locale(app()->getLocale())->diffForHumans() }}</small>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>{{ $device->device_name }}<br><small class="text-muted" dir="ltr">{{ $device->platform }} {{ $device->os_version }}</small></td>
                                <td dir="ltr">{{ $device->app_version }}</td>
                                <td dir="ltr">{{ optional($device->installed_at)->format('Y-m-d H:i') }}</td>
                                <td dir="ltr">{{ optional($device->last_seen_at)->format('Y-m-d H:i') }}</td>
                                <td>
                                    <form method="post" action="{{ route('superadmin.cashier-devices.block', [$device->id]) }}">
                                        @csrf
                                        <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline @if ($device->is_blocked) tw-dw-btn-accent @else tw-dw-btn-error @endif">
                                            @if ($device->is_blocked) @lang('cashier_devices.unblock') @else @lang('cashier_devices.block') @endif
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted">@lang('cashier_devices.empty')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="help-block">@lang('cashier_devices.connection_help')</p>
            {{ $devices->links() }}
        @endcomponent
    </section>
@endsection
