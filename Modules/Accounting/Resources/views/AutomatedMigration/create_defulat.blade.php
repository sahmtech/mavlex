<div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                    aria-hidden="true">&times;</span></button>
            <h4 class="modal-title"><i class="fas fa-download"></i> @lang('accounting::lang.import_default_auto_rules')</h4>
        </div>
        {!! Form::open([
            'url' => action('\Modules\Accounting\Http\Controllers\AutomatedMigrationController@store_deflute_auto_migration'),
            'method' => 'post',
            'id' => 'import_default_rules_form',
        ]) !!}
        <div class="modal-body">
            <p>@lang('accounting::lang.import_default_auto_rules_help')</p>
            <ul>
                <li>@lang('accounting::lang.import_default_auto_rules_point1')</li>
                <li>@lang('accounting::lang.import_default_auto_rules_point2')</li>
                <li>@lang('accounting::lang.import_default_auto_rules_point3')</li>
                <li>@lang('accounting::lang.import_default_auto_rules_point4')</li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="submit" class="btn btn-primary">@lang('accounting::lang.import_default_auto_rules')</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button>
        </div>
        {!! Form::close() !!}
    </div>
</div>
