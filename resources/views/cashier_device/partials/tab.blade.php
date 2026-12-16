@component('components.widget', ['class' => 'box-primary', 'title' => __('cashier_devices.title')])
    @slot('tool')
        <div class="box-tools">
            <button type="button" id="cashier_device_add" data-url="{{ route('cashier-devices.store') }}"
                class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full pull-right tw-mb-2">
                <i class="fa fa-plus"></i> @lang('messages.add')
            </button>
        </div>
    @endslot
    <p class="text-muted">@lang('cashier_devices.help')</p>
    <div id="cashier_devices_list" data-url="{{ route('cashier-devices.index') }}"></div>
@endcomponent

<div class="modal fade" id="cashier_device_modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="cashier_device_form">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title"></h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="cashier_device_name">@lang('cashier_devices.name'):*</label>
                        <input type="text" name="name" id="cashier_device_name" class="form-control" maxlength="100" required placeholder="@lang('cashier_devices.name_hint')">
                    </div>
                    <div class="form-group">
                        <label for="cashier_device_location">@lang('cashier_devices.branch'):*</label>
                        {!! Form::select('location_id', $cashier_device_locations, null, ['class' => 'form-control', 'required', 'id' => 'cashier_device_location', 'placeholder' => __('cashier_devices.choose_branch')]) !!}
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('messages.save')</button>
                    <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
                </div>
            </form>
        </div>
    </div>
</div>
