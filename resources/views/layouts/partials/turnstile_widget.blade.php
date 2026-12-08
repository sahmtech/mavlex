@php
    $turnstile = app(\App\Utils\TurnstileUtil::class);
    $turnstileId = $turnstileId ?? 'turnstile-container';
@endphp
@if($turnstile->isActive())
    <div class="form-group {{ $errors->has('cf-turnstile-response') ? 'has-error' : '' }}" style="margin: 12px 0;">
        <div id="{{ $turnstileId }}"></div>
        @if($errors->has('cf-turnstile-response'))
            <span class="help-block"><strong>{{ $errors->first('cf-turnstile-response') }}</strong></span>
        @endif
    </div>
    @once
        <script>
            window.TURNSTILE_SITE_KEY = @json($turnstile->siteKey());
            window.TURNSTILE_LANG = @json(substr((string) app()->getLocale(), 0, 2));
            window.onTurnstileLoad = window.onTurnstileLoad || function () {
                window.turnstileLoaded = true;
                if (!window.renderTurnstileWidget || !window.jQuery) {
                    return;
                }
                window.renderTurnstileWidget('#turnstile-login');
                if (jQuery('#turnstile-container').is(':visible')) {
                    window.renderTurnstileWidget('#turnstile-container');
                }
            };
        </script>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=onTurnstileLoad&render=explicit" async defer></script>
    @endonce
@endif
