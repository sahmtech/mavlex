<?php

namespace Modules\Accounting\Http\Controllers;

use App\BusinessLocation;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\CostCenter;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Yajra\DataTables\Facades\DataTables;

class CostCenterController extends Controller
{
    use AuthorizesAccounting;

    protected $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    protected function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.cost_center']);

        $can_costCenter_edit = $this->accountingAllowed(['accounting.costCenter.edit']);
        $can_costCenter_delete = $this->accountingAllowed(['accounting.costCenter.delete']);

        $mainCenters = CostCenter::where('business_id', $business_id)->whereNull('parent_id')->get();
        $allCenters = CostCenter::where('business_id', $business_id)->get();
        $businessLocations = BusinessLocation::where('business_id', $business_id)->get();

        if (request()->ajax()) {
            $name_column = app()->getLocale() == 'ar' ? 'ar_name' : 'en_name';
            $parent_names = $allCenters->pluck($name_column, 'id');

            $costCenters = CostCenter::where('business_id', $business_id)->orderBy('id');

            return Datatables::of($costCenters)
                ->addColumn(
                    'action',
                    function ($row) use ($can_costCenter_edit, $can_costCenter_delete) {
                        $deleteUrl = action('\Modules\Accounting\Http\Controllers\CostCenterController@destroy', [$row->id]);
                        $html = '';

                        if ($can_costCenter_edit) {
                            $html .= '<button data-businesslocationid="'.e($row->business_location_id).'" data-parent="'.e($row->parent_id).'" data-accountcenternumber="'.e($row->account_center_number).'" data-namear="'.e($row->ar_name).'" data-nameen="'.e($row->en_name).'" data-id="'.$row->id.'" class="btn btn-xs btn-primary btn-modal edit_cost_center" data-toggle="modal" data-target="#edit_cost_center_modal"><i class="glyphicon glyphicon-edit"></i>'.__('messages.edit').'</button>';
                        }
                        if ($can_costCenter_delete) {
                            $html .= '<button data-href="'.$deleteUrl.'" class="btn btn-xs btn-danger delete_cost_center_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</button>';
                        }

                        return $html;
                    }
                )
                ->editColumn('name', function ($row) use ($parent_names) {
                    return ! empty($row->parent_id) ? e($parent_names[$row->parent_id] ?? '') : null;
                })
                ->rawColumns(['action'])
                ->make(true);
        }

        return view('accounting::cost_center.index', compact('mainCenters', 'allCenters', 'businessLocations'));
    }

    /**
     * Validation rules; names and numbers are unique inside the business only.
     */
    private function rules($business_id, $ignore_id = null)
    {
        $unique = function ($column) use ($business_id, $ignore_id) {
            $rule = Rule::unique('accounting_cost_centers', $column)
                ->where(function ($q) use ($business_id) {
                    $q->where('business_id', $business_id)->whereNull('deleted_at');
                });

            return $ignore_id ? $rule->ignore($ignore_id) : $rule;
        };

        return [
            'ar_name' => ['required', 'string', 'min:3', 'max:191', $unique('ar_name')],
            'en_name' => ['required', 'string', 'min:3', 'max:191', $unique('en_name')],
            'account_center_number' => ['required', 'numeric', $unique('account_center_number')],
            'parent_id' => ['nullable', Rule::exists('accounting_cost_centers', 'id')->where(function ($q) use ($business_id) {
                $q->where('business_id', $business_id)->whereNull('deleted_at');
            })],
            'business_location_id' => ['nullable', Rule::exists('business_locations', 'id')->where('business_id', $business_id)],
        ];
    }

    private function messages()
    {
        return [
            'ar_name.unique' => __('accounting::lang.cost_center_duplicate_name'),
            'en_name.unique' => __('accounting::lang.cost_center_duplicate_name'),
            'account_center_number.unique' => __('accounting::lang.cost_center_duplicate_number'),
            'ar_name.*' => __('accounting::lang.cost_center_invalid_name'),
            'en_name.*' => __('accounting::lang.cost_center_invalid_name'),
            'account_center_number.*' => __('accounting::lang.cost_center_invalid_number'),
            'parent_id.exists' => __('accounting::lang.cost_center_not_found_in_business'),
            'business_location_id.exists' => __('accounting::lang.cost_center_invalid_location'),
        ];
    }

    protected function store(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.add_cost_center', 'accounting.cost_center']);

        $validator = Validator::make($request->all(), $this->rules($business_id), $this->messages());
        if ($validator->fails()) {
            return ['success' => false, 'msg' => $validator->errors()->first()];
        }

        $validated = $validator->validated();
        $validated['business_id'] = $business_id;
        CostCenter::create($validated);

        return ['success' => true, 'msg' => __('lang_v1.added_success')];
    }

    public function update(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.costCenter.edit']);

        $costCenter = CostCenter::where('business_id', $business_id)->find($request->id);
        if (empty($costCenter)) {
            return ['success' => false, 'msg' => __('accounting::lang.cost_center_not_found_in_business')];
        }

        $validator = Validator::make($request->all(), $this->rules($business_id, $costCenter->id), $this->messages());
        if ($validator->fails()) {
            return ['success' => false, 'msg' => $validator->errors()->first()];
        }

        // A center cannot be its own parent or the child of one of its descendants
        $parent_id = $request->parent_id ?: null;
        $ancestor = $parent_id;
        while (! empty($ancestor)) {
            if ((int) $ancestor === (int) $costCenter->id) {
                return ['success' => false, 'msg' => __('accounting::lang.cost_center_invalid_parent')];
            }
            $ancestor = CostCenter::where('business_id', $business_id)->where('id', $ancestor)->value('parent_id');
        }

        $costCenter->update([
            'ar_name' => $request->ar_name,
            'en_name' => $request->en_name,
            'account_center_number' => $request->account_center_number,
            'parent_id' => $parent_id,
            'business_location_id' => $request->business_location_id ?: null,
        ]);

        return ['success' => true, 'msg' => __('lang_v1.updated_success')];
    }

    protected function destroy($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.costCenter.delete']);

        $costCenter = CostCenter::where('business_id', $business_id)->find($id);
        if (empty($costCenter)) {
            return ['success' => false, 'msg' => __('accounting::lang.cost_center_not_found_in_business')];
        }

        // Do not remove a center (or its sub-centers) that already carries journal lines
        $ids = [$costCenter->id];
        $level = [$costCenter->id];
        while (! empty($level)) {
            $level = CostCenter::where('business_id', $business_id)->whereIn('parent_id', $level)->pluck('id')->toArray();
            $ids = array_merge($ids, $level);
        }
        if (AccountingAccountsTransaction::whereIn('cost_center_id', $ids)->exists()) {
            return ['success' => false, 'msg' => __('accounting::lang.cost_center_has_transactions')];
        }

        DB::transaction(function () use ($business_id, $ids) {
            CostCenter::where('business_id', $business_id)->whereIn('id', $ids)->delete();
        });

        return ['success' => true, 'msg' => __('lang_v1.deleted_success')];
    }
}
