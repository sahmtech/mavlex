@extends('layouts.app')
@section('title', __('support_tickets.create'))

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('support_tickets.create')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('support_tickets.customer_menu')</small>
        </h1>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <form method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="row">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label>@lang('support_tickets.subject')</label>
                            <input type="text" name="subject" value="{{ old('subject') }}" class="form-control" required maxlength="190">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>@lang('support_tickets.priority')</label>
                            <select name="priority" class="form-control">
                                @foreach (['low', 'medium', 'high'] as $priority)
                                    <option value="{{ $priority }}" {{ old('priority', 'medium') === $priority ? 'selected' : '' }}>@lang('support_tickets.priorities.'.$priority)</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>@lang('support_tickets.department')</label>
                            <select name="department_id" class="form-control">
                                <option value="">@lang('support_tickets.please_select')</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}" {{ (string) old('department_id') === (string) $department->id ? 'selected' : '' }}>{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>@lang('support_tickets.location')</label>
                            <select name="location_id" class="form-control">
                                <option value="">@lang('support_tickets.please_select')</option>
                                @foreach ($locations as $location)
                                    <option value="{{ $location->id }}" {{ (string) old('location_id') === (string) $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label>@lang('support_tickets.message')</label>
                    <textarea name="message" class="form-control" rows="5" required>{{ old('message') }}</textarea>
                </div>
                <div class="form-group">
                    <label>@lang('support_tickets.attachments')</label>
                    <p class="help-block">@lang('support_tickets.attachments_limit')</p>
                    <div id="attachment-list">
                        <div class="tw-flex tw-items-center tw-gap-2 tw-mb-2 attachment-row">
                            <input type="file" name="attachments[]" class="form-control" style="max-width: 320px;">
                            <button type="button" class="btn btn-danger btn-sm tw-shrink-0 remove-attachment" style="display:none">@lang('support_tickets.remove_attachment')</button>
                        </div>
                    </div>
                    <button type="button" class="btn btn-default btn-sm" id="add-attachment">@lang('support_tickets.add_attachment')</button>
                </div>
                @if ($errors->any())
                    <div class="alert alert-danger">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                <button type="submit" class="btn btn-primary">@lang('support_tickets.create')</button>
                <a href="{{ route('support.index') }}" class="btn btn-default">@lang('support_tickets.customer_menu')</a>
            </form>
        </div>
    </section>
@endsection

@section('javascript')
<script>
    (function () {
        var maxAttachments = 3;
        var removeLabel = @json(__('support_tickets.remove_attachment'));

        function rows() {
            return $('#attachment-list .attachment-row');
        }

        function refreshAttachmentControls() {
            var count = rows().length;
            $('#add-attachment').toggle(count < maxAttachments);
            rows().find('.remove-attachment').toggle(count > 1);
        }

        $('#add-attachment').on('click', function () {
            if (rows().length >= maxAttachments) {
                return;
            }
            $('#attachment-list').append(
                '<div class="tw-flex tw-items-center tw-gap-2 tw-mb-2 attachment-row">' +
                    '<input type="file" name="attachments[]" class="form-control" style="max-width: 320px;">' +
                    '<button type="button" class="btn btn-danger btn-sm tw-shrink-0 remove-attachment">' + removeLabel + '</button>' +
                '</div>'
            );
            refreshAttachmentControls();
        });

        $(document).on('click', '#attachment-list .remove-attachment', function () {
            $(this).closest('.attachment-row').remove();
            refreshAttachmentControls();
        });

        $('form[action="{{ route('support.store') }}"]').on('submit', function () {
            rows().each(function () {
                var input = $(this).find('input[type=file]')[0];
                if (!input.files || !input.files.length) {
                    $(this).remove();
                }
            });
        });
    })();
</script>
@endsection
