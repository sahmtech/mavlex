<?php

namespace App\Utils;

use App\Business;
use Menu;

/**
 * The main menu as each business arranged it: order and hidden items, for the main items and the pages in
 * them. It works on the finished menu, so the items of every module are included.
 *
 * Hiding an item only tidies the menu; access is still controlled by the permissions.
 */
class SidebarMenu
{
    const NAME = 'admin-sidebar-menu';

    /** Always shown, so that the menu can be arranged again */
    const LOCKED = ['menu:settings', 'menu:settings>sidebar-menu'];

    public function render()
    {
        $this->apply($this->settings());

        return Menu::render(self::NAME, 'adminltecustom');
    }

    /** ['order' => keys, 'hidden' => keys]; the key of a page starts with the key of its main item */
    public function settings()
    {
        // Read from the database: the business in the session is only refreshed at login
        $business = Business::find(session('user.business_id'));
        $settings = ! empty($business->sidebar_menu) ? $business->sidebar_menu : [];

        return ['order' => $settings['order'] ?? [], 'hidden' => $settings['hidden'] ?? []];
    }

    /**
     * The items open to the current user, as arranged by the settings.
     */
    public function items(array $settings)
    {
        $menu = Menu::instance(self::NAME);

        return empty($menu) ? [] : $this->describe($menu->getOrderedItems(), $settings);
    }

    /**
     * New settings from the submitted form. Items that this user cannot see keep their place and state.
     */
    public function merge(array $settings, array $order, array $visible)
    {
        $known = [];
        foreach ($this->items($settings) as $item) {
            $known[] = $item['key'];
            foreach ($item['children'] as $child) {
                $known[] = $child['key'];
            }
        }
        $order = array_values(array_unique(array_intersect($order, $known)));
        $hidden = array_diff($known, $visible, self::LOCKED);

        return [
            'order' => $this->insertMissing($order, $settings['order']),
            'hidden' => array_values(array_unique(array_merge(array_diff($settings['hidden'], $known), $hidden))),
        ];
    }

    public function apply(array $settings)
    {
        $menu = Menu::instance(self::NAME);
        if (empty($menu) || (empty($settings['order']) && empty($settings['hidden']))) {
            return;
        }
        $this->arrange($menu->getOrderedItems(), $settings);
    }

    /** Returns whether any of the items is shown */
    private function arrange(array $items, array $settings, $parent = '')
    {
        $keys = array_map(function ($item) use ($parent) {
            return $this->key($item, $parent);
        }, array_values($items));
        $rank = array_flip($this->sortKeys($keys, $settings['order']));

        $any_shown = false;
        foreach (array_values($items) as $i => $item) {
            $key = $keys[$i];
            $item->order($rank[$key]);
            $hidden = $this->isHidden($key, $settings);
            // A main item without any page left is hidden too
            if ($item->hasSubMenu() && ! $this->arrange($item->getChilds(), $settings, $key)) {
                $hidden = true;
            }
            if ($hidden) {
                $item->hideWhen(function () {
                    return true;
                });
            }
            $any_shown = $any_shown || ! $hidden;
        }

        return $any_shown;
    }

    private function describe(array $items, array $settings, $parent = '')
    {
        $found = [];
        foreach ($items as $item) {
            $key = $this->key($item, $parent);
            if ($item->isDivider() || $item->isHeader() || isset($found[$key])) {
                continue;
            }
            $found[$key] = [
                'key' => $key,
                'title' => strip_tags($item->title),
                'icon' => (string) $item->icon,
                'locked' => in_array($key, self::LOCKED),
                'hidden' => $this->isHidden($key, $settings),
                'children' => $item->hasSubMenu() ? $this->describe($item->getChilds(), $settings, $key) : [],
            ];
        }

        return array_map(function ($key) use ($found) {
            return $found[$key];
        }, $this->sortKeys(array_keys($found), $settings['order']));
    }

    /**
     * The same for every language and user: a link is known by its address, a dropdown by its data-menu-key.
     */
    private function key($item, $parent)
    {
        $name = $item->attributes['data-menu-key'] ?? null;
        if (! empty($name)) {
            $key = 'menu:'.$name;
        } elseif ($item->hasSubMenu() || $item->isDivider() || $item->isHeader()) {
            $key = 'title:'.md5((string) $item->title);
        } else {
            $key = $item->getRequest();
        }

        return $parent === '' ? $key : $parent.'>'.$key;
    }

    private function isHidden($key, array $settings)
    {
        return in_array($key, $settings['hidden']) && ! in_array($key, self::LOCKED);
    }

    /** Saved order first; an item added later (a new module) keeps its place next to its usual neighbour */
    private function sortKeys(array $keys, array $order)
    {
        $keys = array_values(array_unique($keys));

        return $this->insertMissing(array_values(array_intersect($order, $keys)), $keys);
    }

    /** Adds the keys of $reference that $list lacks, each after the key before it in $reference */
    private function insertMissing(array $list, array $reference)
    {
        $previous = null;
        foreach ($reference as $key) {
            if (! in_array($key, $list, true)) {
                $at = $previous === null ? 0 : array_search($previous, $list, true) + 1;
                array_splice($list, $at, 0, [$key]);
            }
            $previous = $key;
        }

        return $list;
    }
}
