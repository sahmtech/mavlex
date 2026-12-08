@extends('layouts.app')
@section('title', __('accounting::lang.period_locks'))

@section('content')

    <section class="content-header">
        <h1>@lang('accounting::lang.period_locks')</h1>
    </section>

    <section class="content">
        @component('components.widget', ['class' => 'box-primary'])
            <p class="help-block"><i class="fas fa-info-circle"></i> @lang('accounting::lang.period_locks_help')</p>
            <div class="row">
                <div class="col-sm-4">
                    {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\PeriodLockController::class, 'index']), 'method' => 'get', 'class' => 'form-inline']) !!}
                    {!! Form::label('year', __('accounting::lang.year') . ':') !!}
                    {!! Form::select('year', $years->mapWithKeys(fn ($y) => [$y => $y])->all() + [$year - 1 => $year - 1, $year + 1 => $year + 1], $year, ['class' => 'form-control', 'onchange' => 'this.form.submit()']) !!}
                    {!! Form::close() !!}
                </div>
                <div class="col-sm-8">
                    {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\PeriodLockController::class, 'store']), 'method' => 'post', 'class' => 'form-inline pull-right', 'id' => 'close_up_to_form']) !!}
                    {!! Form::hidden('lock_year', $year) !!}
                    {!! Form::hidden('up_to', 1) !!}
                    {!! Form::label('lock_month', __('accounting::lang.close_all_up_to') . ':') !!}
                    {!! Form::select('lock_month', collect($months)->map(fn ($m) => $m['name'])->all(), date('Y') == $year ? max(1, (int) date('n') - 1) : 12, ['class' => 'form-control']) !!}
                    <button type="submit" class="btn btn-warning confirm_close"><i class="fas fa-lock"></i> @lang('accounting::lang.close_periods')</button>
                    {!! Form::close() !!}
                </div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid'])
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>@lang('accounting::lang.month')</th>
                        <th>@lang('sale.status')</th>
                        <th>@lang('accounting::lang.entries_count')</th>
                        <th>@lang('accounting::lang.closed_by')</th>
                        <th>@lang('messages.action')</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($months as $m => $month)
                        <tr>
                            <td>{{ sprintf('%04d-%02d', $year, $m) }} &nbsp; <strong>{{ $month['name'] }}</strong></td>
                            <td>
                                @if ($month['lock'])
                                    <span class="label label-danger"><i class="fas fa-lock"></i> @lang('accounting::lang.period_closed')</span>
                                @else
                                    <span class="label label-success"><i class="fas fa-lock-open"></i> @lang('accounting::lang.period_open')</span>
                                @endif
                            </td>
                            <td>{{ $month['entries'] }}</td>
                            <td>
                                @if ($month['lock'])
                                    {{ trim($month['lock']->locked_by) }}
                                    <br><small class="text-muted">{{ app(\App\Utils\Util::class)->format_date($month['lock']->created_at, true) }}</small>
                                @endif
                            </td>
                            <td>
                                @if ($month['lock'])
                                    {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\PeriodLockController::class, 'destroy'], $month['lock']->id), 'method' => 'delete', 'class' => 'reopen_form', 'style' => 'display:inline']) !!}
                                    {!! Form::hidden('reason', null, ['class' => 'reopen_reason']) !!}
                                    <button type="submit" class="btn btn-xs btn-default"><i class="fas fa-lock-open"></i> @lang('accounting::lang.reopen_period')</button>
                                    {!! Form::close() !!}
                                @else
                                    {!! Form::open(['url' => action([\Modules\Accounting\Http\Controllers\PeriodLockController::class, 'store']), 'method' => 'post', 'style' => 'display:inline']) !!}
                                    {!! Form::hidden('lock_year', $year) !!}
                                    {!! Form::hidden('lock_month', $m) !!}
                                    <button type="submit" class="btn btn-xs btn-warning confirm_close"><i class="fas fa-lock"></i> @lang('accounting::lang.close_period')</button>
                                    {!! Form::close() !!}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endcomponent
    </section>
@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).on('click', '.confirm_close', function(e) {
            if (!confirm(@json(__('accounting::lang.close_period_confirm')))) {
                e.preventDefault();
            }
        });
        $(document).on('submit', '.reopen_form', function(e) {
            var reason = prompt(@json(__('accounting::lang.period_reopen_reason_prompt')));
            if (!reason || !reason.trim()) {
                e.preventDefault();
                return false;
            }
            $(this).find('.reopen_reason').val(reason.trim());
        });
    </script>
@endsection
