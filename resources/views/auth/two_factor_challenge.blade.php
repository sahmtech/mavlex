@extends('layouts.auth2')
@section('title', __('two_factor.challenge_title'))
@section('body_class', 'login-screen')

@section('page_style')
@include('layouts.partials.auth_screen_style')
@endsection

@section('content')
@include('layouts.partials.auth_screen_open')
            <h1>@lang('two_factor.challenge_title')</h1>
            <p class="login-lead">@lang('two_factor.challenge_help')</p>

            <form method="POST" action="{{ route('two-factor.challenge.store') }}">
                @csrf
                <div class="login-field {{ $errors->has('code') ? 'has-error' : '' }}">
                    <label for="code">@lang('two_factor.code_or_recovery')</label>
                    <input id="code" class="form-control" name="code" value="{{ old('code') }}" inputmode="text" autocomplete="one-time-code" autofocus required>
                    @if ($errors->has('code'))
                        <span class="login-error">{{ $errors->first('code') }}</span>
                    @endif
                </div>

                <button type="submit" class="login-submit">@lang('two_factor.verify')</button>
            </form>

            <form method="POST" action="{{ route('two-factor.challenge.cancel') }}" class="login-back-wrap">
                @csrf
                <button type="submit" class="login-back">@lang('two_factor.back_to_login')</button>
            </form>
@include('layouts.partials.auth_screen_close')
@endsection

@section('javascript')
@include('layouts.partials.auth_screen_script')
@endsection
