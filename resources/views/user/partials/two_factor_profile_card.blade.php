@php
    $twoFactor = app(\App\Utils\TwoFactorUtil::class);
    $twoFactorOn = $twoFactor->isEnabled();
    $twoFactorConfirmed = $twoFactor->hasConfirmed($user);
@endphp
<div class="row">
    <div class="col-sm-12">
        <div class="box box-solid">
            <div class="box-header">
                <h3 class="box-title">@lang('two_factor.title')</h3>
            </div>
            <div class="box-body">
                @if ($twoFactorConfirmed && $twoFactorOn)
                    <p>@lang('two_factor.already_enabled')</p>
                @elseif ($twoFactorConfirmed)
                    <p>@lang('two_factor.saved_but_off')</p>
                @elseif ($twoFactorOn)
                    <p>@lang('two_factor.disabled')</p>
                @else
                    <p>@lang('two_factor.feature_off')</p>
                @endif
                <a href="{{ route('two-factor.setup') }}" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('two_factor.profile_link')</a>
            </div>
        </div>
    </div>
</div>
