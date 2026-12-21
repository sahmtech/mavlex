@extends('layouts.app')
@section('title', $ticket->ticket_no)

@php
    $person = function ($user) {
        if (! $user) {
            return __('support_tickets.none');
        }
        $name = trim(($user->surname ?? '').' '.($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : $user->username;
    };
@endphp

@section('content')
    @can('superadmin')
        @include('superadmin::layouts.nav')
    @endcan

    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-start tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">
                {{ $ticket->ticket_no }} - {{ $ticket->subject }}
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">{{ $ticket->business->name ?? '' }}</small>
            </h1>
            <button type="button" class="btn btn-default" id="copy-transcript" data-title="{{ $ticket->ticket_no.' - '.$ticket->subject."\n".($ticket->business->name ?? '') }}">@lang('support_tickets.copy_transcript')</button>
        </div>
    </section>

    <section class="content">
        @include('superadmin::support_tickets.partials.tabs', ['active' => 'tickets'])

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <div class="row" style="margin-bottom: 18px;">
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.status')</div><span id="support-status">@include('support_tickets.partials.status')</span></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.priority')</div><span class="label {{ $ticket->priority === 'high' ? 'label-danger' : ($ticket->priority === 'medium' ? 'label-warning' : 'label-default') }}">@lang('support_tickets.priorities.'.$ticket->priority)</span></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.assigned_to')</div><strong>{{ $person($ticket->assignee) }}</strong></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.last_reply')</div><strong>{{ $ticket->last_reply_at ? $ticket->last_reply_at->format('Y-m-d H:i') : __('support_tickets.none') }}</strong></div>
            </div>

            @if ($ticket->context)
                <div class="well well-sm" dir="auto">
                    <strong>@lang('support_tickets.device')</strong>
                    @foreach ($ticket->context as $key => $value)
                        <span class="label label-default">@lang('support_tickets.context.'.$key): {{ $value }}</span>
                    @endforeach
                </div>
            @endif

            <div class="tw-flex tw-flex-wrap tw-items-center" style="gap: 8px; margin-bottom: 16px;">
                @foreach (['resolved' => ['btn-success', 'fa-check', 'mark_resolved'], 'closed' => ['btn-default', 'fa-lock', 'close_ticket']] as $value => [$class, $icon, $label])
                    @if ($ticket->status !== $value)
                        <form method="POST" action="{{ route('superadmin.support-tickets.status', $ticket->id) }}" style="margin: 0;">
                            @csrf
                            <input type="hidden" name="status" value="{{ $value }}">
                            <button type="submit" class="btn {{ $class }}"><i class="fa {{ $icon }}"></i> @lang('support_tickets.'.$label)</button>
                        </form>
                    @endif
                @endforeach
                @if ($ticket->status !== 'resolved')
                    <small class="text-muted">@lang('support_tickets.resolved_help')</small>
                @endif
            </div>

            <div class="tw-flex tw-flex-wrap" style="gap: 24px;">
            <form method="POST" action="{{ route('superadmin.support-tickets.status', $ticket->id) }}" class="form-inline" style="margin-bottom: 16px;">
                @csrf
                <div class="form-group">
                    <label class="tw-block">@lang('support_tickets.update_status')</label>
                    <select name="status" id="support-status-select" class="form-control">
                        @foreach (['open', 'in_progress', 'resolved', 'closed'] as $status)
                            <option value="{{ $status }}" {{ $ticket->status === $status ? 'selected' : '' }}>@lang('support_tickets.statuses.'.$status)</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-default" type="submit">@lang('support_tickets.update_status')</button>
            </form>

            <form method="POST" action="{{ route('superadmin.support-tickets.department', $ticket->id) }}" class="form-inline" style="margin-bottom: 20px;">
                @csrf
                <div class="form-group">
                    <label class="tw-block">@lang('support_tickets.department')</label>
                    <select name="department_id" class="form-control">
                        <option value="">@lang('support_tickets.please_select')</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" {{ (int) $ticket->department_id === (int) $department->id ? 'selected' : '' }}>{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-default" type="submit">@lang('support_tickets.update_department')</button>
            </form>

            </div>

            @include('support_tickets.partials.conversation', ['team' => true])
        </div>
    </section>
@endsection
