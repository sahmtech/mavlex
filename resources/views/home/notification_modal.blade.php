@php
  $popupIds = collect($notifications)->filter(function ($notification) {
      return ! empty($notification->data['show_popup']);
  })->pluck('id')->values();
  $requiresAck = $popupIds->isNotEmpty();
@endphp
<div class="modal-dialog" role="document">
  <div class="modal-content">
    <div class="modal-header">
      @if (! $requiresAck)
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      @endif
      <h4 class="modal-title">@lang('lang_v1.system_notification')</h4>
    </div>
    <div class="modal-body">
      @foreach($notifications as $notification)
        @php
          $notification_data = $notification->data;
        @endphp
        <div class="row">
          <div class="col-md-12 mb-10"><h4 class="modal-title">{!! $notification_data['subject'] !!}</h4> <p class="text-muted">{{$notification->created_at->diffForHumans()}}</p></div>
          <div class="col-md-12">
            {!! $notification_data['msg'] !!}
          </div>
        </div>
        @if($loop->index > 0)
          <hr>
        @endif
      @endforeach
    </div>
    <div class="modal-footer">
      @if ($requiresAck)
        <button type="button" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="acknowledge-popup" data-ids="{{ $popupIds->implode(',') }}">@lang('superadmin::lang.acknowledged')</button>
      @else
        <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang( 'messages.close' )</button>
      @endif
    </div>
  </div><!-- /.modal-content -->
</div><!-- /.modal-dialog -->