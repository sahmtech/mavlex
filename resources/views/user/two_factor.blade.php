@extends('layouts.app')
@section('title', __('two_factor.title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('two_factor.title')</h1>
</section>

<section class="content">
    @if (!empty($recoveryCodes))
        <div class="box box-solid box-warning">
            <div class="box-header">
                <h3 class="box-title">@lang('two_factor.recovery_title')</h3>
            </div>
            <div class="box-body">
                <p>@lang('two_factor.recovery_help')</p>
                <div class="row">
                    @foreach ($recoveryCodes as $recoveryCode)
                        <div class="col-sm-3 col-xs-6">
                            <code>{{ $recoveryCode }}</code>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="box box-solid">
        <div class="box-header">
            <h3 class="box-title">@lang('two_factor.title')</h3>
        </div>
        <div class="box-body">
            @if (!$enabled)
                <p>{{ $confirmed ? __('two_factor.saved_but_off') : __('two_factor.feature_off') }}</p>
            @elseif ($confirmed)
                <p>@lang('two_factor.enabled_account')</p>
                @if ($paused)
                    <p>@lang('two_factor.paused_until', ['time' => \Carbon\Carbon::parse($user->two_factor_disabled_until)->format('Y-m-d H:i')])</p>
                @endif
            @else
                <p>@lang('two_factor.disabled')</p>
                <p>@lang('two_factor.setup_intro')</p>
            @endif

            @if ($enabled && !$confirmed && empty($qr))
                <form method="POST" action="{{ route('two-factor.prepare') }}">
                    @csrf
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('two_factor.start')</button>
                </form>
            @endif

            @if ($enabled && !$confirmed && !empty($qr))
                <div class="row">
                    <div class="col-md-4 text-center">
                        <img src="data:image/png;base64,{{ $qr }}" alt="QR" style="width: 220px; height: 220px;">
                        <p class="tw-mt-3"><strong>@lang('two_factor.manual_key')</strong><br><code>{{ $secret }}</code></p>
                        <form method="POST" action="{{ route('two-factor.prepare') }}">
                            @csrf
                            <button type="submit" class="btn btn-default">@lang('two_factor.new_qr')</button>
                        </form>
                    </div>
                    <div class="col-md-8">
                        <form method="POST" action="{{ route('two-factor.confirm') }}">
                            @csrf
                            <div class="form-group {{ $errors->has('code') ? 'has-error' : '' }}">
                                <label>@lang('two_factor.code')</label>
                                <input type="text" name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" required>
                                @if ($errors->has('code'))
                                    <span class="help-block">{{ $errors->first('code') }}</span>
                                @endif
                            </div>
                            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('two_factor.confirm')</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if ($confirmed)
        @if ($allowPause && $enabled)
            <div class="box box-solid">
                <div class="box-header">
                    <h3 class="box-title">@lang('two_factor.pause')</h3>
                </div>
                <div class="box-body">
                    <p>@lang('two_factor.pause_help', ['time' => $pausePreview->format('Y-m-d H:i')])</p>
                    <form method="POST" action="{{ route('two-factor.pause') }}" class="form-horizontal">
                        @csrf
                        <div class="form-group {{ $errors->has('current_password') ? 'has-error' : '' }}">
                            <label class="col-sm-3 control-label">@lang('two_factor.password')</label>
                            <div class="col-sm-6">
                                <input type="password" name="current_password" class="form-control" required>
                                @if ($errors->has('current_password'))
                                    <span class="help-block">{{ $errors->first('current_password') }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="form-group {{ $errors->has('code') ? 'has-error' : '' }}">
                            <label class="col-sm-3 control-label">@lang('two_factor.code')</label>
                            <div class="col-sm-6">
                                <input type="text" name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" required>
                                @if ($errors->has('code'))
                                    <span class="help-block">{{ $errors->first('code') }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="col-sm-offset-3 col-sm-6">
                                <button type="submit" class="tw-dw-btn tw-dw-btn-warning">@lang('two_factor.pause')</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="box box-solid">
            <div class="box-header">
                <h3 class="box-title">@lang('two_factor.recovery_title')</h3>
            </div>
            <div class="box-body">
                <form method="POST" action="{{ route('two-factor.recovery') }}" class="form-inline">
                    @csrf
                    <div class="form-group">
                        <input type="password" name="current_password" class="form-control" placeholder="@lang('two_factor.password')" required>
                    </div>
                    <button type="submit" class="btn btn-default">@lang('two_factor.regenerate')</button>
                </form>
            </div>
        </div>

        <div class="box box-solid">
            <div class="box-header">
                <h3 class="box-title">@lang('two_factor.turn_off')</h3>
            </div>
            <div class="box-body">
                <form method="POST" action="{{ route('two-factor.disable') }}" class="form-horizontal">
                    @csrf
                    <div class="form-group">
                        <label class="col-sm-3 control-label">@lang('two_factor.password')</label>
                        <div class="col-sm-6">
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">@lang('two_factor.code_or_recovery')</label>
                        <div class="col-sm-6">
                            <input type="text" name="code" class="form-control" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <div class="col-sm-offset-3 col-sm-6">
                            <button type="submit" class="tw-dw-btn tw-dw-btn-error tw-text-white">@lang('two_factor.turn_off')</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
</section>
@endsection
