<div class="pos-tab-content">
    <div class="row">
        <div class="col-xs-12">
            <h4>@lang('maintenance.tab')</h4>
            <p class="help-block">@lang('maintenance.help')</p>
        </div>
    </div>

    @php
        $durationValue = $settings->get('maintenance_duration', 60) ?: 60;
        $unitValue = $settings->get('maintenance_duration_unit', 'minutes') ?: 'minutes';
    @endphp

    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('maintenance_mode', 1, (int) $settings->get('maintenance_mode', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('maintenance.enable')
                </label>
                <p class="help-block">@lang('maintenance.enable_help')</p>
            </div>
            <div class="form-group">
                <label>
                    {!! Form::checkbox('enable_maintenance_countdown', 1, (int) $settings->get('enable_maintenance_countdown', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('maintenance.countdown')
                </label>
                <p class="help-block">@lang('maintenance.countdown_help')</p>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('maintenance_duration', __('maintenance.duration') . ':') !!}
                {!! Form::number('maintenance_duration', $durationValue, ['class' => 'form-control', 'min' => 1, 'required']) !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('maintenance_duration_unit', __('maintenance.duration_unit') . ':') !!}
                {!! Form::select('maintenance_duration_unit', [
                    'minutes' => __('maintenance.minutes'),
                    'hours' => __('maintenance.hours'),
                    'days' => __('maintenance.days'),
                ], $unitValue, ['class' => 'form-control']) !!}
            </div>
        </div>
    </div>
</div>
