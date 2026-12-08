@extends('layouts.app')
@section('title', __('session_mgmt.zatca_log'))

@section('content')
    @include('superadmin::layouts.nav')

    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('session_mgmt.zatca_log')
            <small class="tw-block tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('session_mgmt.zatca_log_help')</small>
        </h1>
    </section>

    <section class="content">
        @component('components.filters', ['title' => __('report.filters')])
            <div class="col-md-3">
                <div class="form-group">
                    {!! Form::label('zatca_log_business_id', __('session_mgmt.zatca_client') . ':') !!}
                    {!! Form::select('zatca_log_business_id', $businesses, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('session_mgmt.zatca_all_clients'), 'id' => 'zatca_log_business_id']) !!}
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    {!! Form::label('zatca_log_status', __('session_mgmt.zatca_status') . ':') !!}
                    {!! Form::select('zatca_log_status', [
                        'success' => __('session_mgmt.zatca_success'),
                        'failed' => __('session_mgmt.zatca_failed'),
                    ], null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('session_mgmt.zatca_all_statuses'), 'id' => 'zatca_log_status']) !!}
                </div>
            </div>
        @endcomponent

        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200">
            <div class="tw-p-4 sm:tw-p-5">
                <table class="table table-bordered table-striped" id="zatca_log_table" style="width:100%;">
                    <thead>
                        <tr>
                            <th>@lang('session_mgmt.zatca_client')</th>
                            <th>@lang('session_mgmt.zatca_invoice_no')</th>
                            <th>@lang('session_mgmt.zatca_invoice_date')</th>
                            <th>@lang('session_mgmt.zatca_status')</th>
                            <th>@lang('session_mgmt.zatca_synced_at')</th>
                            <th>@lang('session_mgmt.zatca_failure_reason')</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </section>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function () {
        var zatca_log_table = $('#zatca_log_table').DataTable({
            processing: true,
            serverSide: true,
            scrollX: true,
            pageLength: 25,
            aaSorting: [[4, 'desc']],
            ajax: {
                url: @json(route('superadmin.zatca-log')),
                data: function (d) {
                    d.business_id = $('#zatca_log_business_id').val();
                    d.status = $('#zatca_log_status').val();
                }
            },
            columns: [
                { data: 'business_name', name: 'business_name' },
                { data: 'invoice_no', name: 'invoice_no' },
                { data: 'transaction_date', name: 'transaction_date' },
                { data: 'sent_to_zatca_status', name: 'sent_to_zatca_status' },
                { data: 'created_at', name: 'created_at' },
                { data: 'failure_reason', name: 'failure_reason', orderable: false, searchable: false }
            ]
        });

        $(document).on('change', '#zatca_log_business_id, #zatca_log_status', function () {
            zatca_log_table.ajax.reload();
        });
    });
</script>
@endsection
