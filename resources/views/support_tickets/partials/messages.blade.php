{{-- $messages, $team: the page of the support team --}}
@foreach ($messages as $message)
    @php
        $name = $message->user ? (trim($message->user->first_name.' '.$message->user->last_name) ?: $message->user->username) : '';
        $time = optional($message->created_at)->format('Y-m-d H:i');
    @endphp
    @if ($message->is_note)
        <div class="support-note" data-id="{{ $message->id }}" data-name="{{ $name }}" data-time="{{ $time }}">
            <span class="support-body">{{ $message->body }}</span>
            <small>{{ $name }} <bdi dir="ltr">{{ $time }}</bdi></small>
        </div>
    @else
        <div class="support-msg {{ $message->is_staff ? 'is-staff' : '' }} {{ (bool) $message->is_staff === $team ? 'is-own' : '' }}"
            data-id="{{ $message->id }}" data-name="{{ $name }}" data-time="{{ $time }}">
            <div class="support-head">
                <strong>{{ $name }}</strong>
                @if ($message->is_staff)
                    <span class="label label-primary">@lang('support_tickets.support_team')</span>
                @endif
                <small class="text-muted"><bdi dir="ltr">{{ $time }}</bdi></small>
            </div>
            <div class="support-body" dir="auto">{{ $message->body }}</div>
            @foreach ($message->attachments as $attachment)
                @php $url = route($team ? 'superadmin.support-tickets.attachment' : 'support.attachment', $attachment->id); @endphp
                <a href="{{ $url }}" class="support-file">
                    @if (in_array(strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp']))
                        <img src="{{ $url }}" alt="{{ $attachment->original_name }}" loading="lazy">
                    @endif
                    <i class="fa fa-paperclip"></i> {{ $attachment->original_name }}
                </a>
            @endforeach
        </div>
    @endif
@endforeach
