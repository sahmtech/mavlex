@extends('layouts.app')

@section('title', __('accounting::lang.automatedMigration'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.automatedMigration')</h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="callout callout-info" style="margin-bottom: 12px">
                    <p style="margin:0">@lang('accounting::lang.auto_posting_intro')</p>
                </div>
            </div>
        </div>

        @if ($rules_count > 0 && $new_rules_count == 0)
            <div class="alert alert-warning">@lang('accounting::lang.auto_rules_old_style_notice')</div>
        @endif

        @if ($failures_count > 0)
            <div class="row">
                <div class="col-md-12">
                    @component('components.widget', ['class' => 'box-danger', 'title' => __('accounting::lang.auto_posting_failures', ['count' => $failures_count])])
                        @if ($can_edit)
                            @slot('tool')
                                <div class="box-tools">
                                    {!! Form::open(['route' => 'automated_migration_retry', 'method' => 'post', 'style' => 'display:inline']) !!}
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa fa-redo"></i> @lang('accounting::lang.auto_posting_retry')</button>
                                    {!! Form::close() !!}
                                </div>
                            @endslot
                        @endif
                        <table class="table table-condensed table-bordered">
                            <thead>
                                <tr>
                                    <th>@lang('messages.date')</th>
                                    <th>@lang('accounting::lang.operatio_type')</th>
                                    <th>@lang('accounting::lang.ref_no')</th>
                                    <th>@lang('accounting::lang.auto_posting_reason')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($failures as $failure)
                                    <tr>
                                        <td>{{ @format_datetime($failure->created_at) }}</td>
                                        <td>@lang('accounting::lang.autoMigration.' . $failure->source_type)</td>
                                        <td>{{ $failure->reference }}</td>
                                        <td>{{ $failure->message }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endcomponent
                </div>
            </div>
        @endif

        <div class="row">
            <div class="col-md-12">
                @component('components.widget', ['class' => 'box-solid'])
                    @slot('tool')
                        <div class="box-tools">
                            @if ($can_create)
                                <a class="btn btn-primary btn-sm btn-modal"
                                    data-href="{{ action('\Modules\Accounting\Http\Controllers\AutomatedMigrationController@create_deflute_auto_migration') }}"
                                    data-container="#create_defulat_account_modal">
                                    <i class="fas fa-download"></i> @lang('accounting::lang.import_default_auto_rules')</a>
                            @endif
                            @if ($can_edit && $new_rules_count > 0)
                                <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#repost_modal">
                                    <i class="fas fa-sync"></i> @lang('accounting::lang.auto_repost_title')</button>
                            @endif
                        </div>
                    @endslot

                    @if ($rules_count == 0)
                        <div style="text-align: center; padding: 20px">
                            <h3>@lang('accounting::lang.no_auto_migration')</h3>
                            <p>@lang('accounting::lang.import_default_auto_rules_help')</p>
                        </div>
                    @else
                        <div class="row" style="margin-bottom: 8px">
                            <div class="col-sm-4">
                                {!! Form::label('type_fillter', __('accounting::lang.operatio_type')) !!}
                                <select class="form-control" id="type_fillter">
                                    <option value="all">@lang('lang_v1.all')</option>
                                    @foreach (array_keys(\Modules\Accounting\Utils\AutoPostingEngine::RULE_NAMES) as $rule_type)
                                        <option value="{{ $rule_type }}">@lang('accounting::lang.autoMigration.' . $rule_type)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-4">
                                {!! Form::label('active_fillter', __('accounting::lang.migratio_status')) !!}
                                <select class="form-control" id="active_fillter">
                                    <option value="all">@lang('lang_v1.all')</option>
                                    <option value="1">@lang('accounting::lang.active')</option>
                                    <option value="0">@lang('accounting::lang.inactive')</option>
                                </select>
                            </div>
                        </div>

                        <table class="table table-bordered table-striped" id="auto_migration_table" style="width:100%">
                            <thead>
                                <tr>
                                    <th>@lang('accounting::lang.migration_name')</th>
                                    <th>@lang('accounting::lang.operatio_type')</th>
                                    <th>@lang('accounting::lang.payment_method')</th>
                                    <th>@lang('accounting::lang.autoMigration.business_location')</th>
                                    <th>@lang('accounting::lang.auto_rule_lines')</th>
                                    <th>@lang('accounting::lang.migratio_status')</th>
                                    <th>@lang('messages.action')</th>
                                </tr>
                            </thead>
                        </table>
                    @endif
                @endcomponent
            </div>
        </div>
    </section>

    <div class="modal fade" id="create_defulat_account_modal" tabindex="-1" role="dialog"></div>
    <div class="modal fade" id="view_rule_modal" tabindex="-1" role="dialog"></div>

    <div class="modal fade" id="repost_modal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                {!! Form::open(['route' => 'automated_migration_repost', 'method' => 'post', 'id' => 'repost_form']) !!}
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title"><i class="fas fa-sync"></i> @lang('accounting::lang.auto_repost_title')</h4>
                </div>
                <div class="modal-body">
                    <p>@lang('accounting::lang.auto_repost_help')</p>
                    <div class="row">
                        <div class="col-sm-6">
                            {!! Form::label('start_date', __('business.start_date') . ':*') !!}
                            {!! Form::text('start_date', @format_date($fy['start']), ['class' => 'form-control repost-date', 'required', 'readonly']) !!}
                        </div>
                        <div class="col-sm-6">
                            {!! Form::label('end_date', __('business.end_date') . ':*') !!}
                            {!! Form::text('end_date', @format_date('now'), ['class' => 'form-control repost-date', 'required', 'readonly']) !!}
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success" id="repost_submit">@lang('accounting::lang.auto_repost_title')</button>
                    <button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button>
                </div>
                {!! Form::close() !!}
            </div>
        </div>
    </div>
@stop

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            $('.repost-date').datepicker({
                autoclose: true,
                format: datepicker_date_format
            });
            $('#repost_form').on('submit', function() {
                $('#repost_submit').prop('disabled', true).text("@lang('accounting::lang.auto_repost_running')");
            });

            if ($('#auto_migration_table').length) {
                var auto_migration_table = $('#auto_migration_table').DataTable({
                    processing: true,
                    serverSide: true,
                    ordering: false,
                    pageLength: 50,
                    ajax: {
                        url: '{{ route('automated-migration.index') }}',
                        data: function(d) {
                            d.type_fillter = $('#type_fillter').val();
                            d.active_fillter = $('#active_fillter').val();
                        }
                    },
                    columns: [
                        { data: 'name', name: 'name' },
                        { data: 'type', name: 'type' },
                        { data: 'method', name: 'method' },
                        { data: 'branch', name: 'branch', searchable: false },
                        { data: 'lines', name: 'lines', searchable: false },
                        { data: 'active', name: 'active', searchable: false },
                        { data: 'action', name: 'action', searchable: false }
                    ]
                });

                $('#type_fillter, #active_fillter').on('change', function() {
                    auto_migration_table.ajax.reload();
                });
            }
        });
    </script>
@endsection
