@extends('layouts.app')
@section('title', __('login_security.locked_users'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('login_security.locked_users')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('login_security.view_locked_users_help')</small>
        </h1>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200">
            <div class="tw-p-4 sm:tw-p-5">
                <table class="table table-bordered table-striped" id="locked_users_table">
                    <thead>
                        <tr>
                            <th>@lang('login_security.username')</th>
                            <th>@lang('login_security.name')</th>
                            <th>@lang('login_security.business_name')</th>
                            <th>@lang('login_security.locked_until')</th>
                            <th>@lang('login_security.action')</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </section>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function () {
        var locked_users_table = $('#locked_users_table').DataTable({
            processing: true,
            serverSide: true,
            ajax: '{{ route('superadmin.locked-users') }}',
            columns: [
                { data: 'username', name: 'users.username' },
                { data: 'name', name: 'name' },
                { data: 'business_name', name: 'business.name' },
                { data: 'login_locked_until', name: 'users.login_locked_until' },
                { data: 'action', name: 'action', orderable: false, searchable: false }
            ]
        });

        $(document).on('click', '.unlock-user', function () {
            var href = $(this).data('href');
            $.ajax({
                method: 'POST',
                url: href,
                dataType: 'json',
                data: { _token: '{{ csrf_token() }}' },
                success: function (result) {
                    if (result.success == 1) {
                        toastr.success(result.msg);
                        locked_users_table.ajax.reload();
                    } else {
                        toastr.error(result.msg);
                    }
                }
            });
        });
    });
</script>
@endsection
