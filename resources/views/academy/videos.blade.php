@extends('layouts.app')
@section('title', __('academy.videos'))

@section('content')
    <section class="content-header">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-3">
            <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black tw-m-0">@lang('academy.videos')
                <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('academy.subtitle')</small>
            </h1>
            <div class="tw-flex tw-gap-2">
                <a href="{{ route('academy.sections') }}" class="btn btn-default"><i class="fa fa-folder-open"></i> @lang('academy.sections')</a>
                <a href="{{ route('academy.videos.create', ['section_id' => $section_id]) }}" class="btn btn-primary"><i class="fa fa-plus"></i> @lang('academy.add_video')</a>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5">
            <form method="GET" class="form-inline" style="margin-bottom: 16px;">
                <label>@lang('academy.section')</label>
                <select name="section_id" class="form-control" onchange="this.form.submit()">
                    <option value="">@lang('academy.all_sections')</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" {{ $section_id == $section->id ? 'selected' : '' }}>{{ $section->name }}{{ $section->is_active ? '' : ' ('.__('academy.inactive').')' }}</option>
                    @endforeach
                </select>
            </form>

            @if ($videos->isEmpty())
                <div class="alert alert-info">@lang('academy.no_videos')</div>
            @else
                <div class="table-responsive">
                    <table class="table table-bordered" style="vertical-align: middle;">
                        <thead>
                            <tr>
                                <th style="width: 150px;">@lang('academy.video')</th>
                                <th>@lang('academy.video_title')</th>
                                <th>@lang('academy.section')</th>
                                <th style="width: 80px;">@lang('academy.sort_order')</th>
                                <th style="width: 90px;">@lang('academy.status')</th>
                                <th style="width: 190px;">@lang('academy.actions')</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($videos as $video)
                                <tr>
                                    <td>
                                        <a href="#" class="academy-preview" data-src="{{ $video->embedUrl() }}" data-title="{{ $video->title }}" style="display: block; position: relative;">
                                            @if ($video->thumbnail())
                                                <img src="{{ $video->thumbnail() }}" alt="" style="width: 140px; aspect-ratio: 16/9; object-fit: cover; border-radius: 6px;">
                                            @else
                                                <div style="width: 140px; aspect-ratio: 16/9; background: #1f2937; border-radius: 6px;"></div>
                                            @endif
                                            <i class="fa fa-play-circle" style="position: absolute; top: 50%; left: 70px; transform: translate(-50%, -50%); font-size: 32px; color: #fff; text-shadow: 0 0 6px rgba(0,0,0,.6);"></i>
                                        </a>
                                    </td>
                                    <td>
                                        <strong>{{ $video->title }}</strong>
                                        <span class="label {{ $video->provider == 'vimeo' ? 'label-info' : 'label-danger' }}">{{ $video->provider == 'vimeo' ? 'Vimeo' : 'YouTube' }}</span>
                                        @if ($video->description)
                                            <div class="text-muted small">{{ \Illuminate\Support\Str::limit($video->description, 140) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $video->section->name }}</td>
                                    <td>{{ $video->sort_order }}</td>
                                    <td>
                                        <span class="label {{ $video->is_active ? 'label-success' : 'label-default' }}">{{ $video->is_active ? __('academy.active') : __('academy.inactive') }}</span>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('academy.videos.destroy', $video->id) }}" style="display: inline;">
                                            @csrf
                                            <a href="{{ route('academy.videos.edit', $video->id) }}" class="btn btn-info btn-xs">@lang('academy.edit')</a>
                                            <button class="btn btn-danger btn-xs" type="submit" onclick="return confirm(@json(__('academy.confirm_delete')))">@lang('academy.delete')</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    <div class="modal fade" id="academy_preview_modal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title"></h4>
                </div>
                <div class="modal-body" style="padding: 0; background: #000;">
                    <div style="position: relative; padding-top: 56.25%;">
                        <iframe allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" style="position: absolute; inset: 0; width: 100%; height: 100%; border: 0;"></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('javascript')
    <script>
        $(function () {
            var modal = $('#academy_preview_modal');
            $(document).on('click', '.academy-preview', function (e) {
                e.preventDefault();
                modal.find('.modal-title').text($(this).data('title'));
                modal.find('iframe').attr('src', $(this).data('src'));
                modal.modal('show');
            });
            // Stops the video when the window closes
            modal.on('hidden.bs.modal', function () {
                modal.find('iframe').attr('src', 'about:blank');
            });
        });
    </script>
@endsection
