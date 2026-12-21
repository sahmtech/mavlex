<span class="label {{ $ticket->status === 'open' ? 'label-success' : ($ticket->status === 'closed' ? 'label-default' : 'label-warning') }}">@lang('support_tickets.statuses.'.$ticket->status)</span>
