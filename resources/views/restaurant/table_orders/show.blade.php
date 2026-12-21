@php
    $staff = $order->waiter ?? $order->creator;
    $names = $order->lines->pluck('name', 'uuid');
    $total = $order->status == 'cancelled'
        ? $order->lines->sum(fn ($line) => $line->quantity * $line->unit_price_inc_tax)
        : $order->total;
    // Every product followed by its add-ons
    $rows = $order->lines->whereNull('parent_line_id')
        ->flatMap(fn ($line) => collect([$line])->concat($order->lines->where('parent_line_id', $line->id)));
@endphp
<div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">@lang('table_orders.order_no'): {{ $order->order_no }} {!! $status !!}</h4>
        </div>
        <div class="modal-body">
            <div class="row">
                <div class="col-sm-6">
                    <p><b>@lang('business.location'):</b> {{ optional($location)->name }}</p>
                    <p><b>@lang('table_orders.table'):</b> {{ optional($order->table)->name }}</p>
                    <p><b>@lang('table_orders.source'):</b> @lang('table_orders.source_' . $order->source)</p>
                    <p><b>@lang('table_orders.staff'):</b> {{ $staff ? trim($staff->first_name . ' ' . $staff->last_name) : '-' }}</p>
                </div>
                <div class="col-sm-6">
                    <p><b>@lang('messages.date'):</b> {{ @format_datetime($order->created_at) }}</p>
                    @if ($order->closed_at)
                        <p><b>@lang('table_orders.closed_at'):</b> {{ @format_datetime($order->closed_at) }}</p>
                    @endif
                    @foreach ($invoices as $invoice_no => $invoice)
                        <p><b>@lang('sale.invoice_no'):</b> {{ $invoice_no }}
                            @if ($invoice)
                                <button type="button" class="btn btn-link btn-modal" style="padding:0 6px;" data-container=".view_modal"
                                    data-href="{{ action([\App\Http\Controllers\SellController::class, 'show'], [$invoice->id]) }}">@lang('table_orders.view_invoice')</button>
                                (@format_currency($invoice->final_total))
                            @else
                                <span class="text-danger">@lang('table_orders.invoice_not_received')</span>
                            @endif
                        </p>
                    @endforeach
                    @if ($order->notes)
                        <p><b>@lang('table_orders.notes'):</b> {{ $order->notes }}</p>
                    @endif
                    @if ($order->cancel_reason)
                        <p><b>@lang('table_orders.cancel_reason'):</b> {{ $order->cancel_reason }}</p>
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th>@lang('table_orders.item')</th>
                            <th>@lang('sale.qty')</th>
                            <th>@lang('table_orders.price')</th>
                            <th>@lang('sale.total')</th>
                            <th>@lang('sale.status')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $line)
                            <tr @if ($line->cancelled_at) class="text-muted" @endif>
                                <td>
                                    {{ $line->parent_line_id ? '+ ' : '' }}{{ $line->name }}{{ $line->variation_name ? ' - ' . $line->variation_name : '' }}
                                    @if ($line->note)<br><small>{{ $line->note }}</small>@endif
                                </td>
                                <td>{{ @num_format($line->quantity) }}</td>
                                <td>@format_currency($line->unit_price_inc_tax)</td>
                                <td>@format_currency($line->quantity * $line->unit_price_inc_tax)</td>
                                <td>
                                    @if ($line->cancelled_at)
                                        @lang('table_orders.line_cancelled')
                                    @elseif ($line->billed_at)
                                        @lang('table_orders.status_paid')
                                    @else
                                        @lang('table_orders.status_open')
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3">@lang('sale.total')</th>
                            <th colspan="2">@format_currency($total)</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <h4>@lang('table_orders.history')</h4>
            <table class="table table-condensed">
                @foreach ($logs as $log)
                    @php
                        $items = collect(json_decode($log->details, true)['lines'] ?? [])->map(fn ($uuid) => $names[$uuid] ?? null)->filter()->implode('، ');
                        $user = $users[$log->user_id] ?? null;
                    @endphp
                    <tr>
                        <td style="white-space:nowrap;">{{ \Carbon\Carbon::parse($log->created_at)->format('H:i:s') }}</td>
                        <td>@lang('table_orders.log_' . $log->action)</td>
                        <td>{{ $items }}</td>
                        <td>{{ $user ? trim($user->first_name . ' ' . $user->last_name) : '' }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
        <div class="modal-footer">
            <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
        </div>
    </div>
</div>
