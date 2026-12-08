<div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">@lang('superadmin::lang.viewers') — {{ $log->subject }}</h4>
        </div>
        <div class="modal-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>@lang('user.name')</th>
                            <th>@lang('business.business_name')</th>
                            <th>@lang('superadmin::lang.viewed_at')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ trim((optional($row->user)->first_name ?? '').' '.(optional($row->user)->last_name ?? '')) ?: __('support_tickets.none') }}</td>
                                <td>{{ optional(optional($row->user)->business)->name ?: __('support_tickets.none') }}</td>
                                <td>{{ $row->viewed_at ? $row->viewed_at->format('Y-m-d H:i') : __('superadmin::lang.not_viewed') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center">@lang('superadmin::lang.no_recipients')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button>
        </div>
    </div>
</div>
