@php
    $account_label = function ($id) use ($accounts) {
        $account = $accounts[$id] ?? null;

        return $account ? $account->gl_code.' - '.$account->name : '-';
    };
@endphp
<div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">
                <i class="fas fa-eye"></i> @lang('accounting::lang.auto_rule_view_title'):
                {{ __('accounting::lang.'.$rule->name) }}
            </h4>
        </div>

        <div class="modal-body">
            <table class="table table-condensed table-bordered" style="margin-bottom: 12px">
                <tr>
                    <th style="width: 15%; background: #f8fafc">@lang('lang_v1.type')</th>
                    <td style="width: 35%">{{ __('accounting::lang.autoMigration.'.$rule->type) }}</td>
                    <th style="width: 15%; background: #f8fafc">@lang('business.business_location')</th>
                    <td>{{ $rule->businessLocation->name ?? __('accounting::lang.all_branches') }}</td>
                </tr>
                <tr>
                    <th style="background: #f8fafc">@lang('lang_v1.payment_method')</th>
                    <td>{{ $method_label ?? '-' }}</td>
                    <th style="background: #f8fafc">@lang('sale.status')</th>
                    <td>
                        @if ($rule->active)
                            <span class="label label-success">@lang('accounting::lang.auto_rule_status_active')</span>
                        @else
                            <span class="label label-default">@lang('accounting::lang.auto_rule_status_inactive')</span>
                        @endif
                    </td>
                </tr>
            </table>

            @if (! $is_new_style)
                <div class="alert alert-warning" style="padding: 8px 12px">@lang('accounting::lang.auto_rule_old_style_help')</div>
            @endif
            @if ($is_preview)
                <div class="alert alert-info" style="padding: 8px 12px"><i class="fas fa-info-circle"></i> @lang('accounting::lang.auto_rule_preview_notice')</div>
            @endif

            @forelse ($rule_entries as $number => $entry_lines)
                <h4 style="margin: 14px 0 6px; color: #1e3a8a">
                    <i class="fas fa-book"></i>
                    @if ($number == 2)
                        @lang('accounting::lang.second_journal_cost')
                    @else
                        @lang('accounting::lang.first_journal')
                    @endif
                </h4>
                <table class="table table-bordered table-condensed">
                    <thead>
                        <tr style="background: #1e3a8a; color: #fff">
                            <th style="width: 38%">@lang('accounting::lang.account')</th>
                            <th style="width: 20%">@lang('accounting::lang.debit')</th>
                            <th style="width: 20%">@lang('accounting::lang.credit')</th>
                            <th>@lang('accounting::lang.cost_center')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entry_lines->sortBy(fn ($l) => $l->type == 'debit' ? 0 : 1) as $line)
                            @php $amount_label = __('accounting::lang.autoMigration.'.$line->amount); @endphp
                            <tr>
                                <td>
                                    @if ($line->account_role == \Modules\Accounting\Utils\AutoPostingEngine::ROLE_CONTACT)
                                        <b><i class="fas fa-user" style="color: #2563eb"></i> @lang('accounting::lang.auto_rule_contact_account')</b>
                                        @if (! empty($line->accounting_account_id))
                                            <br><small class="text-muted">@lang('accounting::lang.auto_rule_contact_fallback', ['account' => $account_label($line->accounting_account_id)])</small>
                                        @endif
                                    @else
                                        {{ $account_label($line->accounting_account_id) }}
                                    @endif
                                </td>
                                <td>@if ($line->type == 'debit') <span style="color: #166534">{{ $amount_label }}</span> @endif</td>
                                <td>@if ($line->type == 'credit') <span style="color: #991b1b">{{ $amount_label }}</span> @endif</td>
                                <td>
                                    @if (! empty($line->cost_center_id))
                                        {{ $cost_centers[$line->cost_center_id] ?? '-' }}
                                    @else
                                        <span class="text-muted">@lang('accounting::lang.auto_rule_branch_auto')</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @empty
                <div class="alert alert-default" style="border: 1px solid #e2e8f0">@lang('accounting::lang.auto_rule_no_lines')</div>
            @endforelse

            @if ($rule_entries->isNotEmpty())
                <p class="text-muted" style="font-size: 12px; margin-top: -4px">
                    <i class="fas fa-info-circle"></i> @lang('accounting::lang.auto_rule_amount_note')
                    @if ($is_payment) <br><i class="fas fa-exchange-alt"></i> @lang('accounting::lang.auto_rule_payment_out_note') @endif
                </p>
            @endif
        </div>

        <div class="modal-footer">
            @if ($can_edit)
                <a href="{{ action([\Modules\Accounting\Http\Controllers\AutomatedMigrationController::class, 'edit'], [$rule->id]) }}" class="btn btn-primary">
                    <i class="fas fa-edit"></i> @lang('messages.edit')
                </a>
            @endif
            <button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button>
        </div>
    </div>
</div>
