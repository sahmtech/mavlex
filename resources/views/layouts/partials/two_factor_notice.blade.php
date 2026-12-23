@auth
    @php
        $twoFactorNotice = app(\App\Utils\TwoFactorUtil::class)->notice(auth()->user());
    @endphp
    @if (!empty($twoFactorNotice))
        <div class="tw-mx-4 tw-mt-3 no-print">
            <div class="alert alert-warning" style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <span style="color:#000; font-weight:700; font-size:16px;">{{ $twoFactorNotice }}</span>
                <a href="{{ route('two-factor.setup') }}" class="tw-dw-btn tw-dw-btn-sm" style="background:#1e293b; border-color:#1e293b; color:#fff !important; font-weight:700; font-size:14px; text-decoration:none !important;">@lang('two_factor.setup_now')</a>
            </div>
        </div>
    @endif
@endauth
