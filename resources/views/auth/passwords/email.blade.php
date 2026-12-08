@extends('layouts.auth2')
@section('title', __('lang_v1.reset_password'))
@section('body_class', 'login-screen')

@section('page_style')
@include('layouts.partials.auth_screen_style')
@endsection

@section('content')
@include('layouts.partials.auth_screen_open')
            <h1>@lang('lang_v1.reset_password')</h1>
            <p class="login-lead">@lang('lang_v1.send_password_reset_link')</p>

            @if (session('status') && is_string(session('status')))
                <div class="alert alert-success login-alert" role="alert">
                    {{ session('status') }}
                </div>
            @endif

            <form method="POST" action="{{ route('password.email') }}">
                {{ csrf_field() }}

                <div class="login-field {{ $errors->has('email') ? 'has-error' : '' }}">
                    <label for="email">@lang('business.email')</label>
                    <input id="email" type="email" class="form-control" name="email" value="{{ old('email') }}" required autofocus autocomplete="email">
                    @if ($errors->has('email'))
                        <span class="login-error">{{ $errors->first('email') }}</span>
                    @endif
                </div>

                <button type="submit" class="login-submit">@lang('lang_v1.send_password_reset_link')</button>
            </form>

            <div class="login-back-wrap">
                <a href="{{ route('login') }}" class="login-back">@lang('lang_v1.back_to_login')</a>
            </div>
@include('layouts.partials.auth_screen_close')
@endsection

@section('javascript')
@include('layouts.partials.auth_screen_script')
@endsection
