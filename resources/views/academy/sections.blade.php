@extends('layouts.app')
@section('title', __('academy.sections'))

@section('content')
    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">@lang('academy.sections')
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('academy.subtitle')</small>
            </h1>
            <a href="{{ route('academy.videos') }}" class="btn btn-default"><i class="fa fa-film"></i> @lang('academy.videos')</a>
        </div>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <form method="POST" action="{{ route('academy.sections.store') }}" class="tw-flex tw-flex-wrap tw-items-end tw-gap-3" style="margin-bottom: 16px;">
                @csrf
                <div>
                    <label class="tw-block">@lang('academy.name')</label>
                    <input type="text" name="name" class="form-control" required maxlength="150" value="{{ old('name') }}" style="min-width: 260px;">
                </div>
                <div>
                    <label class="tw-block">@lang('academy.sort_order')</label>
                    <input type="number" name="sort_order" class="form-control" min="0" value="{{ old('sort_order', 0) }}" style="width: 100px;" title="@lang('academy.sort_help')">
                </div>
                <input type="hidden" name="is_active" value="1">
                <button class="btn btn-primary" type="submit"><i class="fa fa-plus"></i> @lang('academy.add_section')</button>
            </form>
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif
            <p class="text-muted"><i class="fa fa-info-circle"></i> @lang('academy.hidden_note')</p>

            @if ($sections->isEmpty())
                <div class="alert alert-info">@lang('academy.no_sections')</div>
            @else
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>@lang('academy.section')</th>
                                <th style="width: 140px;">@lang('academy.videos_count')</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sections as $section)
                                <tr>
                                    <td style="padding: 0;">
                                        <form method="POST" action="{{ route('academy.sections.update', $section->id) }}" class="tw-flex tw-flex-wrap tw-items-center tw-gap-2" style="padding: 8px;">
                                            @csrf
                                            <input type="text" name="name" value="{{ $section->name }}" class="form-control" style="max-width: 280px;" required maxlength="150">
                                            <input type="number" name="sort_order" value="{{ $section->sort_order }}" class="form-control" min="0" style="width: 90px;" title="@lang('academy.sort_order') - @lang('academy.sort_help')">
                                            <select name="is_active" class="form-control" style="max-width: 120px;">
                                                <option value="1" {{ $section->is_active ? 'selected' : '' }}>@lang('academy.active')</option>
                                                <option value="0" {{ ! $section->is_active ? 'selected' : '' }}>@lang('academy.inactive')</option>
                                            </select>
                                            <button class="btn btn-info btn-sm" type="submit">@lang('academy.update')</button>
                                            <a href="{{ route('academy.videos.create', ['section_id' => $section->id]) }}" class="btn btn-success btn-sm"><i class="fa fa-plus"></i> @lang('academy.add_video')</a>
                                            @if ($section->videos_count == 0)
                                                <button class="btn btn-danger btn-sm" type="submit" formaction="{{ route('academy.sections.destroy', $section->id) }}" onclick="return confirm(@json(__('academy.confirm_delete')))">@lang('academy.delete')</button>
                                            @endif
                                        </form>
                                    </td>
                                    <td style="vertical-align: middle;">
                                        <a href="{{ route('academy.videos', ['section_id' => $section->id]) }}">{{ $section->videos_count }} <i class="fa fa-film"></i></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
