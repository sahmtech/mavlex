<tr @if ($depth === 0) class="bg-gray" @endif>
    <td>
        <div class="btn-group">
            <button type="button" class="btn btn-info dropdown-toggle btn-xs" data-toggle="dropdown" aria-expanded="false">
                {{ __('messages.actions') }}<span class="caret"></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-left" role="menu">
                @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.view_ledger'))
                    <li>
                        <a href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'ledger'], $account->id) }}">
                            <i class="fas fa-file-alt"></i> @lang('accounting::lang.ledger')
                        </a>
                    </li>
                @endif
                @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.edit_accounts'))
                    <li>
                        <a class="btn-modal"
                            href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'edit'], $account->id) }}"
                            data-href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'edit'], $account->id) }}"
                            data-container="#create_account_modal">
                            <i class="fas fa-edit"></i> @lang('messages.edit')
                        </a>
                    </li>
                @endif
                @if (auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) || auth()->user()->can('superadmin') || auth()->user()->can('accounting.active_accounts'))
                    <li>
                        <a class="activate-deactivate-btn"
                            href="{{ action([\Modules\Accounting\Http\Controllers\CoaController::class, 'activateDeactivate'], $account->id) }}">
                            <i class="fas fa-power-off"></i>
                            @if ($account->status == 'active')
                                @lang('messages.deactivate')
                            @else
                                @lang('messages.activate')
                            @endif
                        </a>
                    </li>
                @endif
            </ul>
        </div>
    </td>
    <td style="padding-inline-start: {{ 12 + ($depth * 24) }}px">{{ $account->name }}</td>
    <td>{{ $account->gl_code }}</td>
    <td>{{ $parent_name }}</td>
    <td>
        @if (!empty($account->account_primary_type))
            {{ __('accounting::lang.'.$account->account_primary_type) }}
        @endif
    </td>
    <td>
        @if (!empty($account->account_sub_type))
            {{ Str::contains(__('accounting::lang.'.$account->account_sub_type->name), 'lang.') ? $account->account_sub_type->name : __('accounting::lang.'.$account->account_sub_type->name) }}
        @endif
    </td>
    <td>
        @if (!empty($account->detail_type))
            {{ Str::contains(__('accounting::lang.'.$account->detail_type->name), 'lang.') ? $account->detail_type->name : __('accounting::lang.'.$account->detail_type->name) }}
        @endif
    </td>
    <td>
        @if (!empty($account->balance))
            @format_currency($account->balance)
        @endif
    </td>
    <td>
        @if ($account->status == 'active')
            <span class="label bg-light-green">@lang('accounting::lang.active')</span>
        @elseif($account->status == 'inactive')
            <span class="label bg-red">@lang('lang_v1.inactive')</span>
        @endif
    </td>
</tr>
@foreach ($account->child_accounts->sortBy(function ($child) { return (int) $child->gl_code; }) as $child_account)
    @include('accounting::chart_of_accounts.account_table_row', [
        'account' => $child_account,
        'parent_name' => $account->name,
        'depth' => $depth + 1,
    ])
@endforeach
