@extends('layouts.app')
@section('title', __('support_tickets.departments_title'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">@lang('support_tickets.departments_title')
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('support_tickets.title')</small>
            </h1>
            <a href="{{ route('superadmin.support-tickets.assign') }}" class="btn btn-default"><i class="fa fa-user"></i> @lang('support_tickets.assigned_to')</a>
        </div>
    </section>

    <section class="content">
        @include('superadmin::support_tickets.partials.tabs', ['active' => 'departments'])

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <form method="POST" action="{{ route('superadmin.support-tickets.departments.store') }}" class="form-inline" style="margin-bottom: 16px;">
                @csrf
                <div class="form-group">
                    <label class="tw-block">@lang('support_tickets.department_name')</label>
                    <input type="text" name="name" class="form-control" required maxlength="100" value="{{ old('name') }}">
                </div>
                <button class="btn btn-default" type="submit">@lang('support_tickets.add_department')</button>
            </form>
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>@lang('support_tickets.department')</th>
                            <th>@lang('support_tickets.status')</th>
                            <th>@lang('support_tickets.actions')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($departments as $department)
                            <tr>
                                <td colspan="3" style="padding: 0;">
                                    <form method="POST" action="{{ route('superadmin.support-tickets.departments.update', $department->id) }}" class="tw-flex tw-flex-wrap tw-items-center tw-gap-2" style="padding: 8px;">
                                        @csrf
                                        <input type="text" name="name" value="{{ $department->name }}" class="form-control" style="max-width: 280px;" required>
                                        <select name="is_active" class="form-control" style="max-width: 160px;">
                                            <option value="1" {{ $department->is_active ? 'selected' : '' }}>@lang('support_tickets.active')</option>
                                            <option value="0" {{ ! $department->is_active ? 'selected' : '' }}>@lang('support_tickets.inactive')</option>
                                        </select>
                                        <button class="btn btn-info btn-sm" type="submit">@lang('support_tickets.update')</button>
                                        <button class="btn btn-danger btn-sm" type="submit" formaction="{{ route('superadmin.support-tickets.departments.destroy', $department->id) }}" onclick="return confirm(@json(__('support_tickets.confirm_delete')))">@lang('support_tickets.delete')</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
