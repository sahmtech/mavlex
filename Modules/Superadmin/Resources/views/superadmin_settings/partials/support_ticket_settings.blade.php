<div class="pos-tab-content">
    <div class="row">
        <div class="col-xs-12">
            <h4>@lang('support_tickets.settings_title')</h4>
            <p class="help-block">@lang('support_tickets.settings_help')</p>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('support_ticket_email_enabled', 1, (int) $settings->get('support_ticket_email_enabled', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('support_tickets.send_notifications')
                </label>
            </div>
        </div>
    </div>

    <h4>@lang('support_tickets.to_superadmin')</h4>
    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('support_ticket_notify_superadmins', 1, (int) $settings->get('support_ticket_notify_superadmins', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('support_tickets.send_superadmins')
                </label>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('support_ticket_notify_custom', 1, (int) $settings->get('support_ticket_notify_custom', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('support_tickets.send_custom')
                </label>
            </div>
        </div>
    </div>
    <div class="row">
        <div class="col-sm-8">
            <div class="form-group">
                {!! Form::label('support_ticket_custom_emails', __('support_tickets.custom_emails')) !!}
                {!! Form::text('support_ticket_custom_emails', $settings->get('support_ticket_custom_emails', ''), ['class' => 'form-control', 'placeholder' => 'email1@example.com, email2@example.com']) !!}
            </div>
        </div>
    </div>
    <div class="row">
        @foreach (['support_ticket_superadmin_created' => 'event_created', 'support_ticket_superadmin_replied' => 'event_replied', 'support_ticket_superadmin_status' => 'event_status'] as $field => $label)
            <div class="col-sm-4">
                <div class="form-group">
                    <label>
                        {!! Form::checkbox($field, 1, (int) $settings->get($field, 0) === 1, ['class' => 'input-icheck']) !!}
                        @lang('support_tickets.'.$label)
                    </label>
                </div>
            </div>
        @endforeach
    </div>

    <h4>@lang('support_tickets.to_customer')</h4>
    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('support_ticket_notify_creator', 1, (int) $settings->get('support_ticket_notify_creator', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('support_tickets.send_creator')
                </label>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('support_ticket_notify_location', 1, (int) $settings->get('support_ticket_notify_location', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('support_tickets.send_location')
                </label>
            </div>
        </div>
    </div>
    <div class="row">
        @foreach (['support_ticket_customer_created' => 'event_created', 'support_ticket_customer_replied' => 'event_replied', 'support_ticket_customer_status' => 'event_status'] as $field => $label)
            <div class="col-sm-4">
                <div class="form-group">
                    <label>
                        {!! Form::checkbox($field, 1, (int) $settings->get($field, 0) === 1, ['class' => 'input-icheck']) !!}
                        @lang('support_tickets.'.$label)
                    </label>
                </div>
            </div>
        @endforeach
    </div>
</div>
