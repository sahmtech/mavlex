@auth
    @php
        $twoFactorNotice = app(\App\Utils\TwoFactorUtil::class)->notice(auth()->user());
    @endphp
    @if (!empty($twoFactorNotice))
        <div class="tw-mx-4 tw-mt-3">
            <div class="alert alert-warning" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <span>{{ $twoFactorNotice }}</span>
                <a href="{{ route('two-factor.setup') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-warning">@lang('two_factor.setup_now')</a>
            </div>
        </div>
    @endif
@endauth
