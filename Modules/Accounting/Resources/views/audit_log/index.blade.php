@extends('layouts.app')
@section('title', __('accounting::lang.audit_log'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.audit_log')</h1>
    </section>

    <section class="content">
        @component('components.filters', ['title' => __('report.filters')])
            <div class="col-md-3">
                <div class="form-group">
                    {!! Form::label('audit_date_range', __('report.date_range') . ':') !!}
                    {!! Form::text('audit_date_range', null, ['placeholder' => __('lang_v1.select_a_date_range'), 'class' => 'form-control', 'readonly']) !!}
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    {!! Form::label('audit_action', __('accounting::lang.audit_action') . ':') !!}
                    {!! Form::select('audit_action', $actions, null, ['class' => 'form-control select2 audit_filter', 'style' => 'width:100%', 'placeholder' => __('lang_v1.all')]) !!}
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    {!! Form::label('audit_entity', __('accounting::lang.audit_entity') . ':') !!}
                    {!! Form::select('audit_entity', $entities, null, ['class' => 'form-control select2 audit_filter', 'style' => 'width:100%', 'placeholder' => __('lang_v1.all')]) !!}
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    {!! Form::label('audit_user', __('report.user') . ':') !!}
                    {!! Form::select('audit_user', $users, null, ['class' => 'form-control select2 audit_filter', 'style' => 'width:100%', 'placeholder' => __('lang_v1.all')]) !!}
                </div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid'])
            <p class="help-block"><i class="fas fa-info-circle"></i> @lang('accounting::lang.audit_log_help')</p>
            <table class="table table-bordered table-striped" id="audit_table" style="width:100%">
                <thead>
                    <tr>
                        <th>@lang('messages.date')</th>
                        <th>@lang('report.user')</th>
                        <th>@lang('accounting::lang.audit_action')</th>
                        <th>@lang('accounting::lang.audit_entity')</th>
                        <th>@lang('accounting::lang.reference')</th>
                        <th>@lang('lang_v1.description')</th>
                        <th>@lang('accounting::lang.audit_details')</th>
                    </tr>
                </thead>
            </table>
        @endcomponent
    </section>

    <div class="modal fade" id="audit_details_modal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">@lang('accounting::lang.audit_details')</h4>
                </div>
                <div class="modal-body">
                    <pre id="audit_details_body" style="direction:ltr;text-align:left;max-height:500px;overflow:auto"></pre>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            $('#audit_date_range').daterangepicker(dateRangeSettings, function(start, end) {
                $('#audit_date_range').val(start.format(moment_date_format) + ' ~ ' + end.format(moment_date_format));
                audit_table.ajax.reload();
            });
            $('#audit_date_range').on('cancel.daterangepicker', function() {
                $(this).val('');
                audit_table.ajax.reload();
            });

            var audit_table = $('#audit_table').DataTable({
                processing: true,
                serverSide: true,
                aaSorting: [[0, 'desc']],
                ajax: {
                    url: '{{ action([\Modules\Accounting\Http\Controllers\AuditLogController::class, 'index']) }}',
                    data: function(d) {
                        if ($('#audit_date_range').val()) {
                            d.start_date = $('#audit_date_range').data('daterangepicker').startDate.format('YYYY-MM-DD');
                            d.end_date = $('#audit_date_range').data('daterangepicker').endDate.format('YYYY-MM-DD');
                        }
                        d.action = $('#audit_action').val();
                        d.entity = $('#audit_entity').val();
                        d.user_id = $('#audit_user').val();
                    }
                },
                columns: [
                    { data: 'created_at', name: 'accounting_audit_logs.created_at' },
                    { data: 'user_name', name: 'user_name' },
                    { data: 'action', name: 'accounting_audit_logs.action', searchable: false },
                    { data: 'entity', name: 'accounting_audit_logs.entity', searchable: false },
                    { data: 'ref_no', name: 'accounting_audit_logs.ref_no' },
                    { data: 'description', name: 'accounting_audit_logs.description' },
                    { data: 'details', name: 'details', orderable: false, searchable: false },
                ]
            });

            $(document).on('change', '.audit_filter', function() {
                audit_table.ajax.reload();
            });
            $(document).on('click', '.audit_details', function() {
                var details = $(this).data('details');
                $('#audit_details_body').text(typeof details === 'string' ? details : JSON.stringify(details, null, 2));
                $('#audit_details_modal').modal('show');
            });
        });
    </script>
@endsection
