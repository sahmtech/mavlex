<table class="table table-bordered table-striped">
    <thead>
        <tr>
            <th>@lang('messages.action')</th>
            <th>@lang('user.name')</th>
            <th>@lang('accounting::lang.gl_code')</th>
            <th>@lang('accounting::lang.parent_account')</th>
            <th>@lang('accounting::lang.account_type')</th>
            <th>@lang('accounting::lang.account_sub_type')</th>
            <th>@lang('accounting::lang.detail_type')</th>
            <th>@lang('accounting::lang.primary_balance')</th>
            <th>@lang('sale.status')</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($accounts->sortBy(function ($account) { return (int) $account->gl_code; }) as $account)
            @include('accounting::chart_of_accounts.account_table_row', [
                'account' => $account,
                'parent_name' => '',
                'depth' => 0,
            ])
        @endforeach

        @if (!$account_exist)
            <tr>
                <td colspan="10" class="text-center">
                    <h3>@lang('accounting::lang.no_accounts')</h3>
                    <p>@lang('accounting::lang.add_default_accounts_help')</p>
                    <a href="{{ route('accounting.create-default-accounts') }}"
                        class="btn btn-success btn-xs">@lang('accounting::lang.add_default_accounts') <i class="fas fa-file-import"></i></a>
                </td>
            </tr>
        @endif
    </tbody>
</table>
