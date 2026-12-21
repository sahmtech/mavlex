@extends('layouts.app')
@section('title', __('support_tickets.customer_menu'))

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('support_tickets.customer_menu')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('support_tickets.customer_help')</small>
        </h1>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-3 tw-mb-4">
                <form method="GET" action="{{ route('support.index') }}" class="tw-flex tw-gap-2">
                    <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="@lang('support_tickets.search')" style="width: 240px;">
                    <button class="btn btn-default" type="submit">@lang('support_tickets.search')</button>
                </form>
                <a href="{{ route('support.create') }}" class="btn btn-primary">@lang('support_tickets.create')</a>
            </div>

            <div id="support-list">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>@lang('support_tickets.ticket')</th>
                            <th>@lang('support_tickets.opened_by')</th>
                            <th>@lang('support_tickets.subject')</th>
                            <th>@lang('support_tickets.department')</th>
                            <th>@lang('support_tickets.status')</th>
                            <th>@lang('support_tickets.priority')</th>
                            <th>@lang('support_tickets.last_reply')</th>
                            <th>@lang('support_tickets.actions')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tickets as $ticket)
                            <tr>
                                <td>{{ $ticket->ticket_no }}</td>
                                <td>{{ trim(($ticket->creator->first_name ?? '').' '.($ticket->creator->last_name ?? '')) ?: ($ticket->creator->username ?? __('support_tickets.none')) }}</td>
                                <td>{{ $ticket->subject }}
                                    @if ($unread->get($ticket->id))
                                        <span class="label label-danger">@lang('support_tickets.new_replies', ['count' => $unread->get($ticket->id)])</span>
                                    @endif
                                </td>
                                <td>{{ $ticket->department->name ?? __('support_tickets.unassigned') }}</td>
                                <td><span class="label {{ $ticket->status === 'open' ? 'label-success' : ($ticket->status === 'closed' ? 'label-default' : 'label-warning') }}">@lang('support_tickets.statuses.'.$ticket->status)</span></td>
                                <td><span class="label {{ $ticket->priority === 'high' ? 'label-danger' : ($ticket->priority === 'medium' ? 'label-warning' : 'label-default') }}">@lang('support_tickets.priorities.'.$ticket->priority)</span></td>
                                <td>{{ $ticket->last_reply_at ? $ticket->last_reply_at->format('Y-m-d H:i') : __('support_tickets.none') }}</td>
                                <td><a href="{{ route('support.show', $ticket->id) }}" class="btn btn-info btn-xs">@lang('support_tickets.view')</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center">@lang('support_tickets.no_tickets')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $tickets->links() }}
            </div>
        </div>
    </section>
@endsection
