@extends('layouts.app')
@section('title', __('stock_count.stock_count') . ' ' . $count->ref_no)

@section('content')
@php
    $C = \App\Http\Controllers\StockCountController::class;
    $util = app(\App\Utils\Util::class);
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">
        @lang('stock_count.stock_count') <span dir="ltr">{{ $count->ref_no }}</span>
        <span class="label {{ $C::statusClass($count->status) }}" style="font-size:13px; vertical-align:middle;">@lang('stock_count.status_' . $count->status)</span>
    </h1>
</section>

<section class="content">
    @component('components.widget', ['class' => 'box-solid'])
        <div class="row">
            <div class="col-sm-3"><b>@lang('business.location'):</b> {{ optional($count->location)->name }}</div>
            <div class="col-sm-3"><b>@lang('stock_count.count_date'):</b> {{ $util->format_date($count->count_date, true) }}</div>
            <div class="col-sm-3"><b>@lang('stock_count.scope'):</b> {{ $scope_label }}</div>
            <div class="col-sm-3"><b>@lang('lang_v1.added_by'):</b> {{ optional($count->creator)->user_full_name }}</div>
            @if($count->isApproved() || $count->status == 'cancelled')
                <div class="col-sm-3"><b>@lang('stock_count.approved_by'):</b> {{ optional($count->approver)->user_full_name }} — {{ $count->approved_at ? $util->format_date($count->approved_at, true) : '' }}</div>
            @endif
            @if($count->status == 'cancelled')
                <div class="col-sm-6"><b>@lang('stock_count.cancelled_by'):</b> {{ optional($count->canceller)->user_full_name }} — {{ $util->format_date($count->cancelled_at, true) }} — {{ $count->cancel_reason }}</div>
            @endif
            @if(!empty($count->notes))
                <div class="col-sm-12" style="margin-top:6px;"><b>@lang('stock_count.notes'):</b> {{ $count->notes }}</div>
            @endif
            @if($count->isApproved())
                <div class="col-sm-12" style="margin-top:6px;">
                    @if($count->shortageTransaction)
                        <button type="button" class="btn btn-link btn-modal" style="padding:0 12px 0 0;" data-container=".view_modal"
                            data-href="{{ action([\App\Http\Controllers\StockAdjustmentController::class, 'show'], [$count->shortage_transaction_id]) }}">
                            <i class="fa fa-arrow-down text-danger"></i> @lang('stock_count.shortage_doc')
                        </button>
                    @endif
                    @if($count->surplusTransaction)
                        <span><i class="fa fa-arrow-up text-success"></i> @lang('stock_count.surplus_doc'): {{ $count->ref_no }}</span>
                    @endif
                </div>
            @endif
        </div>
    @endcomponent

    {{-- Summary --}}
    <div class="row" id="sc_summary">
        <div class="col-md-2 col-sm-4 col-xs-6">
            <div class="info-box info-box-new-style"><span class="info-box-icon bg-aqua"><i class="fa fa-list"></i></span>
                <div class="info-box-content"><span class="info-box-text">@lang('stock_count.items')</span><span class="info-box-number" data-k="items"></span></div></div>
        </div>
        <div class="col-md-2 col-sm-4 col-xs-6">
            <div class="info-box info-box-new-style"><span class="info-box-icon bg-blue"><i class="fa fa-check-square-o"></i></span>
                <div class="info-box-content"><span class="info-box-text">@lang('stock_count.counted_items')</span><span class="info-box-number" data-k="counted"></span></div></div>
        </div>
        <div class="col-md-2 col-sm-4 col-xs-6">
            <div class="info-box info-box-new-style"><span class="info-box-icon bg-gray"><i class="fa fa-check-circle"></i></span>
                <div class="info-box-content"><span class="info-box-text">@lang('stock_count.matched_items')</span><span class="info-box-number" data-k="matched_items"></span></div></div>
        </div>
        <div class="col-md-2 col-sm-4 col-xs-6">
            <div class="info-box info-box-new-style"><span class="info-box-icon bg-red"><i class="fa fa-arrow-down"></i></span>
                <div class="info-box-content"><span class="info-box-text">@lang('stock_count.shortage')</span><span class="info-box-number"><span data-k="shortage_items"></span>
                    @if($see_cost)<small class="text-danger" style="display:block" data-k="shortage_value" data-money="1"></small>@endif</span></div></div>
        </div>
        <div class="col-md-2 col-sm-4 col-xs-6">
            <div class="info-box info-box-new-style"><span class="info-box-icon bg-green"><i class="fa fa-arrow-up"></i></span>
                <div class="info-box-content"><span class="info-box-text">@lang('stock_count.surplus')</span><span class="info-box-number"><span data-k="surplus_items"></span>
                    @if($see_cost)<small class="text-success" style="display:block" data-k="surplus_value" data-money="1"></small>@endif</span></div></div>
        </div>
        @if($see_cost)
        <div class="col-md-2 col-sm-4 col-xs-6">
            <div class="info-box info-box-new-style"><span class="info-box-icon bg-yellow"><i class="fa fa-balance-scale"></i></span>
                <div class="info-box-content"><span class="info-box-text">@lang('stock_count.net_value')</span><span class="info-box-number" data-k="net_value" data-money="1"></span></div></div>
        </div>
        @endif
    </div>

    @component('components.widget', ['class' => 'box-primary'])
        {{-- Tools --}}
        <div class="row">
            <div class="col-md-12" style="margin-bottom:10px;">
                <a href="{{ action([$C, 'index']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fa fa-arrow-right"></i> @lang('stock_count.back_to_list')</a>
                @if($count->isCounting())
                    <a target="_blank" href="{{ action([$C, 'printCount'], [$count->id]) }}?sheet=1" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-info"><i class="fa fa-print"></i> @lang('stock_count.print_sheet')</a>
                @endif
                <a target="_blank" href="{{ action([$C, 'printCount'], [$count->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-info"><i class="fa fa-print"></i> @lang('stock_count.print_report')</a>
                <a href="{{ action([$C, 'export'], [$count->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-success"><i class="fa fa-file-excel-o"></i> @lang('stock_count.export_excel')</a>
                @if($can_count)
                    <a href="{{ action([$C, 'export'], [$count->id]) }}?blind=1" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-success"><i class="fa fa-file-excel-o"></i> @lang('stock_count.export_blind')</a>
                    <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-success" data-toggle="modal" data-target="#sc_import_modal"><i class="fa fa-upload"></i> @lang('stock_count.import_excel')</button>
                @endif
                <span class="pull-left">
                    @if($can_approve)
                        <button type="button" id="sc_approve" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-success tw-text-white"><i class="fa fa-check"></i> @lang('stock_count.approve')</button>
                    @endif
                    @if($can_count)
                        <button type="button" id="sc_delete" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-error tw-text-white"><i class="fa fa-trash"></i> @lang('messages.delete')</button>
                    @endif
                    @if($can_cancel)
                        <button type="button" id="sc_cancel" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-error tw-text-white"><i class="fa fa-undo"></i> @lang('stock_count.cancel_count')</button>
                    @endif
                </span>
            </div>
        </div>

        @if($can_count)
            <div class="row">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fa fa-barcode"></i></span>
                        <input type="text" id="sc_scan" class="form-control" autocomplete="off" placeholder="@lang('stock_count.scan_placeholder')" autofocus>
                    </div>
                    <p class="help-block" style="margin:2px 0 0;">@lang('stock_count.scan_help')</p>
                </div>
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fa fa-search"></i></span>
                        <input type="text" id="sc_product_search" class="form-control" placeholder="@lang('stock_count.add_item_placeholder')">
                    </div>
                </div>
                <div class="col-md-2">
                    <span id="sc_save_state" class="text-muted"></span>
                </div>
            </div>
            <hr style="margin:10px 0;">
        @endif

        <div class="row">
            <div class="col-md-7">
                <div class="btn-group" id="sc_filter">
                    <button type="button" class="btn btn-default btn-sm active" data-f="all">@lang('lang_v1.all')</button>
                    <button type="button" class="btn btn-default btn-sm" data-f="uncounted">@lang('stock_count.filter_uncounted')</button>
                    <button type="button" class="btn btn-default btn-sm" data-f="shortage">@lang('stock_count.shortage')</button>
                    <button type="button" class="btn btn-default btn-sm" data-f="surplus">@lang('stock_count.surplus')</button>
                    <button type="button" class="btn btn-default btn-sm" data-f="matched">@lang('stock_count.matched_items')</button>
                </div>
                @if($can_count)
                    <label style="margin-right:12px; font-weight:normal;"><input type="checkbox" id="sc_blind"> @lang('stock_count.hide_system_qty')</label>
                @endif
            </div>
            <div class="col-md-5">
                <input type="text" id="sc_text_filter" class="form-control input-sm" placeholder="@lang('stock_count.filter_placeholder')">
            </div>
        </div>

        <div class="table-responsive" style="margin-top:10px;">
            <table class="table table-bordered table-condensed table-striped" id="sc_table">
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th>@lang('product.sku')</th>
                        <th>@lang('sale.product')</th>
                        <th class="sc-sys">@lang('stock_count.system_qty')</th>
                        <th style="width:120px">@lang('stock_count.counted_qty')</th>
                        <th class="sc-sys">@lang('stock_count.difference')</th>
                        @if($see_cost)
                            <th class="sc-sys">@lang('stock_count.unit_cost')</th>
                            <th class="sc-sys">@lang('stock_count.difference_value')</th>
                        @endif
                        <th style="width:140px">@lang('stock_count.reason')</th>
                        <th>@lang('stock_count.note')</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
            <div class="text-center"><button type="button" id="sc_more" class="btn btn-default btn-sm" style="display:none">@lang('stock_count.show_more')</button></div>
            <p class="help-block"><i class="fa fa-info-circle"></i> @lang('stock_count.variance_help')</p>
        </div>
    @endcomponent
</section>

@if($can_count)
<div class="modal fade" id="sc_import_modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            {!! Form::open(['url' => action([$C, 'import'], [$count->id]), 'method' => 'post', 'files' => true]) !!}
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                <h4 class="modal-title">@lang('stock_count.import_excel')</h4>
            </div>
            <div class="modal-body">
                <p>@lang('stock_count.import_help')</p>
                {!! Form::file('count_file', ['accept' => '.xlsx,.xls,.csv', 'required']) !!}
            </div>
            <div class="modal-footer">
                <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('stock_count.import')</button>
                <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
            </div>
            {!! Form::close() !!}
        </div>
    </div>
</div>
@endif
@stop

@section('javascript')
<script>
(function () {
    var LINES = @json($lines);
    var SUMMARY = @json($summary);
    var REASONS = @json($reasons);
    var CAN_COUNT = {{ $can_count ? 'true' : 'false' }};
    var SEE_COST = {{ $see_cost ? 'true' : 'false' }};
    var URLS = {
        lines: '{{ action([$C, 'saveLines'], [$count->id]) }}',
        scan: '{{ action([$C, 'scan'], [$count->id]) }}',
        approve: '{{ action([$C, 'approve'], [$count->id]) }}',
        cancel: '{{ action([$C, 'cancel'], [$count->id]) }}',
        destroy: '{{ action([$C, 'destroy'], [$count->id]) }}',
        index: '{{ action([$C, 'index']) }}'
    };
    var T = {
        saving: @json(__('stock_count.saving')),
        saved: @json(__('stock_count.saved')),
        not_found: @json(__('stock_count.item_not_found')),
        approve_confirm: @json(__('stock_count.approve_confirm')),
        uncounted_warning: @json(__('stock_count.uncounted_warning')),
        cancel_prompt: @json(__('stock_count.cancel_prompt')),
        reason_required: @json(__('stock_count.cancel_reason_required')),
        delete_confirm: @json(__('stock_count.delete_confirm'))
    };
    var PAGE = 300, shown = PAGE, filter = 'all', textFilter = '';
    var byId = {};
    LINES.forEach(function (l) { byId[l.id] = l; });

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function qty(n) { return n == null ? '' : Number(n).toLocaleString('en', { maximumFractionDigits: 4 }); }
    function money(n) { return n == null ? '' : __currency_trans_from_en(n, true); }
    function state(l) {
        if (l.counted_qty == null) return 'uncounted';
        if (l.difference < 0) return 'shortage';
        if (l.difference > 0) return 'surplus';
        return 'matched';
    }
    function visible(l) {
        if (filter !== 'all' && state(l) !== filter) return false;
        if (textFilter) {
            var hay = (l.name + ' ' + (l.sku || '') + ' ' + (l.category || '')).toLowerCase();
            if (hay.indexOf(textFilter) < 0) return false;
        }
        return true;
    }
    function reasonSelect(l) {
        if (!CAN_COUNT) return esc(l.reason ? REASONS[l.reason] : '');
        var h = '<select class="form-control input-sm sc-reason"><option value=""></option>';
        $.each(REASONS, function (k, v) { h += '<option value="' + k + '"' + (l.reason === k ? ' selected' : '') + '>' + esc(v) + '</option>'; });
        return h + '</select>';
    }
    function rowHtml(l, i) {
        var st = state(l);
        var cls = st === 'shortage' ? 'danger' : (st === 'surplus' ? 'success' : '');
        var diff = l.counted_qty == null ? '' : '<b class="' + (l.difference < 0 ? 'text-danger' : (l.difference > 0 ? 'text-success' : '')) + '">' + qty(l.difference) + '</b>';
        var h = '<tr data-id="' + l.id + '" class="' + cls + '">';
        h += '<td>' + i + '</td>';
        h += '<td dir="ltr">' + esc(l.sku) + '</td>';
        h += '<td>' + esc(l.name) + (l.unit ? ' <small class="text-muted">(' + esc(l.unit) + ')</small>' : '') + '</td>';
        h += '<td class="sc-sys">' + qty(l.system_qty) + '</td>';
        h += '<td>' + (CAN_COUNT
            ? '<input type="number" step="any" min="0" class="form-control input-sm sc-counted" value="' + (l.counted_qty == null ? '' : l.counted_qty) + '">'
            : qty(l.counted_qty)) + '</td>';
        h += '<td class="sc-sys">' + diff + '</td>';
        if (SEE_COST) {
            h += '<td class="sc-sys">' + money(l.unit_cost) + '</td>';
            h += '<td class="sc-sys">' + (l.counted_qty == null ? '' : money(l.difference_value)) + '</td>';
        }
        h += '<td>' + reasonSelect(l) + '</td>';
        h += '<td>' + (CAN_COUNT ? '<input type="text" class="form-control input-sm sc-note" maxlength="500" value="' + esc(l.note) + '">' : esc(l.note)) + '</td>';
        return h + '</tr>';
    }
    function render() {
        var rows = LINES.filter(visible);
        var html = '';
        rows.slice(0, shown).forEach(function (l, i) { html += rowHtml(l, i + 1); });
        $('#sc_table tbody').html(html);
        $('#sc_more').toggle(rows.length > shown);
        applyBlind();
    }
    function renderSummary(s) {
        SUMMARY = s || SUMMARY;
        $('#sc_summary [data-k]').each(function () {
            var k = $(this).data('k'), v = SUMMARY[k];
            $(this).text($(this).data('money') ? money(v) : (v == null ? '' : v));
        });
    }
    function applyBlind() {
        $('.sc-sys').toggle(!$('#sc_blind').is(':checked'));
    }
    function replaceLine(l) {
        if (byId[l.id]) {
            $.extend(byId[l.id], l);
        } else {
            byId[l.id] = l;
            LINES.unshift(l);
        }
        var $tr = $('#sc_table tr[data-id="' + l.id + '"]');
        if ($tr.length) {
            var $new = $(rowHtml(byId[l.id], $tr.children().first().text()));
            $tr.replaceWith($new);
            applyBlind();
            return $new;
        }
        return null;
    }

    // ---- autosave ----
    var pending = {}, timer = null, saving = false;
    function queue(id, field, value) {
        pending[id] = pending[id] || {};
        pending[id][field] = value;
        $('#sc_save_state').text(T.saving);
        clearTimeout(timer);
        timer = setTimeout(flush, 500);
    }
    function flush(done) {
        if (saving) { timer = setTimeout(flush, 300); return; }
        var batch = pending; pending = {};
        if ($.isEmptyObject(batch)) { if (done) done(); return; }
        saving = true;
        $.ajax({ method: 'POST', url: URLS.lines, data: { lines: batch }, dataType: 'json' })
            .done(function (r) {
                if (r.success) {
                    r.lines.forEach(function (l) {
                        if (pending[l.id]) return; // newer local changes are waiting to be saved
                        var focused = document.activeElement;
                        var keepFocus = focused && $(focused).closest('tr').data('id') == l.id;
                        var cls = keepFocus ? $(focused).attr('class') : null;
                        var $new = replaceLine(l);
                        if (keepFocus && $new) {
                            var sel = '.' + cls.split(' ').filter(function (c) { return c.indexOf('sc-') === 0; })[0];
                            var $f = $new.find(sel);
                            var len = ($f.val() || '').length;
                            $f.focus();
                            try { $f[0].setSelectionRange(len, len); } catch (e) {}
                        }
                    });
                    renderSummary(r.summary);
                    $('#sc_save_state').text(T.saved);
                } else {
                    toastr.error(r.msg);
                    $('#sc_save_state').text('');
                }
            })
            .always(function () { saving = false; if (done) done(); });
    }
    $(document).on('change', '.sc-counted', function () {
        queue($(this).closest('tr').data('id'), 'counted_qty', $(this).val());
    });
    $(document).on('keydown', '.sc-counted', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $(this).trigger('change');
            var $next = $(this).closest('tr').next().find('.sc-counted');
            if ($next.length) $next.focus().select();
        }
    });
    $(document).on('change', '.sc-reason', function () {
        queue($(this).closest('tr').data('id'), 'reason', $(this).val());
    });
    $(document).on('change', '.sc-note', function () {
        queue($(this).closest('tr').data('id'), 'note', $(this).val());
    });

    // ---- scanner: each scan adds 1 ----
    function addOne(l) {
        var current = byId[l.id].counted_qty == null ? 0 : Number(byId[l.id].counted_qty);
        byId[l.id].counted_qty = current + 1;
        if (!$('#sc_table tr[data-id="' + l.id + '"]').length) {
            filter = 'all'; textFilter = ''; $('#sc_text_filter').val('');
            $('#sc_filter button').removeClass('active').filter('[data-f=all]').addClass('active');
            render();
        }
        var $tr = replaceLine(byId[l.id]);
        if ($tr) {
            $tr.addClass('info');
            $tr[0].scrollIntoView({ block: 'center' });
            setTimeout(function () { $tr.removeClass('info'); }, 1200);
        }
        queue(l.id, 'counted_qty', String(byId[l.id].counted_qty));
    }
    function findLocal(code) {
        for (var i = 0; i < LINES.length; i++) {
            if ((LINES[i].skus || []).indexOf(code) >= 0) return LINES[i];
        }
        return null;
    }
    function fetchLine(data, cb) {
        $.ajax({ method: 'POST', url: URLS.scan, data: data, dataType: 'json' }).done(function (r) {
            if (!r.success) { toastr.error(r.msg); return; }
            if (!byId[r.line.id]) { byId[r.line.id] = r.line; LINES.unshift(r.line); render(); }
            renderSummary(r.summary);
            cb(byId[r.line.id]);
        });
    }
    $('#sc_scan').on('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        var code = $.trim($(this).val());
        $(this).val('');
        if (!code) return;
        var l = findLocal(code);
        if (l) { addOne(l); } else { fetchLine({ code: code }, addOne); }
    });

    // ---- add item outside the scope ----
    if ($('#sc_product_search').length) {
        $('#sc_product_search').autocomplete({
            source: function (request, response) {
                $.getJSON('/products/list', { location_id: {{ (int) $count->location_id }}, term: request.term }, response);
            },
            minLength: 2,
            select: function (event, ui) {
                $(this).val('');
                fetchLine({ variation_id: ui.item.variation_id }, function (l) {
                    var $tr = $('#sc_table tr[data-id="' + l.id + '"]');
                    if (!$tr.length) {
                        filter = 'all'; textFilter = ''; $('#sc_text_filter').val('');
                        $('#sc_filter button').removeClass('active').filter('[data-f=all]').addClass('active');
                        render();
                        $tr = $('#sc_table tr[data-id="' + l.id + '"]');
                    }
                    if ($tr.length) { $tr[0].scrollIntoView({ block: 'center' }); $tr.find('.sc-counted').focus(); }
                });
                return false;
            }
        }).autocomplete('instance')._renderItem = function (ul, item) {
            if (item.enable_stock != 1) return ul;
            var s = item.name + (item.type == 'variable' ? ' - ' + item.variation : '') + ' (' + item.sub_sku + ')';
            return $('<li>').append($('<div>').text(s)).appendTo(ul);
        };
    }

    // ---- filters ----
    $('#sc_filter').on('click', 'button', function () {
        $('#sc_filter button').removeClass('active');
        $(this).addClass('active');
        filter = $(this).data('f'); shown = PAGE; render();
    });
    var ft = null;
    $('#sc_text_filter').on('input', function () {
        clearTimeout(ft);
        var v = $(this).val();
        ft = setTimeout(function () { textFilter = $.trim(v).toLowerCase(); shown = PAGE; render(); }, 250);
    });
    $('#sc_more').on('click', function () { shown += PAGE; render(); });
    $('#sc_blind').on('change', applyBlind);

    // ---- approve / delete / cancel ----
    $('#sc_approve').on('click', function () {
        flush(function () {
            var text = T.approve_confirm;
            if (SUMMARY.counted < SUMMARY.items) {
                text += '\n\n' + T.uncounted_warning.replace(':count', SUMMARY.items - SUMMARY.counted);
            }
            swal({ title: LANG.sure, text: text, icon: 'warning', buttons: true }).then(function (ok) {
                if (!ok) return;
                $('#sc_approve').prop('disabled', true);
                $.ajax({ method: 'POST', url: URLS.approve, dataType: 'json' }).done(function (r) {
                    if (r.success) { toastr.success(r.msg); setTimeout(function () { location.reload(); }, 600); }
                    else { toastr.error(r.msg); $('#sc_approve').prop('disabled', false); }
                });
            });
        });
    });
    $('#sc_delete').on('click', function () {
        swal({ title: LANG.sure, text: T.delete_confirm, icon: 'warning', buttons: true, dangerMode: true }).then(function (ok) {
            if (!ok) return;
            $.ajax({ method: 'DELETE', url: URLS.destroy, dataType: 'json' }).done(function (r) {
                if (r.success) { location.href = URLS.index; } else { toastr.error(r.msg); }
            });
        });
    });
    $('#sc_cancel').on('click', function () {
        swal({ title: T.cancel_prompt, content: 'input', icon: 'warning', buttons: true, dangerMode: true }).then(function (reason) {
            if (reason === null || reason === false) return;
            if (!$.trim(reason)) { toastr.error(T.reason_required); return; }
            $.ajax({ method: 'POST', url: URLS.cancel, data: { reason: reason }, dataType: 'json' }).done(function (r) {
                if (r.success) { toastr.success(r.msg); setTimeout(function () { location.reload(); }, 600); }
                else { toastr.error(r.msg); }
            });
        });
    });

    window.addEventListener('beforeunload', function (e) {
        if (!$.isEmptyObject(pending) || saving) { e.preventDefault(); e.returnValue = ''; }
    });

    render();
    renderSummary();
})();
</script>
@endsection
