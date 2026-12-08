@extends('layouts.auth2')
@section('title', __('lang_v1.reset_password'))
@section('body_class', 'login-screen')

@section('page_style')
@include('layouts.partials.auth_screen_style')
@endsection

@section('content')
@include('layouts.partials.auth_screen_open')
            <h1>@lang('lang_v1.reset_password')</h1>

            <form method="POST" action="{{ route('password.update') }}">
                {{ csrf_field() }}
                <input type="hidden" name="token" value="{{ $token }}">

                <div class="login-field {{ $errors->has('email') ? 'has-error' : '' }}">
                    <label for="email">@lang('business.email')</label>
                    <input id="email" type="email" class="form-control" name="email" value="{{ $email ?? old('email') }}" required autofocus autocomplete="email">
                    @if ($errors->has('email'))
                        <span class="login-error">{{ $errors->first('email') }}</span>
                    @endif
                </div>

                <div class="login-field {{ $errors->has('password') ? 'has-error' : '' }}">
                    <label for="password">@lang('lang_v1.password')</label>
                    <div class="login-password">
                        <input id="password" type="password" class="form-control" name="password" required autocomplete="new-password">
                        @include('layouts.partials.auth_password_toggle', ['target' => 'password'])
                    </div>
                    @if ($errors->has('password'))
                        <span class="login-error">{{ $errors->first('password') }}</span>
                    @endif
                </div>

                <div class="login-field {{ $errors->has('password_confirmation') ? 'has-error' : '' }}">
                    <label for="password-confirm">@lang('business.confirm_password')</label>
                    <div class="login-password">
                        <input id="password-confirm" type="password" class="form-control" name="password_confirmation" required autocomplete="new-password">
                        @include('layouts.partials.auth_password_toggle', ['target' => 'password-confirm'])
                    </div>
                    @if ($errors->has('password_confirmation'))
                        <span class="login-error">{{ $errors->first('password_confirmation') }}</span>
                    @endif
                </div>

                <button type="submit" class="login-submit">@lang('lang_v1.reset_password')</button>
            </form>

            <div class="login-back-wrap">
                <a href="{{ route('login') }}" class="login-back">@lang('lang_v1.back_to_login')</a>
            </div>
@include('layouts.partials.auth_screen_close')
@endsection

@section('javascript')
@include('layouts.partials.auth_screen_script')
@endsection
