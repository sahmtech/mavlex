@extends('layouts.app')
@section('title', $ticket->ticket_no)

@php
    $person = function ($user) {
        if (! $user) {
            return __('support_tickets.none');
        }
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : $user->username;
    };
@endphp

@section('content')
    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-start tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">
                {{ $ticket->ticket_no }} - {{ $ticket->subject }}
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('support_tickets.opened_by') {{ $person($ticket->creator) }}</small>
            </h1>
            <div class="tw-flex tw-gap-2">
                <a href="{{ route('support.index') }}" class="btn btn-default">@lang('support_tickets.customer_menu')</a>
                @if ($ticket->status !== 'closed')
                    <form method="POST" action="{{ route('support.close', $ticket->id) }}" style="margin: 0;"
                        onsubmit="return confirm(@json(__('support_tickets.close_confirm')));">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="fa fa-check"></i> @lang('support_tickets.close_ticket')</button>
                    </form>
                @endif
                <button type="button" class="btn btn-default" id="copy-transcript" data-title="{{ $ticket->ticket_no.' - '.$ticket->subject }}">@lang('support_tickets.copy_transcript')</button>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <div class="row" style="margin-bottom: 18px;">
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.status')</div><span id="support-status">@include('support_tickets.partials.status')</span></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.priority')</div><span class="label {{ $ticket->priority === 'high' ? 'label-danger' : ($ticket->priority === 'medium' ? 'label-warning' : 'label-default') }}">@lang('support_tickets.priorities.'.$ticket->priority)</span></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.department')</div><strong>{{ $ticket->department->name ?? __('support_tickets.unassigned') }}</strong></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.last_reply')</div><strong>{{ $ticket->last_reply_at ? $ticket->last_reply_at->format('Y-m-d H:i') : __('support_tickets.none') }}</strong></div>
            </div>

            @include('support_tickets.partials.conversation', ['team' => false])
        </div>
    </section>
@endsection
