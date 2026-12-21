{{-- Support links of the header. public/js/support-live.js fills the counts, and shows the second link to the support team --}}
@php
    $support_color = session('business.theme_color') ?: 'primary';
    $support_class = 'tw-inline-flex tw-transition-all tw-duration-200 tw-gap-2 tw-bg-'.$support_color.'-800 hover:tw-bg-'.$support_color.'-700 tw-py-1.5 tw-px-3 tw-rounded-lg tw-items-center tw-justify-center tw-text-sm tw-font-medium tw-ring-1 tw-ring-white/10 hover:tw-text-white tw-text-white';
    $support_text = collect(['client', 'team', 'ticket', 'failed'])->mapWithKeys(fn ($key) => [$key => __('support_tickets.alerts.'.$key)])
        ->put('copied', __('support_tickets.copied'));
    $support_version = fn ($file) => asset($file).'?v='.@filemtime(public_path($file));
@endphp
<a href="{{ route('support.index') }}" class="{{ $support_class }}"
    data-support-live="{{ route('support.live') }}" data-client="{{ $support_version('js/socket.io.min.js') }}"
    data-ticket-url="{{ url('/support/__ID__') }}" data-text="{{ $support_text->toJson() }}">
    <svg aria-hidden="true" class="tw-size-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
        stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
        <path stroke="none" d="M0 0h24v24H0z" fill="none" />
        <path d="M12 12m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0" />
        <path d="M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0 -18 0" />
        <path d="M15 15l3.35 3.35" />
        <path d="M9 15l-3.35 3.35" />
        <path d="M5.65 5.65l3.35 3.35" />
        <path d="M18.35 5.65l-3.35 3.35" />
    </svg>
    @lang('support_tickets.customer_menu')
    <span class="label label-danger support-count" style="display: none;"></span>
</a>
@if (Route::has('superadmin.support-tickets'))
    <a href="{{ route('superadmin.support-tickets') }}" class="{{ $support_class }}" style="display: none;"
        data-support-team data-ticket-url="{{ url('/superadmin/support-tickets/__ID__') }}">
        @lang('support_tickets.team_link')
        <span class="label label-danger support-count" style="display: none;"></span>
    </a>
@endif
