<?php

namespace App\Http\Controllers\Restaurant;

use App\BusinessLocation;
use App\Restaurant\ResTable;
use App\Restaurant\ResTableArea;
use Datatables;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * The places of the tables (hall, terrace...), each in one branch. Shown as a tab of the tables page.
 */
class TableAreaController extends Controller
{
    public function index()
    {
        $this->authorizeTables();
        $business_id = request()->session()->get('user.business_id');

        // The places of one branch, for the dropdown of the table form
        if (request()->has('for_location')) {
            return response()->json(ResTableArea::forDropdown($business_id, request()->integer('for_location')));
        }

        $areas = ResTableArea::where('res_table_areas.business_id', $business_id)
            ->join('business_locations AS BL', 'res_table_areas.location_id', '=', 'BL.id')
            ->select([
                'res_table_areas.id', 'res_table_areas.name_ar', 'res_table_areas.name_en', 'BL.name as location',
                \DB::raw('(SELECT COUNT(*) FROM res_tables WHERE res_tables.area_id = res_table_areas.id AND res_tables.deleted_at IS NULL) as tables_count'),
            ]);

        return Datatables::of($areas)
            ->addColumn('action', function ($row) {
                return '<button data-href="'.action([self::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary edit_area_button"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</button>
                    &nbsp;<button data-href="'.action([self::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_area_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</button>';
            })
            ->filterColumn('location', fn ($q, $k) => $q->where('BL.name', 'like', "%{$k}%"))
            ->removeColumn('id')
            ->rawColumns(['action'])
            ->make(true);
    }

    public function create()
    {
        $this->authorizeTables();
        $business_id = request()->session()->get('user.business_id');
        $business_locations = BusinessLocation::forDropdown($business_id);
        $area = new ResTableArea;

        return view('restaurant.table_area.form', compact('business_locations', 'area'));
    }

    public function store(Request $request)
    {
        $this->authorizeTables();
        $business_id = $request->session()->get('user.business_id');
        $data = $this->validated($request, $business_id);

        $area = ResTableArea::create($data + [
            'business_id' => $business_id,
            'created_by' => $request->session()->get('user.id'),
        ]);

        return ['success' => true, 'data' => $area, 'msg' => __('lang_v1.added_success')];
    }

    public function edit($id)
    {
        $this->authorizeTables();
        $business_id = request()->session()->get('user.business_id');
        $area = ResTableArea::where('business_id', $business_id)->findOrFail($id);
        $business_locations = BusinessLocation::forDropdown($business_id);

        return view('restaurant.table_area.form', compact('business_locations', 'area'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeTables();
        $business_id = $request->session()->get('user.business_id');
        $area = ResTableArea::where('business_id', $business_id)->findOrFail($id);
        $data = $this->validated($request, $business_id);

        // A place that has tables stays in their branch
        if ($data['location_id'] != $area->location_id && $area->tables()->exists()) {
            return ['success' => false, 'msg' => __('restaurant.area_has_tables_branch')];
        }

        $area->update($data);

        return ['success' => true, 'msg' => __('lang_v1.updated_success')];
    }

    public function destroy($id)
    {
        $this->authorizeTables();
        $business_id = request()->session()->get('user.business_id');
        $area = ResTableArea::where('business_id', $business_id)->findOrFail($id);

        if ($area->tables()->exists()) {
            return ['success' => false, 'msg' => __('restaurant.area_has_tables')];
        }
        $area->delete();

        return ['success' => true, 'msg' => __('lang_v1.deleted_success')];
    }

    private function validated(Request $request, $business_id)
    {
        return $request->validate([
            'location_id' => ['required', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $business_id)],
            'name_ar' => 'required|string|max:100',
            'name_en' => 'nullable|string|max:100',
        ]);
    }

    private function authorizeTables()
    {
        abort_unless(auth()->user()->can('access_tables'), 403, 'Unauthorized action.');
    }
}
