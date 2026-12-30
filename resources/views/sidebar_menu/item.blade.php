<li class="menu-item {{ $item['hidden'] ? 'is-hidden' : '' }}">
    <div class="menu-row">
        <span class="menu-handle" title="@lang('sidebar_menu.drag')"><i class="fas fa-grip-vertical"></i></span>
        <button type="button" class="btn btn-default btn-xs menu-move" data-move="up" aria-label="@lang('sidebar_menu.move_up')"><i class="fas fa-chevron-up"></i></button>
        <button type="button" class="btn btn-default btn-xs menu-move" data-move="down" aria-label="@lang('sidebar_menu.move_down')"><i class="fas fa-chevron-down"></i></button>
        @if (strpos($item['icon'], '<svg') !== false)
            <span class="menu-icon">{!! $item['icon'] !!}</span>
        @elseif ($item['icon'] !== '')
            <span class="menu-icon"><i class="{{ $item['icon'] }}"></i></span>
        @endif
        <span class="menu-title">{{ $item['title'] }}</span>
        @if (! empty($item['children']))
            <button type="button" class="btn btn-link btn-xs menu-toggle">@lang('sidebar_menu.pages') ({{ count($item['children']) }}) <i class="fas fa-angle-down"></i></button>
        @endif
        <label class="menu-visible" @if ($item['locked']) title="@lang('sidebar_menu.locked')" @endif>
            <input type="checkbox" name="visible[]" value="{{ $item['key'] }}" @checked(! $item['hidden']) @disabled($item['locked'])>
            @if ($item['locked']) <i class="fas fa-lock"></i> @endif
            @lang('sidebar_menu.show')
        </label>
        <input type="hidden" name="order[]" value="{{ $item['key'] }}">
    </div>
    @if (! empty($item['children']))
        <ul class="menu-list menu-children" style="display: none;">
            @foreach ($item['children'] as $child)
                @include('sidebar_menu.item', ['item' => $child])
            @endforeach
        </ul>
    @endif
</li>
