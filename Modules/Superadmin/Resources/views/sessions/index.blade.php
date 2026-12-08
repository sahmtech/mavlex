@extends('layouts.app')
@section('title', __('session_mgmt.title'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">
                @lang('session_mgmt.title')
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('session_mgmt.help')</small>
            </h1>
            <div class="tw-flex tw-items-center tw-gap-2">
                <select id="session_view" class="form-control" style="width: 220px;">
                    <option value="active_sessions">@lang('session_mgmt.active_sessions')</option>
                    <option value="all_users">@lang('session_mgmt.all_users')</option>
                    <option value="locked_users">@lang('session_mgmt.locked_users')</option>
                    <option value="disabled_logins">@lang('session_mgmt.disabled_logins')</option>
                    <option value="active_businesses">@lang('session_mgmt.active_businesses')</option>
                    <option value="inactive_businesses">@lang('session_mgmt.inactive_businesses')</option>
                </select>
                <button type="button" class="btn btn-default" id="session_refresh">
                    <i class="fa fa-refresh"></i> @lang('session_mgmt.refresh')
                </button>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="session-cards">
            @foreach ([
                'active_sessions' => 'fa-desktop',
                'unique_users' => 'fa-users',
                'locked_users' => 'fa-lock',
                'disabled_logins' => 'fa-user-times',
                'active_businesses' => 'fa-building',
                'inactive_businesses' => 'fa-building-o',
            ] as $key => $icon)
                <div class="session-card">
                    <div>
                        <strong data-stat="{{ $key }}">{{ $stats[$key] ?? 0 }}</strong>
                        <span>@lang('session_mgmt.'.$key)</span>
                    </div>
                    <i class="fa {{ $icon }}"></i>
                </div>
            @endforeach
        </div>

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200">
            <div class="tw-p-4 sm:tw-p-5">
                <table class="table table-bordered table-striped" id="sessions_table" style="width: 100%;"></table>
            </div>
        </div>
    </section>
@endsection

@section('css')
<style>
    .session-cards {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 18px;
    }
    .session-card {
        background: #fff;
        border: 1px solid #e6e8ee;
        border-radius: 12px;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .session-card strong {
        display: block;
        font-size: 28px;
        line-height: 1.1;
        color: #1f2430;
    }
    .session-card span {
        color: #7b8190;
    }
    .session-card i {
        font-size: 34px;
        color: #d5d8e0;
    }
    #sessions_table_wrapper .dropdown-menu {
        z-index: 30;
    }
    @media (max-width: 900px) {
        .session-cards { grid-template-columns: 1fr; }
    }
</style>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function () {
        var labels = {
            actions: @json(__('session_mgmt.actions')),
            user_info: @json(__('session_mgmt.user_info')),
            business: @json(__('session_mgmt.business')),
            session_info: @json(__('session_mgmt.session_info')),
            status: @json(__('session_mgmt.status')),
            owner: @json(__('session_mgmt.owner')),
            users: @json(__('session_mgmt.users')),
            locked_until: @json(__('session_mgmt.locked_until')),
            name: @json(__('session_mgmt.business'))
        };
        var sets = {
            active_sessions: [
                { data: 'action', name: 'action', title: labels.actions, orderable: false, searchable: false },
                { data: 'user_info', name: 'user_info', title: labels.user_info },
                { data: 'business', name: 'business', title: labels.business },
                { data: 'session_info', name: 'session_info', title: labels.session_info },
                { data: 'status', name: 'status', title: labels.status, orderable: false, searchable: false }
            ],
            all_users: [
                { data: 'action', name: 'action', title: labels.actions, orderable: false, searchable: false },
                { data: 'user_info', name: 'user_info', title: labels.user_info },
                { data: 'business', name: 'business', title: labels.business },
                { data: 'session_info', name: 'session_info', title: labels.session_info, searchable: false },
                { data: 'status', name: 'status', title: labels.status, orderable: false, searchable: false }
            ],
            locked_users: [
                { data: 'action', name: 'action', title: labels.actions, orderable: false, searchable: false },
                { data: 'user_info', name: 'user_info', title: labels.user_info },
                { data: 'business', name: 'business', title: labels.business },
                { data: 'login_locked_until', name: 'users.login_locked_until', title: labels.locked_until, searchable: false },
                { data: 'status', name: 'status', title: labels.status, orderable: false, searchable: false }
            ],
            disabled_logins: [
                { data: 'action', name: 'action', title: labels.actions, orderable: false, searchable: false },
                { data: 'user_info', name: 'user_info', title: labels.user_info },
                { data: 'business', name: 'business', title: labels.business },
                { data: 'status', name: 'status', title: labels.status, orderable: false, searchable: false }
            ],
            active_businesses: [
                { data: 'name', name: 'business.name', title: labels.name },
                { data: 'owner_name', name: 'owner_name', title: labels.owner },
                { data: 'users_count', name: 'users_count', title: labels.users, searchable: false },
                { data: 'status', name: 'status', title: labels.status, orderable: false, searchable: false },
                { data: 'action', name: 'action', title: labels.actions, orderable: false, searchable: false }
            ]
        };
        sets.inactive_businesses = sets.active_businesses;

        var table = null;

        function initTable() {
            var view = $('#session_view').val();
            var cols = sets[view];
            if (table) {
                table.destroy();
                $('#sessions_table').empty();
            }
            table = $('#sessions_table').DataTable({
                processing: true,
                serverSide: true,
                pageLength: 25,
                buttons: true,
                ajax: {
                    url: @json(route('superadmin.sessions')),
                    data: function (d) {
                        d.view = $('#session_view').val();
                    }
                },
                columns: cols,
                aaSorting: view === 'active_sessions' ? [[3, 'desc']] : [[1, 'asc']]
            });
        }

        function refreshStats() {
            $.get(@json(route('superadmin.sessions.stats')), function (data) {
                Object.keys(data).forEach(function (key) {
                    $('[data-stat="' + key + '"]').text(data[key]);
                });
            });
        }

        $('#session_view').on('change', initTable);
        $('#session_refresh').on('click', function () {
            if (table) {
                table.ajax.reload(null, false);
            }
            refreshStats();
        });

        $(document).on('click', '.session-action', function (e) {
            e.preventDefault();
            var link = $(this);
            var send = function () {
                $.ajax({
                    method: 'POST',
                    url: @json(route('superadmin.sessions.act')),
                    dataType: 'json',
                    data: {
                        _token: @json(csrf_token()),
                        action: link.data('action'),
                        user: link.data('user'),
                        session: link.data('session'),
                        business: link.data('business')
                    },
                    success: function (result) {
                        if (result.success == 1) {
                            toastr.success(result.msg);
                            if (result.redirect) {
                                window.location = result.redirect;
                                return;
                            }
                            table.ajax.reload(null, false);
                            refreshStats();
                        } else {
                            toastr.error(result.msg);
                        }
                    }
                });
            };
            if (link.data('confirm')) {
                swal({
                    title: link.data('confirm'),
                    icon: 'warning',
                    buttons: true,
                    dangerMode: true
                }).then(function (confirmed) {
                    if (confirmed) {
                        send();
                    }
                });
                return;
            }
            send();
        });

        initTable();
    });
</script>
@endsection
