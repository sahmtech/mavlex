@extends('layouts.app')
@section('title', __('support_tickets.create'))

@section('content')
    @can('superadmin')
        @include('superadmin::layouts.nav')
    @endcan

    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('support_tickets.create')</h1>
    </section>

    <section class="content">
        @include('superadmin::support_tickets.partials.tabs', ['active' => 'tickets'])

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <form method="POST" action="{{ route('superadmin.support-tickets.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>@lang('support_tickets.business')</label>
                            <select name="business_id" id="ticket_business" class="form-control" required>
                                <option value="">@lang('support_tickets.please_select')</option>
                                @foreach ($businesses as $business)
                                    <option value="{{ $business->id }}" {{ (string) old('business_id') === (string) $business->id ? 'selected' : '' }}>{{ $business->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>@lang('support_tickets.location')</label>
                            <select name="location_id" id="ticket_location" class="form-control">
                                <option value="">@lang('support_tickets.please_select')</option>
                                @foreach ($locations as $location)
                                    <option value="{{ $location->id }}" data-business="{{ $location->business_id }}" {{ (string) old('location_id') === (string) $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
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
                <div class="form-group">
                    <label>@lang('support_tickets.department')</label>
                    <select name="department_id" class="form-control">
                        <option value="">@lang('support_tickets.please_select')</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" {{ (string) old('department_id') === (string) $department->id ? 'selected' : '' }}>{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>@lang('support_tickets.message')</label>
                    <textarea name="message" class="form-control" rows="5" required>{{ old('message') }}</textarea>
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
                <button type="submit" class="btn btn-primary">@lang('support_tickets.create')</button>
            </form>
        </div>
    </section>
@endsection

@section('javascript')
<script>
    function filterTicketLocations() {
        var businessId = $('#ticket_business').val();
        $('#ticket_location option').each(function () {
            var option = $(this);
            if (!option.val()) {
                return;
            }
            option.prop('hidden', businessId !== '' && option.data('business') != businessId);
        });
        var selected = $('#ticket_location option:selected');
        if (selected.val() && selected.prop('hidden')) {
            $('#ticket_location').val('');
        }
    }
    $(document).on('change', '#ticket_business', filterTicketLocations);
    $(document).ready(filterTicketLocations);
</script>
@endsection
