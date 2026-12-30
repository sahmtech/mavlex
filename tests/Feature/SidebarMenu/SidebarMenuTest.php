<?php

namespace Tests\Feature\SidebarMenu;

use App\Business;
use App\User;
use App\Utils\SidebarMenu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Menu;
use Tests\TestCase;

/** Uses business 131; the changes are rolled back. */
class SidebarMenuTest extends TestCase
{
    use DatabaseTransactions;

    private function build(array $without = [], $translate = '')
    {
        Menu::create(SidebarMenu::NAME, function ($menu) use ($without, $translate) {
            $menu->url('home', $translate.'Home', ['icon' => ''])->order(0);
            $menu->dropdown($translate.'Sales', function ($sub) use ($without) {
                foreach (['sells', 'pos', 'drafts'] as $page) {
                    if (! in_array($page, $without)) {
                        $sub->url(url($page), $page, ['icon' => '']);
                    }
                }
            }, ['icon' => '', 'data-menu-key' => 'sales'])->order(10);
            if (! in_array('crm', $without)) {
                $menu->url(url('crm/dashboard'), $translate.'CRM', ['icon' => ''])->order(20);
            }
            $menu->dropdown($translate.'Settings', function ($sub) {
                $sub->url(url('business/settings'), 'Business', ['icon' => '']);
                $sub->url(url('sidebar-menu'), 'Menu', ['icon' => '']);
            }, ['icon' => '', 'data-menu-key' => 'settings'])->order(30);
        });

        return new SidebarMenu();
    }

    private function links($html)
    {
        preg_match_all('/href="([^"]*)"/', $html, $found);

        return array_map(fn ($link) => ltrim(str_replace(url('/'), '', $link), '/'), $found[1]);
    }

    private function shown(array $settings, array $without = [], $translate = '')
    {
        $this->build($without, $translate)->apply($settings);

        return array_values(array_diff($this->links(Menu::render(SidebarMenu::NAME, 'adminltecustom')), ['#']));
    }

    public function test_without_settings_the_menu_is_unchanged()
    {
        $this->assertSame(['home', 'sells', 'pos', 'drafts', 'crm/dashboard', 'business/settings', 'sidebar-menu'], $this->shown(['order' => [], 'hidden' => []]));
    }

    public function test_items_and_pages_are_ordered_and_hidden_in_any_language()
    {
        $settings = [
            'order' => ['crm/dashboard', 'menu:sales', 'menu:sales>drafts', 'menu:sales>sells', 'menu:sales>pos', 'home', 'menu:settings'],
            'hidden' => ['menu:sales>sells', 'home'],
        ];
        $expected = ['crm/dashboard', 'drafts', 'pos', 'business/settings', 'sidebar-menu'];
        $this->assertSame($expected, $this->shown($settings));
        $this->assertSame($expected, $this->shown($settings, [], 'ar '));
    }

    public function test_a_section_without_shown_pages_is_hidden_and_the_settings_page_never_is()
    {
        $html_links = $this->shown(['order' => [], 'hidden' => ['menu:sales>sells', 'menu:sales>pos', 'menu:sales>drafts', 'menu:settings', 'menu:settings>sidebar-menu']]);
        $this->assertSame(['home', 'crm/dashboard', 'business/settings', 'sidebar-menu'], $html_links);
        $this->assertStringNotContainsString('Sales', Menu::render(SidebarMenu::NAME, 'adminltecustom'));
    }

    public function test_a_module_added_later_keeps_its_usual_neighbour()
    {
        $order = ['menu:settings', 'menu:sales', 'home'];
        $this->assertSame(['business/settings', 'sidebar-menu', 'sells', 'pos', 'drafts', 'crm/dashboard', 'home'], $this->shown(['order' => $order, 'hidden' => []]));
    }

    public function test_saving_keeps_what_the_user_cannot_see()
    {
        $old = ['order' => ['crm/dashboard', 'home', 'menu:sales', 'menu:sales>pos', 'menu:sales>sells'], 'hidden' => ['crm/dashboard', 'menu:sales>pos', 'home']];
        $new = $this->build(['crm', 'pos'])->merge($old, ['menu:sales', 'menu:sales>drafts', 'menu:sales>sells', 'home', 'unknown'], ['home', 'menu:sales', 'menu:sales>sells']);
        $this->assertSame('crm/dashboard', $new['order'][0]);
        $this->assertContains('menu:sales>pos', $new['order']);
        $this->assertNotContains('unknown', $new['order']);
        $this->assertEqualsCanonicalizing(['crm/dashboard', 'menu:sales>pos', 'menu:sales>drafts', 'menu:settings>business/settings'], $new['hidden']);
    }

    public function test_the_settings_page_saves_and_resets()
    {
        $user = User::where('business_id', 131)->find(339);
        if (empty($user)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        // Read directly by the layout
        $_SERVER += ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'test'];
        $this->actingAs($user);

        $page = $this->get('/sidebar-menu')->assertOk();
        preg_match_all('/name="order\[\]" value="([^"]*)"/', $page->getContent(), $found);
        $keys = array_map('html_entity_decode', $found[1]);
        $this->assertContains('menu:products', $keys);
        $this->assertContains('menu:settings>sidebar-menu', $keys);
        $this->assertSame($keys, array_values(array_unique($keys)));

        $this->post('/sidebar-menu', [
            'order' => array_reverse($keys),
            'visible' => array_values(array_diff($keys, ['menu:contacts', 'menu:products>units'])),
        ])->assertRedirect('/sidebar-menu');
        $saved = Business::find(131)->sidebar_menu;
        $this->assertSame(['menu:contacts', 'menu:products>units'], $this->sorted($saved['hidden']));

        $sidebar = $this->sidebar($this->get('/sidebar-menu')->getContent());
        $links = $this->links($sidebar);
        $this->assertNotContains('contacts?type=supplier', $links);
        $this->assertNotContains('units', $links);
        $this->assertContains('products', $links);
        $this->assertSame('home', end($links));

        $this->post('/sidebar-menu/reset')->assertRedirect('/sidebar-menu');
        $this->assertNull(Business::find(131)->sidebar_menu);
        $this->assertContains('units', $this->links($this->sidebar($this->get('/sidebar-menu')->getContent())));
    }

    private function sorted(array $values)
    {
        sort($values);

        return $values;
    }

    private function sidebar($html)
    {
        return explode('</aside>', explode('id="side-bar">', $html)[1])[0];
    }
}
