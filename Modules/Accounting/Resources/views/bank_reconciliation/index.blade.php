@extends('layouts.app')
@section('title', __('accounting::lang.bank_reconciliation'))

@section('content')
    <section class="content-header">
        <h1>@lang('accounting::lang.bank_reconciliation')</h1>
    </section>

    <section class="content">
        @component('components.widget', ['class' => 'box-solid'])
            @slot('tool')
                <div class="box-tools">
                    <a class="btn btn-primary" href="{{ action([\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'create']) }}">
                        <i class="fas fa-plus"></i> @lang('accounting::lang.br_new')
                    </a>
                </div>
            @endslot
            <p class="help-block"><i class="fas fa-info-circle"></i> @lang('accounting::lang.br_help')</p>
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>@lang('accounting::lang.account')</th>
                        <th>@lang('accounting::lang.statement_date')</th>
                        <th>@lang('accounting::lang.statement_balance')</th>
                        <th>@lang('accounting::lang.book_balance')</th>
                        <th>@lang('sale.status')</th>
                        <th>@lang('messages.action')</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row->id }}</td>
                            <td>{{ optional($row->account)->gl_code }} - {{ optional($row->account)->name }}</td>
                            <td>{{ $row->statement_date->format('Y-m-d') }}</td>
                            <td class="text-right">@format_currency($row->statement_balance)</td>
                            <td class="text-right">@format_currency($row->book_balance)</td>
                            <td>
                                @if ($row->status == 'closed')
                                    <span class="label label-success">@lang('accounting::lang.br_status_closed')</span>
                                @else
                                    <span class="label label-warning">@lang('accounting::lang.br_status_open')</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ action([\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'show'], $row->id) }}" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> @lang('messages.view')</a>
                                @if ($row->status == 'open')
                                    {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'destroy'], $row->id), 'method' => 'delete', 'style' => 'display:inline', 'onsubmit' => 'return confirm(LANG.sure)']) !!}
                                    <button type="submit" class="btn btn-xs btn-danger"><i class="fas fa-trash"></i> @lang('messages.delete')</button>
                                    {!! Form::close() !!}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">@lang('accounting::lang.no_bank_reconciliations')</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $rows->links() }}
        @endcomponent
    </section>
@endsection
