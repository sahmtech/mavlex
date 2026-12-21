<ul class="nav nav-tabs" style="margin-bottom: 16px;">
    <li class="{{ $active === 'tickets' ? 'active' : '' }}">
        <a href="{{ route('superadmin.support-tickets') }}"><i class="fa fa-life-ring"></i> @lang('support_tickets.title')</a>
    </li>
    @can('superadmin')
        <li class="{{ $active === 'departments' ? 'active' : '' }}">
            <a href="{{ route('superadmin.support-tickets.departments') }}">@lang('support_tickets.departments')</a>
        </li>
        <li class="{{ $active === 'assign' ? 'active' : '' }}">
            <a href="{{ route('superadmin.support-tickets.assign') }}">@lang('support_tickets.assign')</a>
        </li>
    @endcan
</ul>
