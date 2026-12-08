@extends('layouts.app')

@section('title', __('accounting::lang.automatedMigration'))

@php
    $old_lines = old('lines');
    if (is_array($old_lines)) {
        $rows = collect($old_lines)->map(function ($l) {
            return (object) [
                'journal_entry_number' => (int) ($l['entry'] ?? 1),
                'accounting_account_id' => $l['account_id'] ?? null,
                'account_role' => ($l['role'] ?? null) ?: null,
                'type' => $l['type'] ?? 'debit',
                'amount' => $l['amount'] ?? null,
                'cost_center_id' => $l['cost_center_id'] ?? null,
            ];
        })->values();
    } else {
        $rows = $lines;
    }
    $entries = $is_payment ? [1] : [1, 2];
@endphp

@section('content')
    <section class="content-header">
        <h1>@lang('messages.edit'): @lang('accounting::lang.' . $mappingSetting->name)</h1>
    </section>

    <section class="content">
        {!! Form::open([
            'url' => action('\Modules\Accounting\Http\Controllers\AutomatedMigrationController@update', $mappingSetting->id),
            'method' => 'put',
            'id' => 'auto_rule_form',
        ]) !!}

        @component('components.widget', ['class' => 'box-primary'])
            <div class="row">
                <div class="col-sm-3">
                    <label>@lang('accounting::lang.operatio_type')</label>
                    <p class="form-control-static">@lang('accounting::lang.autoMigration.' . $mappingSetting->type)</p>
                </div>
                @if ($is_payment)
                    <div class="col-sm-3">
                        <label>@lang('accounting::lang.payment_method')</label>
                        <p class="form-control-static">{{ $method_label }}</p>
                    </div>
                @endif
                <div class="col-sm-3">
                    <label>@lang('accounting::lang.autoMigration.business_location')</label>
                    <p class="form-control-static">{{ $mappingSetting->businessLocation->name ?? __('accounting::lang.all_branches') }}</p>
                </div>
                <div class="col-sm-3">
                    <label>@lang('accounting::lang.migratio_status')</label>
                    <p class="form-control-static">
                        @if ($mappingSetting->active)
                            <span class="label label-success">@lang('accounting::lang.active')</span>
                        @else
                            <span class="label label-default">@lang('accounting::lang.inactive')</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="callout callout-info" style="margin-top: 8px">
                @if ($is_payment)
                    <p>@lang('accounting::lang.auto_rule_payment_help')</p>
                @else
                    <p>@lang('accounting::lang.auto_rule_invoice_help')</p>
                @endif
                <p style="margin:0">@lang('accounting::lang.auto_rule_branch_help')</p>
            </div>

            @foreach ($entries as $entry)
                <h4>
                    @if ($entry == 1)
                        @lang('accounting::lang.first_journal')
                    @else
                        @lang('accounting::lang.second_journal_cost')
                    @endif
                </h4>
                <table class="table table-bordered table-condensed auto-rule-table" data-entry="{{ $entry }}">
                    <thead>
                        <tr>
                            <th style="width: 30%">@lang('accounting::lang.account')</th>
                            <th style="width: 14%">@lang('accounting::lang.auto_rule_contact_account')</th>
                            <th style="width: 12%">@lang('accounting::lang.debit') / @lang('accounting::lang.credit')</th>
                            <th style="width: 20%">@lang('accounting::lang.amount')</th>
                            <th style="width: 20%">@lang('accounting::lang.cost_center')</th>
                            <th style="width: 4%"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows->where('journal_entry_number', $entry) as $row)
                            @include('accounting::AutomatedMigration.partials.rule_line', ['row' => $row, 'entry' => $entry, 'index' => $loop->parent->index * 100 + $loop->index])
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6">
                                <button type="button" class="btn btn-default btn-xs add-rule-line" data-entry="{{ $entry }}">
                                    <i class="fa fa-plus"></i> @lang('accounting::lang.auto_rule_add_line')</button>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            @endforeach

            <div class="row">
                <div class="col-sm-12">
                    <button type="submit" class="btn btn-primary pull-right">@lang('messages.save')</button>
                    <a href="{{ route('automated-migration.index') }}" class="btn btn-default pull-right" style="margin: 0 6px">@lang('messages.cancel')</a>
                </div>
            </div>
        @endcomponent

        {!! Form::close() !!}

        @component('components.widget', ['class' => 'box-solid', 'title' => __('accounting::lang.auto_rule_amounts_title')])
            <ul style="margin:0">
                @foreach ($amount_types as $key => $label)
                    <li><b>{{ $label }}</b>: @lang('accounting::lang.auto_amount_help.' . $key)</li>
                @endforeach
            </ul>
        @endcomponent
    </section>

    <template id="rule_line_template">
        @include('accounting::AutomatedMigration.partials.rule_line', [
            'row' => (object) ['accounting_account_id' => null, 'account_role' => null, 'type' => 'debit', 'amount' => null, 'cost_center_id' => null],
            'entry' => '__ENTRY__',
            'index' => '__INDEX__',
        ])
    </template>
@stop

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            var line_counter = 1000;

            function initAccountSelect($select) {
                $select.select2({
                    width: '100%',
                    allowClear: true,
                    placeholder: "@lang('messages.please_select')",
                    ajax: {
                        url: '{{ route('accounts-dropdown') }}',
                        dataType: 'json',
                        processResults: function(data) {
                            return { results: data };
                        },
                    },
                    escapeMarkup: function(markup) { return markup; },
                    templateResult: function(data) { return data.html || data.text; },
                    templateSelection: function(data) { return data.text; }
                });
            }

            function refreshRole($row) {
                var is_contact = $row.find('.line-role').is(':checked');
                $row.find('.contact-hint').toggle(is_contact);
                $row.find('.line-account').prop('required', !is_contact);
            }

            $('.auto-rule-table tbody tr').each(function() {
                initAccountSelect($(this).find('.line-account'));
                refreshRole($(this));
            });

            $(document).on('change', '.line-role', function() {
                refreshRole($(this).closest('tr'));
            });

            $(document).on('click', '.add-rule-line', function() {
                var entry = $(this).data('entry');
                var html = $('#rule_line_template').html()
                    .replace(/__ENTRY__/g, entry)
                    .replace(/__INDEX__/g, line_counter++);
                var $row = $(html);
                $(this).closest('table').find('tbody').append($row);
                initAccountSelect($row.find('.line-account'));
                refreshRole($row);
            });

            $(document).on('click', '.remove-rule-line', function() {
                $(this).closest('tr').remove();
            });
        });
    </script>
@endsection
