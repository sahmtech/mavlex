<div class="pos-tab-content">
    <div class="row">
        <div class="col-xs-12">
            <h4>@lang('two_factor.title')</h4>
            <p class="help-block">@lang('two_factor.settings_help')</p>
        </div>
    </div>

    @php
        $forceDate = $settings->get('force_2fa_after_date');
        $forceDateValue = '';
        if (!empty($forceDate)) {
            try {
                $forceDateValue = \Carbon\Carbon::parse($forceDate)->format('Y-m-d\TH:i');
            } catch (\Exception $e) {
                $forceDateValue = '';
            }
        }
        $durationValue = $settings->get('disable_2fa_duration', 30) ?: 30;
        $unitValue = $settings->get('disable_2fa_unit', 'minutes') ?: 'minutes';
    @endphp

    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('enable_2fa', 1, (int) $settings->get('enable_2fa', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('two_factor.enable')
                </label>
                <p class="help-block">@lang('two_factor.enable_help')</p>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('force_2fa', 1, (int) $settings->get('force_2fa', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('two_factor.force')
                </label>
                <p class="help-block">@lang('two_factor.force_help')</p>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('recommend_2fa', 1, (int) $settings->get('recommend_2fa', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('two_factor.recommend')
                </label>
                <p class="help-block">@lang('two_factor.recommend_help')</p>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('force_otp_after_social_login', 1, (int) $settings->get('force_otp_after_social_login', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('two_factor.force_social')
                </label>
                <p class="help-block">@lang('two_factor.force_social_help')</p>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('allow_disable_2fa', 1, (int) $settings->get('allow_disable_2fa', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('two_factor.allow_disable')
                </label>
                <p class="help-block">@lang('two_factor.allow_disable_help')</p>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('disable_2fa_duration', __('two_factor.disable_duration') . ':') !!}
                {!! Form::number('disable_2fa_duration', $durationValue, ['class' => 'form-control', 'min' => 1, 'required']) !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('disable_2fa_unit', __('two_factor.disable_unit') . ':') !!}
                {!! Form::select('disable_2fa_unit', [
                    'minutes' => __('two_factor.minutes'),
                    'hours' => __('two_factor.hours'),
                    'days' => __('two_factor.days'),
                ], $unitValue, ['class' => 'form-control']) !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('force_2fa_after_date', __('two_factor.force_after') . ':') !!}
                <input type="datetime-local" name="force_2fa_after_date" id="force_2fa_after_date" class="form-control" value="{{ $forceDateValue }}">
                <p class="help-block">@lang('two_factor.force_after_help')</p>
            </div>
        </div>
    </div>
</div>
