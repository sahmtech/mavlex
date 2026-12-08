<div class="modal-dialog" role="document">
    <div class="modal-content">
        {!! Form::open(['url' => action([\App\Http\Controllers\StockCountController::class, 'store']), 'method' => 'post', 'id' => 'stock_count_create_form']) !!}
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">@lang('stock_count.new_count')</h4>
        </div>
        <div class="modal-body">
            <div class="row">
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('location_id', __('purchase.business_location') . ':*') !!}
                        {!! Form::select('location_id', $business_locations, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('messages.please_select'), 'required']) !!}
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('count_date', __('stock_count.count_date') . ':*') !!}
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-calendar"></i></span>
                            {!! Form::text('count_date', @format_datetime('now'), ['class' => 'form-control', 'id' => 'count_date', 'readonly', 'required']) !!}
                        </div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('scope_type', __('stock_count.scope') . ':*') !!}
                        {!! Form::select('scope_type', $scopes, 'all', ['class' => 'form-control', 'id' => 'scope_type', 'required']) !!}
                    </div>
                </div>
                <div class="col-sm-6 scope-category">
                    <div class="form-group">
                        {!! Form::label('scope_category', __('product.category') . ':*') !!}
                        {!! Form::select('scope_id', $categories, null, ['class' => 'form-control select2', 'id' => 'scope_category', 'style' => 'width:100%', 'placeholder' => __('messages.please_select')]) !!}
                    </div>
                </div>
                <div class="col-sm-6 scope-brand">
                    <div class="form-group">
                        {!! Form::label('scope_brand', __('product.brand') . ':*') !!}
                        {!! Form::select('scope_id', $brands, null, ['class' => 'form-control select2', 'id' => 'scope_brand', 'style' => 'width:100%', 'placeholder' => __('messages.please_select')]) !!}
                    </div>
                </div>
                <div class="col-sm-12 scope-manual-help">
                    <p class="help-block"><i class="fa fa-info-circle"></i> @lang('stock_count.scope_manual_help')</p>
                </div>
                <div class="col-sm-12">
                    <div class="form-group">
                        {!! Form::label('notes', __('stock_count.notes') . ':') !!}
                        {!! Form::textarea('notes', null, ['class' => 'form-control', 'rows' => 2]) !!}
                    </div>
                </div>
                <div class="col-sm-12">
                    <p class="help-block"><i class="fa fa-info-circle"></i> @lang('stock_count.create_help')</p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('stock_count.start_count')</button>
            <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
        </div>
        {!! Form::close() !!}
    </div>
</div>
<script>
    // Only the visible scope select is sent
    $('#stock_count_create_form').on('submit', function () {
        var t = $('#scope_type').val();
        $('#scope_category').prop('disabled', t !== 'category');
        $('#scope_brand').prop('disabled', t !== 'brand');
        $(this).find('button[type=submit]').prop('disabled', true);
    });
</script>
