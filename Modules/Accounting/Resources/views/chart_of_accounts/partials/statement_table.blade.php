<div class="row" style="margin-bottom: 10px">
    <div class="col-sm-3 col-xs-6">
        <div class="small-box" style="background:#f1f5f9; padding:8px 12px; margin:0">
            <small class="text-muted">@lang('accounting::lang.balance_before_period')</small>
            <div style="font-size:16px; font-weight:bold" class="st-opening">-</div>
        </div>
    </div>
    <div class="col-sm-3 col-xs-6">
        <div class="small-box" style="background:#f0fdf4; padding:8px 12px; margin:0">
            <small class="text-muted">@lang('accounting::lang.period_debit')</small>
            <div style="font-size:16px; font-weight:bold" class="st-debit">-</div>
        </div>
    </div>
    <div class="col-sm-3 col-xs-6">
        <div class="small-box" style="background:#fef2f2; padding:8px 12px; margin:0">
            <small class="text-muted">@lang('accounting::lang.period_credit')</small>
            <div style="font-size:16px; font-weight:bold" class="st-credit">-</div>
        </div>
    </div>
    <div class="col-sm-3 col-xs-6">
        <div class="small-box" style="background:#eef2ff; padding:8px 12px; margin:0">
            <small class="text-muted">@lang('accounting::lang.closing_balance')</small>
            <div style="font-size:16px; font-weight:bold" class="st-closing">-</div>
        </div>
    </div>
</div>

<div class="table-responsive">
    <table class="table table-bordered table-striped" id="statement_table" style="width:100%">
        <thead>
            <tr>
                <th>@lang('messages.date')</th>
                <th>@lang('lang_v1.description')</th>
                <th>@lang('brand.note')</th>
                <th>@lang('accounting::lang.cost_center')</th>
                <th>@lang('lang_v1.added_by')</th>
                <th>@lang('account.debit')</th>
                <th>@lang('account.credit')</th>
                <th>@lang('lang_v1.balance')</th>
            </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
            <tr class="bg-gray font-17 footer-total">
                <td colspan="5"><strong>@lang('accounting::lang.period_total'):</strong></td>
                <td class="st-debit"></td>
                <td class="st-credit"></td>
                <td class="st-closing"></td>
            </tr>
        </tfoot>
    </table>
</div>
<div class="modal fade" id="printJournalEntry" tabindex="-1" role="dialog"></div>
