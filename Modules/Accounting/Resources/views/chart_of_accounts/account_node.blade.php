<li @if ($account->child_accounts->count() == 0) data-jstree='{ "icon" : "fas fa-arrow-alt-circle-right" }' @endif>
    @if (!empty($account->gl_code))
        ({{ $account->gl_code }}) -
    @endif
    {{ $account->name }}
    - @format_currency($account->balance ?? 0)
    @if ($account->status == 'active')
        <span><i class="fas fa-check text-success" title="@lang('accounting::lang.active')"></i></span>
    @elseif($account->status == 'inactive')
        <span><i class="fas fa-times text-danger" title="@lang('lang_v1.inactive')" style="font-size: 14px;"></i></span>
    @endif
    <span class="tree-actions">
        @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.view_ledger'))
            <a class="btn-modal btn-xs btn-default text-success ledger-link" style="margin: 2px;"
                title="@lang('accounting::lang.ledger')"
                href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'ledger'], $account->id) }}">
                <i class="fas fa-file-alt"></i>
            </a>
        @endif
        @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.edit_accounts'))
            <a class="btn-modal btn-xs btn-default text-primary" style="margin: 2px;" title="@lang('messages.edit')"
                href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'edit'], $account->id) }}"
                data-href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'edit'], $account->id) }}"
                data-container="#create_account_modal">
                <i class="fas fa-edit"></i>
            </a>
        @endif
        @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.add_extra_accounts'))
            <a class="btn-modal btn-xs btn-default text-primary" style="margin: 2px;" title="@lang('accounting::lang.add_account')"
                href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'open_create_dialog'], $account->id) }}"
                data-href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'open_create_dialog'], $account->id) }}"
                data-container="#create_account_modal">
                <i class="fas fa-plus"></i>
            </a>
        @endif
        @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.active_accounts'))
            <a class="activate-deactivate-btn text-warning btn-xs btn-default" style="margin: 2px;"
                title="@if ($account->status == 'active') @lang('messages.deactivate') @else @lang('messages.activate') @endif"
                href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'activateDeactivate'], $account->id) }}">
                <i class="fas fa-power-off"></i>
            </a>
        @endif
    </span>
    @if ($account->child_accounts->count() > 0)
        <ul>
            @foreach ($account->child_accounts->sortBy(function ($child) { return (int) $child->gl_code; }) as $child_account)
                @include('accounting::chart_of_accounts.account_node', ['account' => $child_account])
            @endforeach
        </ul>
    @endif
</li>
