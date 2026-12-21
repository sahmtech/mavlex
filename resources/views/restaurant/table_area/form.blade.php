<div class="modal-dialog" role="document">
  <div class="modal-content">

    @if ($area->exists)
      {!! Form::open(['url' => action([\App\Http\Controllers\Restaurant\TableAreaController::class, 'update'], [$area->id]), 'method' => 'PUT', 'id' => 'area_form']) !!}
    @else
      {!! Form::open(['url' => action([\App\Http\Controllers\Restaurant\TableAreaController::class, 'store']), 'method' => 'post', 'id' => 'area_form']) !!}
    @endif

    <div class="modal-header">
      <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      <h4 class="modal-title">{{ $area->exists ? __('restaurant.edit_area') : __('restaurant.add_area') }}</h4>
    </div>

    <div class="modal-body">
      @php
        $default_location = $area->location_id ?: (count($business_locations) == 1 ? current(array_keys($business_locations->toArray())) : null);
      @endphp
      <div class="form-group">
        {!! Form::label('location_id', __('purchase.business_location').':*') !!}
        {!! Form::select('location_id', $business_locations, $default_location, ['class' => 'form-control select2', 'placeholder' => __('messages.please_select'), 'required', 'style' => 'width: 100%;']); !!}
      </div>

      <div class="form-group">
        {!! Form::label('name_ar', __('restaurant.area_name_ar').':*') !!}
        {!! Form::text('name_ar', $area->name_ar, ['class' => 'form-control', 'required', 'maxlength' => 100, 'dir' => 'rtl', 'placeholder' => __('restaurant.area_name_ar_placeholder')]); !!}
      </div>

      <div class="form-group">
        {!! Form::label('name_en', __('restaurant.area_name_en').':') !!}
        {!! Form::text('name_en', $area->name_en, ['class' => 'form-control', 'maxlength' => 100, 'dir' => 'ltr', 'placeholder' => 'Main hall']); !!}
      </div>
    </div>

    <div class="modal-footer">
      <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('messages.save')</button>
      <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
    </div>

    {!! Form::close() !!}

  </div>
</div>
