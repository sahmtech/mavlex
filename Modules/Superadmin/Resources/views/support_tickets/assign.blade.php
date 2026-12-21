@extends('layouts.app')
@section('title', __('support_tickets.assign'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('support_tickets.departments_title')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('support_tickets.title')</small>
        </h1>
    </section>

    <section class="content">
        @include('superadmin::support_tickets.partials.tabs', ['active' => 'assign'])

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5" style="margin-bottom: 16px;">
            <h4>@lang('support_tickets.agents')</h4>
            <p class="help-block">@lang('support_tickets.agents_help')</p>
            <form method="POST" action="{{ route('superadmin.support-tickets.agents.save') }}">
                @csrf
                <div class="form-group">
                    <select name="agents[]" class="form-control select2" multiple style="width: 100%;">
                        @foreach ($candidates as $user)
                            <option value="{{ $user->id }}" {{ in_array($user->id, $agents) ? 'selected' : '' }}>{{ $user->username }} - {{ trim($user->first_name.' '.$user->last_name) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">@lang('support_tickets.save')</button>
            </form>
        </div>

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <form method="POST" action="{{ route('superadmin.support-tickets.assign.save') }}">
                @csrf
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>@lang('support_tickets.department')</th>
                                <th>@lang('support_tickets.assigned_to')</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($departments as $department)
                                <tr>
                                    <td>{{ $department->name }}</td>
                                    <td>
                                        <select name="assignees[{{ $department->id }}]" class="form-control">
                                            <option value="">@lang('support_tickets.please_select')</option>
                                            @foreach ($users as $user)
                                                @php
                                                    $full = trim(($user->surname ?? '').' '.($user->first_name ?? '').' '.($user->last_name ?? ''));
                                                @endphp
                                                <option value="{{ $user->id }}" {{ (int) optional($department->assignee)->user_id === (int) $user->id ? 'selected' : '' }}>
                                                    {{ $user->username }} - {{ $full !== '' ? $full : $user->username }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-primary" type="submit">@lang('support_tickets.save')</button>
            </form>
        </div>
    </section>
@endsection
