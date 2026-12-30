<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\SidebarMenu;
use App\Utils\Util;
use Illuminate\Http\Request;

/**
 * Settings page: order and visibility of the main menu items and of the pages in them.
 */
class SidebarMenuController extends Controller
{
    protected $sidebarMenu;

    protected $commonUtil;

    public function __construct(SidebarMenu $sidebarMenu, Util $commonUtil)
    {
        $this->sidebarMenu = $sidebarMenu;
        $this->commonUtil = $commonUtil;
    }

    public function edit()
    {
        $this->authorizeAccess();
        $items = $this->sidebarMenu->items($this->sidebarMenu->settings());

        return view('sidebar_menu.edit', compact('items'));
    }

    public function update(Request $request)
    {
        $this->authorizeAccess();
        $request->validate([
            'order' => 'required|array',
            'order.*' => 'string',
            'visible' => 'nullable|array',
            'visible.*' => 'string',
        ]);

        return $this->save($this->sidebarMenu->merge(
            $this->sidebarMenu->settings(),
            $request->input('order'),
            $request->input('visible') ?? []
        ));
    }

    public function reset()
    {
        $this->authorizeAccess();

        return $this->save(null);
    }

    private function save($settings)
    {
        $notAllowed = $this->commonUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $business = Business::findOrFail(request()->session()->get('user.business_id'));
        $business->sidebar_menu = $settings;
        $business->save();

        return redirect()->route('sidebar-menu.edit')->with('status', ['success' => 1, 'msg' => __('sidebar_menu.saved')]);
    }

    private function authorizeAccess()
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }
    }
}
