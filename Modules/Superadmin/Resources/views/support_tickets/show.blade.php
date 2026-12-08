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
    $transcript = $ticket->ticket_no.' - '.$ticket->subject."\n".($ticket->business->name ?? '');
    foreach ($ticket->messages as $message) {
        $transcript .= "\n\n".optional($message->created_at)->format('Y-m-d H:i').' '.$person($message->user)."\n".$message->body;
    }
@endphp

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-start tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">
                {{ $ticket->ticket_no }} - {{ $ticket->subject }}
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">{{ $ticket->business->name ?? '' }}</small>
            </h1>
            <button type="button" class="btn btn-default" id="copy-transcript">@lang('support_tickets.copy_transcript')</button>
        </div>
    </section>

    <section class="content">
        @include('superadmin::support_tickets.partials.tabs', ['active' => 'tickets'])

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <div class="row" style="margin-bottom: 18px;">
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.status')</div><span class="label {{ $ticket->status === 'open' ? 'label-success' : ($ticket->status === 'closed' ? 'label-default' : 'label-warning') }}">@lang('support_tickets.statuses.'.$ticket->status)</span></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.priority')</div><span class="label {{ $ticket->priority === 'high' ? 'label-danger' : ($ticket->priority === 'medium' ? 'label-warning' : 'label-default') }}">@lang('support_tickets.priorities.'.$ticket->priority)</span></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.assigned_to')</div><strong>{{ $person($ticket->assignee) }}</strong></div>
                <div class="col-sm-3"><div class="text-muted">@lang('support_tickets.last_reply')</div><strong>{{ $ticket->last_reply_at ? $ticket->last_reply_at->format('Y-m-d H:i') : __('support_tickets.none') }}</strong></div>
            </div>

            <form method="POST" action="{{ route('superadmin.support-tickets.status', $ticket->id) }}" class="form-inline" style="margin-bottom: 16px;">
                @csrf
                <div class="form-group">
                    <label class="tw-block">@lang('support_tickets.update_status')</label>
                    <select name="status" class="form-control">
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

            <h4>@lang('support_tickets.conversation')</h4>
            @foreach ($ticket->messages as $message)
                <div style="border-top: 1px solid #eee; padding: 12px 0;">
                    <strong>{{ $person($message->user) }}</strong>
                    <span class="text-muted">{{ optional($message->created_at)->format('Y-m-d H:i') }}</span>
                    <div style="white-space: pre-wrap; overflow-wrap: anywhere; margin-top: 6px;">{{ $message->body }}</div>
                    @foreach ($message->attachments as $attachment)
                        <div><a href="{{ route('superadmin.support-tickets.attachment', $attachment->id) }}"><i class="fa fa-paperclip"></i> {{ $attachment->original_name }}</a></div>
                    @endforeach
                </div>
            @endforeach

            <form method="POST" action="{{ route('superadmin.support-tickets.reply', $ticket->id) }}" enctype="multipart/form-data" style="margin-top: 18px;">
                @csrf
                <div class="form-group">
                    <label>@lang('support_tickets.message')</label>
                    <textarea name="message" class="form-control" rows="4" required>{{ old('message') }}</textarea>
                </div>
                <div class="form-group">
                    <label>@lang('support_tickets.attachments')</label>
                    <input type="file" name="attachments[]" class="form-control" multiple>
                </div>
                @if ($errors->any())
                    <div class="alert alert-danger">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                <button class="btn btn-primary" type="submit">@lang('support_tickets.reply')</button>
            </form>
        </div>
    </section>
@endsection

@section('javascript')
<script>
    $('#copy-transcript').on('click', function () {
        var text = @json($transcript);
        var done = function () {
            toastr.success(@json(__('support_tickets.copied')));
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done);
            return;
        }
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        document.execCommand('copy');
        document.body.removeChild(area);
        done();
    });
</script>
@endsection
