@extends('layouts.app')
@section('title', __('sidebar_menu.title'))

@section('css')
<style>
    .menu-list { list-style: none; margin: 0; padding: 0; max-width: 760px; }
    .menu-children { margin: 6px 0 10px; padding-inline-start: 40px; }
    .menu-row { display: flex; align-items: center; gap: 8px; padding: 8px 12px; margin-bottom: 6px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; }
    .menu-handle { cursor: move; color: #9ca3af; padding: 0 4px; }
    .menu-icon svg { width: 20px; height: 20px; }
    .menu-title { flex: 1; font-weight: 600; }
    .menu-children .menu-title { font-weight: 400; }
    .menu-visible { margin: 0; font-weight: 400; white-space: nowrap; cursor: pointer; }
    .menu-item.is-hidden > .menu-row { background: #f9fafb; }
    .menu-item.is-hidden > .menu-row .menu-title, .menu-item.is-hidden > .menu-row .menu-icon { opacity: .45; }
    .menu-placeholder { height: 42px; margin-bottom: 6px; border: 1px dashed #9ca3af; border-radius: 8px; }
</style>
@endsection

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sidebar_menu.title')</h1>
</section>

<section class="content">
    {!! Form::open(['url' => route('sidebar-menu.reset'), 'method' => 'post', 'id' => 'sidebar_menu_reset']) !!}
    {!! Form::close() !!}

    {!! Form::open(['url' => route('sidebar-menu.update'), 'method' => 'post', 'id' => 'sidebar_menu_form']) !!}
    @component('components.widget', ['class' => 'box-primary'])
        <p class="help-block">@lang('sidebar_menu.help')</p>
        <p class="help-block">@lang('sidebar_menu.permissions_note')</p>
        <ul class="menu-list" id="sidebar_menu_items">
            @foreach ($items as $item)
                @include('sidebar_menu.item', ['item' => $item])
            @endforeach
        </ul>
        <br>
        <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('messages.save')</button>
        <button type="button" id="sidebar_menu_reset_btn" class="tw-dw-btn tw-dw-btn-outline">@lang('sidebar_menu.reset')</button>
    @endcomponent
    {!! Form::close() !!}
</section>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function() {
        $('.menu-list').each(function() {
            $(this).sortable({
                items: '> .menu-item',
                handle: '> .menu-row > .menu-handle',
                axis: 'y',
                placeholder: 'menu-placeholder'
            });
        });

        $('.menu-move').on('click', function() {
            var item = $(this).closest('.menu-item');
            if ($(this).data('move') == 'up') {
                item.prev('.menu-item').before(item);
            } else {
                item.next('.menu-item').after(item);
            }
            this.focus();
        });

        $('.menu-toggle').on('click', function() {
            $(this).closest('.menu-item').children('.menu-children').slideToggle(150);
            $(this).find('i').toggleClass('fa-angle-down fa-angle-up');
        });

        $('.menu-visible input').on('change', function() {
            $(this).closest('.menu-item').toggleClass('is-hidden', !this.checked);
        });

        $('#sidebar_menu_reset_btn').on('click', function() {
            swal({
                title: LANG.sure,
                text: @json(__('sidebar_menu.reset_confirm')),
                icon: 'warning',
                buttons: true
            }).then(function(confirmed) {
                if (confirmed) {
                    $('#sidebar_menu_reset').submit();
                }
            });
        });
    });
</script>
@endsection
