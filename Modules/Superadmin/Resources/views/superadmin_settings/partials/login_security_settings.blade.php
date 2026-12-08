<div class="pos-tab-content">
    <div class="row">
        <div class="col-xs-12">
            <h4>@lang('login_security.title')</h4>
            <p class="help-block">@lang('login_security.help')</p>
            <a href="{{ route('superadmin.locked-users') }}" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-sm">@lang('login_security.view_locked_users')</a>
        </div>
    </div>

    @php
        $attemptValue = $settings->get('maximum_login_attempts', 4) ?: 4;
        $lockDurationValue = $settings->get('lock_duration', 20) ?: 20;
        $lockUnitValue = $settings->get('lock_duration_unit', 'minutes') ?: 'minutes';
    @endphp

    <div class="row" style="margin-top: 15px;">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('enable_user_lock', 1, (int) $settings->get('enable_user_lock', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('login_security.enable_user_lock')
                </label>
                <p class="help-block">@lang('login_security.enable_user_lock_help')</p>
            </div>
            <div class="form-group">
                {!! Form::label('maximum_login_attempts', __('login_security.maximum_login_attempts') . ':') !!}
                {!! Form::number('maximum_login_attempts', $attemptValue, ['class' => 'form-control', 'min' => 1, 'max' => 20, 'required']) !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('force_email_verification', 1, (int) $settings->get('force_email_verification', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('login_security.force_email_verification')
                </label>
                <p class="help-block">@lang('login_security.force_email_verification_help')</p>
            </div>
            <div class="form-group">
                {!! Form::label('lock_duration', __('login_security.lock_duration') . ':') !!}
                {!! Form::number('lock_duration', $lockDurationValue, ['class' => 'form-control', 'min' => 1, 'required']) !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('prevent_disposable_emails', 1, (int) $settings->get('prevent_disposable_emails', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('login_security.prevent_disposable')
                </label>
                <p class="help-block">@lang('login_security.prevent_disposable_help')</p>
            </div>
            <div class="form-group">
                {!! Form::label('lock_duration_unit', __('login_security.lock_duration_unit') . ':') !!}
                {!! Form::select('lock_duration_unit', [
                    'minutes' => __('login_security.minutes'),
                    'hours' => __('login_security.hours'),
                    'days' => __('login_security.days'),
                ], $lockUnitValue, ['class' => 'form-control']) !!}
            </div>
            <button type="button" class="btn btn-default" id="sync_disposable_emails" data-href="{{ route('superadmin.login-security.sync') }}">
                @lang('login_security.sync_list')
            </button>
        </div>
    </div>
</div>
