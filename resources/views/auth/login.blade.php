@extends('layouts.auth2')
@section('title', __('lang_v1.login'))
@section('body_class', 'login-screen')
@inject('request', 'Illuminate\Http\Request')

@section('page_style')
@include('layouts.partials.auth_screen_style')
@endsection

@section('content')
@php
    $username = old('username');
    $password = null;
    if (config('app.env') == 'demo') {
        $username = 'admin';
        $password = '123456';
        $demo_types = [
            'all_in_one' => 'admin', 'super_market' => 'admin', 'pharmacy' => 'admin-pharmacy',
            'electronics' => 'admin-electronics', 'services' => 'admin-services',
            'restaurant' => 'admin-restaurant', 'superadmin' => 'superadmin',
            'woocommerce' => 'woocommerce_user', 'essentials' => 'admin-essentials',
            'manufacturing' => 'manufacturer-demo',
        ];
        if (!empty($_GET['demo_type']) && array_key_exists($_GET['demo_type'], $demo_types)) {
            $username = $demo_types[$_GET['demo_type']];
        }
    }
@endphp

@include('layouts.partials.auth_screen_open')
            <h1>@lang('lang_v1.welcome_back')</h1>
            <p class="login-lead">@lang('lang_v1.login_to_your') {{ config('app.name') }}</p>

            @if (config('app.env') == 'demo')
                <div class="login-demo">
                    <h4>Demo Shops</h4>
                    <div class="login-demo-grid">
                        @foreach($demo_types as $type => $admin)
                            <a href="?demo_type={{ $type }}" class="demo-login" data-admin="{{ $admin }}">{{ ucwords(str_replace('_', ' ', $type)) }}</a>
                        @endforeach
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" id="login-form">
                {{ csrf_field() }}
                @if(!empty(session('status.msg')))
                    <div class="alert login-alert {{ !empty(session('status.success')) ? 'alert-success' : 'alert-danger' }}">
                        {{ session('status.msg') }}
                    </div>
                @endif

                <div class="login-field {{ $errors->has('username') ? 'has-error' : '' }}">
                    <label for="username">@lang('lang_v1.username')</label>
                    <input id="username" class="form-control" name="username" value="{{ $username }}" required autofocus autocomplete="username">
                    @if ($errors->has('username'))
                        <span class="login-error">{{ $errors->first('username') }}</span>
                    @endif
                </div>

                <div class="login-field {{ $errors->has('password') ? 'has-error' : '' }}">
                    <label for="password">@lang('lang_v1.password')</label>
                    <div class="login-password">
                        <input type="password" name="password" id="password" class="form-control" value="{{ $password }}" required autocomplete="current-password">
                        @include('layouts.partials.auth_password_toggle', ['id' => 'show_hide_icon', 'target' => 'password'])
                    </div>
                    @if ($errors->has('password'))
                        <span class="login-error">{{ $errors->first('password') }}</span>
                    @endif
                </div>

                <div class="login-meta">
                    <label class="login-remember">
                        <input type="checkbox" name="remember" {{ old('remember') ? 'checked' : '' }}>
                        <span>@lang('lang_v1.remember_me')</span>
                    </label>
                    @if (config('app.env') != 'demo')
                        <a href="{{ route('password.request') }}" class="login-forgot">@lang('lang_v1.forgot_your_password')</a>
                    @endif
                </div>

                @include('layouts.partials.turnstile_widget', ['turnstileId' => 'turnstile-login'])

                <button type="submit" class="login-submit">@lang('lang_v1.login')</button>
            </form>

            @if (config('constants.allow_registration'))
                <div class="login-register">
                    <span>{{ __('business.not_yet_registered') }}</span>
                    <a href="{{ route('business.getRegister') }}">{{ __('business.register_now') }}</a>
                </div>
            @endif
@include('layouts.partials.auth_screen_close')
@stop

@section('javascript')
@include('layouts.partials.auth_screen_script')
<script type="text/javascript">
    $(document).ready(function() {
        $('a.demo-login').off('click').on('click', function(e) {
            e.preventDefault();
            $('#username').val($(this).data('admin'));
            $('#password').val("{{ $password }}");
            $('form#login-form').submit();
        });
    });
</script>
@endsection
