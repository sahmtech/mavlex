<p>
    @if ($limit > 0)
        <span class="label @if ($used >= $limit) label-danger @else label-info @endif">@lang('cashier_devices.used_of', ['used' => $used, 'limit' => $limit])</span>
    @else
        <span class="label label-info">@lang('cashier_devices.used_unlimited', ['used' => $used])</span>
    @endif
</p>
<div class="table-responsive">
    <table class="table table-bordered table-striped">
        <thead>
            <tr>
                <th>@lang('cashier_devices.name')</th>
                <th>@lang('cashier_devices.branch')</th>
                <th>@lang('cashier_devices.code')</th>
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
                    <td>{{ $device->name }}</td>
                    <td>{{ $device->location->name ?? '' }}</td>
                    <td>
                        @if ($device->pairing_code)
                            <strong dir="ltr" style="font-size: 16px; letter-spacing: 1px;">{{ implode(' ', str_split($device->pairing_code, 4)) }}</strong>
                        @else
                            <span class="text-muted">@lang('cashier_devices.code_used')</span>
                        @endif
                    </td>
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
                        @if (! $device->canWork() || ! $device->isLinked())
                            <span class="text-muted">-</span>
                        @elseif ($device->isOnline())
                            <span class="label label-success"><i class="fa fa-wifi"></i> @lang('cashier_devices.online')</span>
                        @else
                            <span class="label label-default">@lang('cashier_devices.offline')</span>
                            @if ($device->lastSeen())
                                <br><small class="text-muted">{{ $device->lastSeen()->locale(app()->getLocale())->diffForHumans() }}</small>
                            @endif
                        @endif
                    </td>
                    <td>
                        @if ($device->isLinked())
                            {{ $device->device_name }}<br>
                            <small class="text-muted" dir="ltr">{{ $device->platform }} {{ $device->os_version }}</small>
                        @endif
                    </td>
                    <td dir="ltr">{{ $device->app_version }}</td>
                    <td>
                        @if ($device->source == 'auto' && $device->isLinked())
                            <small class="text-muted">@lang('cashier_devices.auto')</small><br>
                        @endif
                        @if ($device->installed_at)
                            {{ @format_datetime($device->installed_at) }}
                            @if ($device->linkedBy)
                                <br><small class="text-muted">@lang('cashier_devices.linked_by'): {{ $device->linkedBy->user_full_name }}</small>
                            @endif
                        @endif
                    </td>
                    <td>@if ($device->last_seen_at) {{ @format_datetime($device->last_seen_at) }} @endif</td>
                    <td style="white-space: nowrap;">
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary cashier-device-edit"
                            data-url="{{ route('cashier-devices.update', [$device->id]) }}" data-name="{{ $device->name }}" data-location="{{ $device->location_id }}">
                            <i class="glyphicon glyphicon-edit"></i> @lang('messages.edit')</button>
                        @if ($device->is_active)
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error cashier-device-action"
                                data-url="{{ route('cashier-devices.toggle', [$device->id]) }}" data-text="@lang('cashier_devices.confirm_stop')">
                                <i class="fa fa-power-off"></i> @lang('cashier_devices.stop')</button>
                        @else
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-accent cashier-device-action"
                                data-url="{{ route('cashier-devices.toggle', [$device->id]) }}">
                                <i class="fa fa-power-off"></i> @lang('cashier_devices.activate')</button>
                        @endif
                        @if ($device->isLinked())
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-warning cashier-device-action"
                                data-url="{{ route('cashier-devices.unlink', [$device->id]) }}" data-text="@lang('cashier_devices.confirm_unlink')">
                                <i class="fa fa-unlink"></i> @lang('cashier_devices.unlink')</button>
                        @elseif (! $device->is_blocked)
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error cashier-device-action"
                                data-url="{{ route('cashier-devices.destroy', [$device->id]) }}" data-method="DELETE" data-text="@lang('cashier_devices.confirm_archive')">
                                <i class="glyphicon glyphicon-trash"></i> @lang('cashier_devices.archive')</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted">@lang('cashier_devices.empty')</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<p class="help-block">@lang('cashier_devices.connection_help')</p>
