<div class="pos-tab-content">
    <div class="row">
        <div class="col-xs-12">
            <h4>@lang('turnstile.title')</h4>
            <p class="help-block">@lang('turnstile.help')</p>
        </div>
    </div>
    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('enable_turnstile', 1, (int) $settings->get('enable_turnstile', 0) === 1, ['class' => 'input-icheck']) !!}
                    @lang('turnstile.enable')
                </label>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group {{ $errors->has('turnstile_site_key') ? 'has-error' : '' }}">
                {!! Form::label('turnstile_site_key', __('turnstile.site_key') . ':') !!}
                {!! Form::text('turnstile_site_key', $settings->get('turnstile_site_key'), ['class' => 'form-control', 'placeholder' => __('turnstile.site_key_placeholder')]) !!}
                @if($errors->has('turnstile_site_key'))
                    <span class="help-block">{{ $errors->first('turnstile_site_key') }}</span>
                @endif
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('turnstile_secret_key', __('turnstile.secret_key') . ':') !!}
                {!! Form::text('turnstile_secret_key', $settings->get('turnstile_secret_key'), ['class' => 'form-control', 'placeholder' => __('turnstile.secret_key_placeholder')]) !!}
            </div>
        </div>
    </div>
</div>
