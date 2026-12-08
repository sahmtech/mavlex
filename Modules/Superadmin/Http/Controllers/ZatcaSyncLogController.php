<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ZatcaSyncLogController extends Controller
{
    public function __construct(protected Util $util)
    {
    }

    public function index(Request $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            return $this->table($request);
        }

        $businesses = DB::table('business')
            ->join('zatca_documents', 'zatca_documents.business_id', '=', 'business.id')
            ->select('business.id', 'business.name')
            ->distinct()
            ->orderBy('business.name')
            ->pluck('name', 'id');

        return view('superadmin::zatca_log.index', compact('businesses'));
    }

    private function table(Request $request)
    {
        $query = DB::table('zatca_documents')
            ->leftJoin('transactions', 'transactions.id', '=', 'zatca_documents.transaction_id')
            ->leftJoin('business', 'business.id', '=', 'zatca_documents.business_id')
            ->select([
                'zatca_documents.id',
                'zatca_documents.sent_to_zatca_status',
                'zatca_documents.response_source',
                'zatca_documents.type',
                'zatca_documents.created_at',
                'transactions.invoice_no',
                'transactions.transaction_date',
                'business.name as business_name',
                DB::raw("CASE WHEN zatca_documents.sent_to_zatca_status = 'failed' THEN zatca_documents.response ELSE NULL END as failure_response"),
            ]);

        $businessId = (int) $request->input('business_id');
        if ($businessId > 0) {
            $query->where('zatca_documents.business_id', $businessId);
        }

        $status = $request->input('status');
        if (in_array($status, ['success', 'failed'], true)) {
            $query->where('zatca_documents.sent_to_zatca_status', $status);
        }

        return DataTables::of($query)
            ->editColumn('business_name', function ($row) {
                return e($row->business_name ?: '');
            })
            ->editColumn('invoice_no', function ($row) {
                $type = $row->type === 'sale-return'
                    ? __('session_mgmt.zatca_return')
                    : __('session_mgmt.zatca_sale');

                return e($row->invoice_no ?: '').'<br><small class="text-muted">'.e($type).'</small>';
            })
            ->editColumn('transaction_date', function ($row) {
                return e($this->formatDateTime($row->transaction_date));
            })
            ->editColumn('sent_to_zatca_status', function ($row) {
                if ($row->sent_to_zatca_status === 'success') {
                    return '<span class="label bg-light-green">'.e(__('session_mgmt.zatca_success')).'</span>';
                }
                if ($row->sent_to_zatca_status === 'failed') {
                    return '<span class="label bg-red">'.e(__('session_mgmt.zatca_failed')).'</span>';
                }

                return e((string) $row->sent_to_zatca_status);
            })
            ->editColumn('created_at', function ($row) {
                return e($this->formatDateTime($row->created_at));
            })
            ->addColumn('failure_reason', function ($row) {
                $text = $this->failureReason($row);
                if ($text === '') {
                    return '';
                }

                return '<span class="text-danger" style="white-space:normal;display:inline-block;max-width:460px;">'.e($text).'</span>';
            })
            ->filterColumn('business_name', function ($query, $keyword) {
                $query->where('business.name', 'like', "%{$keyword}%");
            })
            ->filterColumn('invoice_no', function ($query, $keyword) {
                $query->where('transactions.invoice_no', 'like', "%{$keyword}%");
            })
            ->orderColumn('business_name', 'business.name $1')
            ->orderColumn('created_at', 'zatca_documents.created_at $1')
            ->orderColumn('transaction_date', 'transactions.transaction_date $1')
            ->orderColumn('sent_to_zatca_status', 'zatca_documents.sent_to_zatca_status $1')
            ->removeColumn('failure_response')
            ->removeColumn('response_source')
            ->removeColumn('id')
            ->removeColumn('type')
            ->rawColumns(['invoice_no', 'sent_to_zatca_status', 'failure_reason'])
            ->make(true);
    }

    private function formatDateTime($value): string
    {
        if (empty($value)) {
            return '';
        }

        if (empty(session('business.date_format'))) {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i');
        }

        return (string) ($this->util->format_date($value, true) ?: '');
    }

    private function failureReason(object $row): string
    {
        if ($row->sent_to_zatca_status !== 'failed' || empty($row->failure_response)) {
            return '';
        }

        $raw = (string) $row->failure_response;
        if ($row->response_source === 'self') {
            return trim($raw);
        }

        $decoded = json_decode($raw);
        $messages = $decoded->response->validationResults->errorMessages
            ?? $decoded->validationResults->errorMessages
            ?? null;

        if (! is_array($messages) || $messages === []) {
            return '';
        }

        $parts = [];
        foreach ($messages as $error) {
            $code = trim((string) ($error->code ?? ''));
            $message = trim((string) ($error->message ?? ''));
            if ($code === '' && $message === '') {
                continue;
            }
            $parts[] = $code !== '' && $message !== '' ? $code.': '.$message : ($message !== '' ? $message : $code);
        }

        return implode(' | ', $parts);
    }
}
