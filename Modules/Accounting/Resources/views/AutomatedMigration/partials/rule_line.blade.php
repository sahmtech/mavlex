<tr>
    <td>
        <input type="hidden" name="lines[{{ $index }}][entry]" value="{{ $entry }}">
        <select name="lines[{{ $index }}][account_id]" class="form-control line-account" style="width:100%">
            @if (! empty($row->accounting_account_id))
                <option value="{{ $row->accounting_account_id }}" selected>{{ $account_names[$row->accounting_account_id] ?? $row->accounting_account_id }}</option>
            @endif
        </select>
        <small class="text-muted contact-hint" style="display:none">@lang('accounting::lang.auto_rule_contact_fallback_hint')</small>
    </td>
    <td class="text-center">
        <label style="font-weight: normal">
            <input type="checkbox" class="line-role" name="lines[{{ $index }}][role]" value="contact"
                @if (($row->account_role ?? null) == 'contact') checked @endif>
            @lang('accounting::lang.auto_rule_contact_short')
        </label>
    </td>
    <td>
        <select name="lines[{{ $index }}][type]" class="form-control">
            <option value="debit" @if (($row->type ?? 'debit') == 'debit') selected @endif>@lang('accounting::lang.debit')</option>
            <option value="credit" @if (($row->type ?? '') == 'credit') selected @endif>@lang('accounting::lang.credit')</option>
        </select>
    </td>
    <td>
        <select name="lines[{{ $index }}][amount]" class="form-control" required>
            @foreach ($amount_types as $key => $label)
                <option value="{{ $key }}" @if (($row->amount ?? null) == $key) selected @endif>{{ $label }}</option>
            @endforeach
        </select>
    </td>
    <td>
        <select name="lines[{{ $index }}][cost_center_id]" class="form-control">
            <option value="">@lang('accounting::lang.auto_rule_branch_cost_center')</option>
            @foreach ($cost_centers as $id => $name)
                <option value="{{ $id }}" @if (($row->cost_center_id ?? null) == $id) selected @endif>{{ $name }}</option>
            @endforeach
        </select>
    </td>
    <td class="text-center">
        <button type="button" class="btn btn-xs btn-danger remove-rule-line"><i class="fa fa-trash"></i></button>
    </td>
</tr>
