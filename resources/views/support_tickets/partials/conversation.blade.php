{{-- $ticket, $team: the page of the support team. The rest is done by public/js/support-live.js --}}
@php $prefix = $team ? 'superadmin.support-tickets.' : 'support.'; @endphp
<style>
    .support-messages { max-height: 55vh; min-height: 200px; overflow-y: auto; background: #f7f8fa; border-radius: 10px; padding: 14px; display: flex; flex-direction: column; gap: 10px; }
    .support-msg { max-width: 75%; background: #fff; border: 1px solid #e3e6ea; border-radius: 10px; padding: 8px 12px; align-self: flex-end; }
    .support-msg.is-own { background: #e7f1ff; border-color: #c9defc; align-self: flex-start; }
    .support-body { white-space: pre-wrap; overflow-wrap: anywhere; }
    .support-note { align-self: center; text-align: center; color: #6b7280; font-size: 12px; }
    .support-note small { display: block; }
    .support-file { display: block; margin-top: 6px; overflow-wrap: anywhere; }
    .support-file img { display: block; max-width: 100%; max-height: 220px; border-radius: 6px; margin-bottom: 4px; }
    @media (max-width: 600px) { .support-msg { max-width: 92%; } }
</style>
<div id="support-chat" data-ticket="{{ $ticket->id }}" data-url="{{ route($prefix.'show', $ticket->id) }}">
    <h4>@lang('support_tickets.conversation')</h4>
    <div class="support-messages">@include('support_tickets.partials.messages', ['messages' => $ticket->messages->sortBy('id'), 'team' => $team])</div>

    <form method="POST" action="{{ route($prefix.'reply', $ticket->id) }}" enctype="multipart/form-data" class="support-reply" style="margin-top: 14px;">
        @csrf
        @if (! $team && in_array($ticket->status, ['resolved', 'closed']))
            <p class="help-block">@lang('support_tickets.reply_opens')</p>
        @endif
        <div class="form-group">
            <textarea name="message" class="form-control" rows="3" maxlength="10000" dir="auto" placeholder="@lang('support_tickets.write_message')">{{ old('message') }}</textarea>
            <small class="text-muted">@lang('support_tickets.enter_sends')</small>
        </div>
        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
        <button class="btn btn-primary" type="submit"><i class="fa fa-paper-plane"></i> @lang('support_tickets.reply')</button>
        <label class="btn btn-default" style="margin: 0;">
            <i class="fa fa-paperclip"></i> @lang('support_tickets.add_attachment')
            <input type="file" name="attachments[]" multiple accept=".{{ implode(',.', \App\Services\SupportTicketService::FILE_TYPES) }}" style="display: none;">
        </label>
        <span class="support-files text-muted" dir="auto"></span>
    </form>
</div>
