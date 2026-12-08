@if (!$account_exist)
    <table class="table table-bordered table-striped">
        <tr>
            <td colspan="10" class="text-center">
                <h3>@lang('accounting::lang.no_accounts')</h3>
                <p>@lang('accounting::lang.add_default_accounts_help')</p>
                <a href="{{ route('accounting.create-default-accounts') }}"
                    class="btn btn-success btn-xs">@lang('accounting::lang.add_default_accounts') <i class="fas fa-file-import"></i></a>
            </td>
        </tr>
    </table>
@else
    <div class="row">
        <div class="col-md-4 mb-12 col-md-offset-4">
            <div class="input-group">
                <input type="input" class="form-control" id="accounts_tree_search">
                <span class="input-group-addon">
                    <i class="fas fa-search"></i>
                </span>
            </div>
        </div>

        <div class="col-md-4">
            <button class="btn btn-primary btn-sm" id="expand_all">@lang('accounting::lang.expand_all')</button>
            <button class="btn btn-primary btn-sm" id="collapse_all">@lang('accounting::lang.collapse_all')</button>
        </div>

        <div class="col-md-12" id="accounts_tree_container">
            <ul>
                @php $openedType = false; @endphp
                @foreach ($account_types as $key => $value)
                    @php
                        $typeAccounts = $accounts->where('account_primary_type', $key)->sortBy(function ($account) {
                            return (int) $account->gl_code;
                        })->values();
                        $treeNodes = collect();

                        if (
                            $typeAccounts->count() === 1
                            && (string) $typeAccounts[0]->gl_code === (string) $account_GLC[$key]
                            && $typeAccounts[0]->child_accounts->count() > 0
                        ) {
                            $treeNodes = $typeAccounts[0]->child_accounts->sortBy(function ($account) {
                                return (int) $account->gl_code;
                            })->values();
                        } else {
                            $treeNodes = $typeAccounts;
                        }
                    @endphp
                    @if ($treeNodes->isEmpty())
                        @continue
                    @endif
                    <li @if (! $openedType) data-jstree='{ "opened" : true }' @endif>
                        ({{ $account_GLC[$key] }})
                        - {{ $value }}
                        <ul>
                            @foreach ($treeNodes as $account)
                                @include('accounting::chart_of_accounts.account_node', ['account' => $account])
                            @endforeach
                        </ul>
                    </li>
                    @php $openedType = true; @endphp
                @endforeach
            </ul>
        </div>
    </div>
@endif
