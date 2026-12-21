@extends('layouts.app')
@section('title', $video->exists ? __('academy.edit_video') : __('academy.add_video'))

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">{{ $video->exists ? __('academy.edit_video') : __('academy.add_video') }}
            <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('academy.title')</small>
        </h1>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5" style="max-width: 760px;">
            @if ($errors->any())
                <div class="alert alert-danger">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ $video->exists ? route('academy.videos.update', $video->id) : route('academy.videos.store') }}">
                @csrf
                <div class="form-group">
                    <label>@lang('academy.section') *</label>
                    <select name="section_id" class="form-control" required>
                        @foreach ($sections as $section)
                            <option value="{{ $section->id }}" {{ old('section_id', $video->section_id) == $section->id ? 'selected' : '' }}>{{ $section->name }}{{ $section->is_active ? '' : ' ('.__('academy.inactive').')' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>@lang('academy.url') *</label>
                    <input type="text" name="url" class="form-control" dir="ltr" required maxlength="500" value="{{ old('url', $video->url) }}" placeholder="https://www.youtube.com/watch?v=...">
                    <p class="help-block">@lang('academy.url_help')</p>
                </div>
                <div class="form-group">
                    <label>@lang('academy.video_title')</label>
                    <input type="text" name="title" class="form-control" maxlength="200" value="{{ old('title', $video->title) }}">
                    <p class="help-block">@lang('academy.title_help')</p>
                </div>
                <div class="form-group">
                    <label>@lang('academy.description')</label>
                    <textarea name="description" class="form-control" rows="3" maxlength="2000">{{ old('description', $video->description) }}</textarea>
                </div>
                <div class="tw-flex tw-flex-wrap tw-gap-4">
                    <div class="form-group">
                        <label>@lang('academy.sort_order')</label>
                        <input type="number" name="sort_order" class="form-control" min="0" value="{{ old('sort_order', $video->sort_order) }}" style="width: 120px;">
                        <p class="help-block">@lang('academy.sort_help')</p>
                    </div>
                    <div class="form-group">
                        <label>@lang('academy.status')</label>
                        <select name="is_active" class="form-control">
                            <option value="1" {{ old('is_active', $video->is_active ? 1 : 0) == 1 ? 'selected' : '' }}>@lang('academy.active')</option>
                            <option value="0" {{ old('is_active', $video->is_active ? 1 : 0) == 0 ? 'selected' : '' }}>@lang('academy.inactive')</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> @lang('academy.save')</button>
                <a href="{{ route('academy.videos', ['section_id' => $video->section_id]) }}" class="btn btn-default">@lang('academy.cancel')</a>
            </form>
        </div>
    </section>
@endsection
