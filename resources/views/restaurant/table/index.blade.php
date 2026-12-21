@extends('layouts.app')
@section('title', __('restaurant.tables'))

@section('content')

    <!-- Content Header (Page header) -->
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('restaurant.tables')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('restaurant.manage_your_tables')</small>
        </h1>
        <!-- <ol class="breadcrumb">
            <li><a href="#"><i class="fa fa-dashboard"></i> Level</a></li>
            <li class="active">Here</li>
        </ol> -->
    </section>

    <!-- Main content -->
    <section class="content">

        {{-- <div class="box">
        <div class="box-header">
        	<h3 class="box-title">@lang( 'restaurant.all_your_tables' )</h3>
            @can('restaurant.create')
            	<div class="box-tools">
                    <button type="button" class="btn btn-block btn-primary btn-modal" 
                    	data-href="{{action([\App\Http\Controllers\Restaurant\TableController::class, 'create'])}}" 
                    	data-container=".tables_modal">
                    	<i class="fa fa-plus"></i> @lang( 'messages.add' )</button>
                </div>
            @endcan
        </div>
        <div class="box-body">
            @can('restaurant.view')
            	<table class="table table-bordered table-striped" id="tables_table">
            		<thead>
            			<tr>
            				<th>@lang( 'restaurant.table' )</th>
                            <th>@lang( 'purchase.business_location' )</th>
            				<th>@lang( 'restaurant.description' )</th>
            				<th>@lang( 'messages.action' )</th>
            			</tr>
            		</thead>
            	</table>
            @endcan
        </div>
    </div> --}}

        <ul class="nav nav-tabs" style="margin-bottom: 0;">
            <li class="active"><a href="#tab_tables" data-toggle="tab"><i class="fa fa-th"></i> @lang('restaurant.tables')</a></li>
            <li><a href="#tab_areas" data-toggle="tab"><i class="fa fa-map-marker"></i> @lang('restaurant.areas')</a></li>
        </ul>

        <div class="tab-content">
        <div class="tab-pane active" id="tab_tables">
        @component('components.widget')
            <div class="box-header">
                <h3 class="box-title">@lang('restaurant.all_your_tables')</h3>
                @can('restaurant.create')
                    <div class="box-tools">
                        {{-- <button type="button" class="btn btn-block btn-primary btn-modal"
                            data-href="{{ action([\App\Http\Controllers\Restaurant\TableController::class, 'create']) }}"
                            data-container=".tables_modal">
                            <i class="fa fa-plus"></i> @lang('messages.add')</button> --}}
                        <button class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full btn-modal"
                            data-href="{{ action([\App\Http\Controllers\Restaurant\TableController::class, 'create']) }}"
                            data-container=".tables_modal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-plus">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M12 5l0 14" />
                            <path d="M5 12l14 0" />
                        </svg> @lang('messages.add')
                        </button>
                    </div>
                @endcan
            </div>
            <div class="box-body">
                @can('restaurant.view')
                    <table class="table table-bordered table-striped" id="tables_table">
                        <thead>
                            <tr>
                                <th>@lang('restaurant.table')</th>
                                <th>@lang('purchase.business_location')</th>
                                <th>@lang('restaurant.area')</th>
                                <th>@lang('restaurant.description')</th>
                                <th>@lang('messages.action')</th>
                            </tr>
                        </thead>
                    </table>
                @endcan
            </div>
        @endcomponent
        </div>

        <div class="tab-pane" id="tab_areas">
        @component('components.widget')
            <div class="box-header">
                <h3 class="box-title">@lang('restaurant.areas')</h3>
                <div class="box-tools">
                    <button class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full btn-modal"
                        data-href="{{ action([\App\Http\Controllers\Restaurant\TableAreaController::class, 'create']) }}"
                        data-container=".tables_modal">
                        <i class="fa fa-plus"></i> @lang('restaurant.add_area')
                    </button>
                </div>
            </div>
            <div class="box-body">
                <p class="text-muted"><i class="fa fa-info-circle"></i> @lang('restaurant.areas_help')</p>
                <table class="table table-bordered table-striped" id="areas_table" style="width: 100%;">
                    <thead>
                        <tr>
                            <th>@lang('restaurant.area_name_ar')</th>
                            <th>@lang('restaurant.area_name_en')</th>
                            <th>@lang('purchase.business_location')</th>
                            <th>@lang('restaurant.tables_count')</th>
                            <th>@lang('messages.action')</th>
                        </tr>
                    </thead>
                </table>
            </div>
        @endcomponent
        </div>
        </div>

        <div class="modal fade tables_modal" tabindex="-1" role="dialog" aria-labelledby="gridSystemModalLabel">
        </div>

    </section>
    <!-- /.content -->

@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {

            $(document).on('submit', 'form#table_add_form', function(e) {
                e.preventDefault();
                var data = $(this).serialize();

                $.ajax({
                    method: "POST",
                    url: $(this).attr("action"),
                    dataType: "json",
                    data: data,
                    success: function(result) {
                        if (result.success == true) {
                            $('div.tables_modal').modal('hide');
                            toastr.success(result.msg);
                            tables_table.ajax.reload();
                        } else {
                            toastr.error(result.msg);
                        }
                    }
                });
            });

            //Brands table
            var tables_table = $('#tables_table').DataTable({
                processing: true,
                serverSide: true,
                fixedHeader:false,
                ajax: '/modules/tables',
                columnDefs: [{
                    "targets": 4,
                    "orderable": false,
                    "searchable": false
                }],
                columns: [{
                        data: 'name',
                        name: 'res_tables.name'
                    },
                    {
                        data: 'location',
                        name: 'BL.name'
                    },
                    {
                        data: 'area',
                        name: 'area'
                    },
                    {
                        data: 'description',
                        name: 'description'
                    },
                    {
                        data: 'action',
                        name: 'action'
                    }
                ],
            });

            // The places of the chosen branch, in the form of a new table
            function loadAreas(form) {
                var select = form.find('#area_id');
                var location = form.find('[name=location_id]').val();
                select.find('option:not(:first)').remove();
                if (!location) return;
                $.getJSON(select.data('areas-url'), {for_location: location}, function(areas) {
                    $.each(areas, function(id, name) {
                        select.append($('<option>').val(id).text(name));
                    });
                    if (Object.keys(areas).length === 1) select.val(Object.keys(areas)[0]);
                });
            }
            $(document).on('change', 'form#table_add_form [name=location_id]', function() {
                loadAreas($(this).closest('form'));
            });
            $('div.tables_modal').on('shown.bs.modal', function() {
                var form = $(this).find('form#table_add_form');
                if (form.length) loadAreas(form);
            });

            var areas_table = null;
            $('a[href="#tab_areas"]').on('shown.bs.tab', function() {
                if (areas_table) {
                    areas_table.columns.adjust();
                    return;
                }
                areas_table = $('#areas_table').DataTable({
                    processing: true,
                    serverSide: true,
                    fixedHeader: false,
                    ajax: '{{ action([\App\Http\Controllers\Restaurant\TableAreaController::class, 'index']) }}',
                    columns: [
                        {data: 'name_ar', name: 'res_table_areas.name_ar'},
                        {data: 'name_en', name: 'res_table_areas.name_en'},
                        {data: 'location', name: 'location'},
                        {data: 'tables_count', name: 'tables_count', searchable: false},
                        {data: 'action', name: 'action', orderable: false, searchable: false}
                    ],
                });
            });

            $(document).on('submit', 'form#area_form', function(e) {
                e.preventDefault();
                var form = $(this);
                $.ajax({
                    method: 'POST',
                    url: form.attr('action'),
                    dataType: 'json',
                    data: form.serialize(),
                    success: function(result) {
                        if (result.success == true) {
                            $('div.tables_modal').modal('hide');
                            toastr.success(result.msg);
                            if (areas_table) areas_table.ajax.reload();
                        } else {
                            toastr.error(result.msg);
                        }
                    },
                    error: function(xhr) {
                        var errors = xhr.responseJSON && xhr.responseJSON.errors;
                        toastr.error(errors ? Object.values(errors)[0][0] : LANG.something_went_wrong);
                    }
                });
            });

            $(document).on('click', 'button.edit_area_button', function() {
                $('div.tables_modal').load($(this).data('href'), function() {
                    $(this).modal('show');
                });
            });

            $(document).on('click', 'button.delete_area_button', function() {
                var href = $(this).data('href');
                swal({
                    title: LANG.sure,
                    icon: 'warning',
                    buttons: true,
                    dangerMode: true,
                }).then(function(willDelete) {
                    if (!willDelete) return;
                    $.ajax({
                        method: 'DELETE',
                        url: href,
                        dataType: 'json',
                        data: {_token: '{{ csrf_token() }}'},
                        success: function(result) {
                            if (result.success == true) {
                                toastr.success(result.msg);
                                areas_table.ajax.reload();
                            } else {
                                toastr.error(result.msg);
                            }
                        }
                    });
                });
            });

            $(document).on('click', 'button.edit_table_button', function() {

                $("div.tables_modal").load($(this).data('href'), function() {

                    $(this).modal('show');

                    $('form#table_edit_form').submit(function(e) {
                        e.preventDefault();
                        var data = $(this).serialize();

                        $.ajax({
                            method: "POST",
                            url: $(this).attr("action"),
                            dataType: "json",
                            data: data,
                            success: function(result) {
                                if (result.success == true) {
                                    $('div.tables_modal').modal('hide');
                                    toastr.success(result.msg);
                                    tables_table.ajax.reload();
                                } else {
                                    toastr.error(result.msg);
                                }
                            }
                        });
                    });
                });
            });

            $(document).on('click', 'button.delete_table_button', function() {
                swal({
                    title: LANG.sure,
                    text: LANG.confirm_delete_table,
                    icon: "warning",
                    buttons: true,
                    dangerMode: true,
                }).then((willDelete) => {
                    if (willDelete) {
                        var href = $(this).data('href');
                        var data = $(this).serialize();

                        $.ajax({
                            method: "DELETE",
                            url: href,
                            dataType: "json",
                            data: data,
                            success: function(result) {
                                if (result.success == true) {
                                    toastr.success(result.msg);
                                    tables_table.ajax.reload();
                                } else {
                                    toastr.error(result.msg);
                                }
                            }
                        });
                    }
                });
            });
        });
    </script>
@endsection
