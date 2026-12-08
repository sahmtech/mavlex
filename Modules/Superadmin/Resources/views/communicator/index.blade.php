@extends('layouts.app')
@section('title', __('superadmin::lang.superadmin') . ' | ' . __('superadmin::lang.communicator'))

@section('content')
    @include('superadmin::layouts.nav')
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('superadmin::lang.communicator')</h1>
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="row">
            <div class="col-sm-12">
                <div
                    class="communicator-card tw-transition-all tw-mb-4 lg:tw-col-span-2 xl:tw-col-span-2 tw-duration-200 tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 hover:tw-shadow-md  tw-ring-gray-200">
                    <div class="tw-p-4 sm:tw-p-5">
                        <ul class="nav nav-tabs">
                            <li class="active">
                                <a href="#communicator-compose" data-toggle="tab">@lang('superadmin::lang.compose_message')</a>
                            </li>
                            <li>
                                <a href="#communicator-history" data-toggle="tab">@lang('superadmin::lang.message_history')</a>
                            </li>
                        </ul>
                        <div class="tab-content tw-mt-5">
                            <div class="tab-pane active" id="communicator-compose">
                                {!! Form::open([
                                    'url' => action([\Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'send']),
                                    'method' => 'post',
                                    'id' => 'communication_form',
                                ]) !!}
                                <div class="form-group">
                                    <div class="communicator-recipients">
                                        {!! Form::label('recipients', __('superadmin::lang.recipients') . ':*') !!}
                                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary select-all">@lang('lang_v1.select_all')</button>
                                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary deselect-all">@lang('lang_v1.deselect_all')</button>
                                    </div>
                                    {!! Form::select('recipients[]', $businesses, null, [
                                        'class' => 'form-control select2',
                                        'required',
                                        'multiple',
                                        'id' => 'recipients',
                                        'style' => 'width:100%',
                                    ]) !!}
                                </div>
                                <div class="form-group">
                                    {!! Form::label('channel', __('superadmin::lang.notification_type') . ':*') !!}
                                    <div class="tw-flex tw-flex-wrap tw-gap-4 tw-mt-2">
                                        <label class="tw-font-normal">
                                            {!! Form::radio('channel', 'popup', true, ['required']) !!}
                                            @lang('superadmin::lang.channel_popup')
                                        </label>
                                        <label class="tw-font-normal">
                                            {!! Form::radio('channel', 'email', false) !!}
                                            @lang('superadmin::lang.channel_email')
                                        </label>
                                        <label class="tw-font-normal">
                                            {!! Form::radio('channel', 'database', false) !!}
                                            @lang('superadmin::lang.channel_database')
                                        </label>
                                    </div>
                                </div>
                                <div class="form-group">
                                    {!! Form::label('subject', __('superadmin::lang.subject') . ':*') !!}
                                    {!! Form::text('subject', null, ['class' => 'form-control', 'required']) !!}
                                </div>
                                <div class="form-group">
                                    {!! Form::label('message', __('superadmin::lang.message') . ':*') !!}
                                    {!! Form::textarea('message', null, ['class' => 'form-control', 'required', 'rows' => 6]) !!}
                                </div>
                                <div class="form-group">
                                    <button type="submit" class="tw-dw-btn tw-dw-btn-error tw-text-white"
                                        id="send_message">@lang('superadmin::lang.send')</button>
                                </div>
                                {!! Form::close() !!}
                            </div>
                            <div class="tab-pane" id="communicator-history">
                                <table class="table" id="message-history">
                                    <thead>
                                        <tr>
                                            <th>@lang('superadmin::lang.subject')</th>
                                            <th>@lang('superadmin::lang.message')</th>
                                            <th>@lang('superadmin::lang.notification_type')</th>
                                            <th>@lang('superadmin::lang.viewers')</th>
                                            <th>@lang('lang_v1.date')</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- /.content -->
@stop
@section('css')
    <style>
        .communicator-card .nav-tabs {
            margin-bottom: 0;
            border-bottom: 1px solid #e5e7eb;
        }
        .communicator-card .tab-content {
            clear: both;
            padding-top: 20px;
        }
        .communicator-card .form-group {
            float: none;
            width: auto;
            padding: 0;
            margin-bottom: 18px;
            clear: both;
        }
        .communicator-recipients {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
        }
        .communicator-recipients label {
            margin: 0;
        }
        .communicator-card .select2-container {
            display: block;
            width: 100% !important;
            margin-top: 0;
        }
    </style>
@endsection
@section('javascript')

    <script type="text/javascript">
        $(document).ready(function() {
            $('#send_message').click(function(e) {
                e.preventDefault();
                if ($('form#communication_form').valid()) {
                    swal({
                        title: LANG.sure,
                        icon: "warning",
                        buttons: true,
                        dangerMode: false,
                    }).then((sure) => {
                        if (sure) {
                            $('form#communication_form').submit();
                        } else {
                            return false;
                        }
                    });
                }
            });

            var historyTable = null;

            function loadHistory() {
                if (!historyTable) {
                    historyTable = $('#message-history').DataTable({
                        dom: 'lfrtip',
                        processing: true,
                        serverSide: true,
                        fixedHeader: false,
                        ajax: '{{ action([\Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'getHistory']) }}',
                        columns: [
                            { data: 'subject', name: 'subject' },
                            { data: 'message', name: 'message' },
                            { data: 'channel', name: 'channel' },
                            { data: 'viewers', name: 'viewers', orderable: false, searchable: false },
                            { data: 'created_at', name: 'created_at' }
                        ]
                    });
                } else {
                    historyTable.columns.adjust();
                }
            }

            $('a[href="#communicator-history"]').on('shown.bs.tab', loadHistory);

            init_tinymce('message');
        });
    </script>
@endsection
