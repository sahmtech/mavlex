<?php

namespace Tests\Feature\Academy;

use App\AcademySection;
use App\AcademyVideo;
use App\Services\AcademyService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** With user 339 of business 131; every test is rolled back and no request leaves the test. */
class AcademyTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::where('business_id', 131)->find(339);
        if (empty($this->user)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $_SERVER['HTTP_USER_AGENT'] = 'phpunit';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        Http::preventStrayRequests();
    }

    protected function web()
    {
        $user = $this->user;

        return $this->actingAs($user, 'web')->withSession([
            'user' => ['id' => $user->id, 'business_id' => $user->business_id, 'language' => 'ar', 'first_name' => 'phpunit', 'last_name' => '', 'surname' => '', 'email' => ''],
            'business' => $user->business, 'currency' => ['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'thousand_separator' => ',', 'decimal_separator' => '.'],
            'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31'],
        ]);
    }

    protected function makeAgent()
    {
        DB::table('support_agents')->insert(['user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function section($extra = [])
    {
        return AcademySection::create($extra + ['name' => 'phpunit section', 'sort_order' => 0, 'is_active' => true]);
    }

    protected function video($section, $extra = [])
    {
        return AcademyVideo::create($extra + [
            'section_id' => $section->id, 'title' => 'phpunit video', 'provider' => 'youtube',
            'video_id' => 'dQw4w9WgXcQ', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'is_active' => true,
        ]);
    }

    public function test_every_form_of_link_is_read()
    {
        $service = app(AcademyService::class);
        $youtube = ['provider' => 'youtube', 'video_id' => 'dQw4w9WgXcQ', 'video_hash' => null];

        foreach ([
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s',
            'youtube.com/watch?v=dQw4w9WgXcQ',
            'https://m.youtube.com/watch?feature=share&v=dQw4w9WgXcQ',
            'https://youtu.be/dQw4w9WgXcQ?si=abc',
            'https://www.youtube.com/shorts/dQw4w9WgXcQ',
            'https://www.youtube.com/embed/dQw4w9WgXcQ',
            'https://www.youtube.com/live/dQw4w9WgXcQ',
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
        ] as $url) {
            $this->assertSame($youtube, $service->parse($url), $url);
        }

        $this->assertSame(['provider' => 'vimeo', 'video_id' => '76979871', 'video_hash' => null], $service->parse('https://vimeo.com/76979871'));
        $this->assertSame(['provider' => 'vimeo', 'video_id' => '76979871', 'video_hash' => 'a1b2c3d4e5'], $service->parse('https://vimeo.com/76979871/a1b2c3d4e5'));
        $this->assertSame(['provider' => 'vimeo', 'video_id' => '76979871', 'video_hash' => 'a1b2c3d4e5'], $service->parse('https://player.vimeo.com/video/76979871?h=a1b2c3d4e5'));
        $this->assertSame('76979871', $service->parse('https://vimeo.com/channels/staffpicks/76979871')['video_id']);

        foreach (['', 'hello', 'https://example.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com/watch?v=short', 'https://vimeo.com/about', 'javascript:alert(1)'] as $url) {
            $this->assertNull($service->parse($url), $url);
        }
    }

    public function test_only_the_support_team_manages_the_academy()
    {
        $this->web()->get('/academy/sections')->assertForbidden();
        $this->web()->post('/academy/sections', ['name' => 'x'])->assertForbidden();

        $this->makeAgent();
        $this->web()->get('/academy/sections')->assertOk()->assertSee(__('academy.add_section'));
        $this->web()->get('/academy/videos')->assertOk();
    }

    public function test_a_video_takes_its_title_and_picture_from_the_site()
    {
        $this->makeAgent();
        Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'How to sell', 'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg'])]);

        $this->web()->post('/academy/sections', ['name' => 'phpunit sales', 'sort_order' => 3, 'is_active' => 1])->assertRedirect();
        $section = AcademySection::where('name', 'phpunit sales')->firstOrFail();
        $this->assertSame(3, $section->sort_order);

        $this->web()->post('/academy/videos', ['section_id' => $section->id, 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'is_active' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $video = AcademyVideo::where('section_id', $section->id)->firstOrFail();
        $this->assertSame('How to sell', $video->title);
        $this->assertSame('youtube', $video->provider);
        $this->assertSame('dQw4w9WgXcQ', $video->video_id);
        $this->assertStringStartsWith('https://i.ytimg.com/', $video->thumbnail_url);

        // Saving again without changing the link asks nothing of the site
        Http::fake(fn () => throw new \RuntimeException('no request expected'));
        $this->web()->post('/academy/videos/'.$video->id, ['section_id' => $section->id, 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Selling', 'is_active' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame('Selling', $video->fresh()->title);
        $this->assertFalse($video->fresh()->is_active);
    }

    public function test_a_video_that_cannot_play_inside_the_cashier_is_refused()
    {
        $this->makeAgent();
        $section = $this->section();

        Http::fake([
            'www.youtube.com/*' => Http::response('Unauthorized', 401),
            'vimeo.com/*' => Http::response('Not Found', 404),
        ]);
        $this->web()->post('/academy/videos', ['section_id' => $section->id, 'url' => 'https://youtu.be/dQw4w9WgXcQ'])
            ->assertSessionHasErrors(['url' => __('academy.embed_blocked')]);

        $this->web()->post('/academy/videos', ['section_id' => $section->id, 'url' => 'https://vimeo.com/76979871'])
            ->assertSessionHasErrors(['url' => __('academy.video_missing')]);

        $this->web()->post('/academy/videos', ['section_id' => $section->id, 'url' => 'https://example.com/v.mp4'])
            ->assertSessionHasErrors(['url' => __('academy.bad_url')]);

        $this->assertSame(0, AcademyVideo::where('section_id', $section->id)->count());
    }

    public function test_when_the_site_cannot_be_reached_the_title_is_asked_for()
    {
        $this->makeAgent();
        $section = $this->section();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('offline'));

        $this->web()->post('/academy/videos', ['section_id' => $section->id, 'url' => 'https://youtu.be/dQw4w9WgXcQ'])
            ->assertSessionHasErrors(['title' => __('academy.title_required')]);

        $this->web()->post('/academy/videos', ['section_id' => $section->id, 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Offline title', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $video = AcademyVideo::where('section_id', $section->id)->firstOrFail();
        $this->assertNull($video->thumbnail_url);
        $this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $video->thumbnail());
    }

    public function test_a_section_with_videos_is_not_deleted()
    {
        $this->makeAgent();
        $section = $this->section();
        $video = $this->video($section);

        $this->web()->post('/academy/sections/'.$section->id.'/delete')->assertRedirect();
        $this->assertNotNull($section->fresh());

        $this->web()->post('/academy/videos/'.$video->id.'/delete')->assertRedirect();
        $this->web()->post('/academy/sections/'.$section->id.'/delete')->assertRedirect();
        $this->assertNull($section->fresh());
    }

    public function test_the_cashier_gets_only_what_is_shown_with_a_player()
    {
        $shown = $this->section(['name' => 'phpunit shown', 'sort_order' => 1]);
        $hidden = $this->section(['name' => 'phpunit hidden', 'is_active' => false]);
        $empty = $this->section(['name' => 'phpunit empty']);
        $video = $this->video($shown, ['title' => 'phpunit visible', 'sort_order' => 2]);
        $first = $this->video($shown, ['title' => 'phpunit first', 'provider' => 'vimeo', 'video_id' => '76979871', 'video_hash' => 'a1b2c3d4e5', 'sort_order' => 1]);
        $this->video($shown, ['title' => 'phpunit off', 'is_active' => false]);
        $this->video($hidden, ['title' => 'phpunit in hidden']);

        Passport::actingAs($this->user);
        $data = collect($this->getJson('/connector/api/academy')->assertOk()->json('data'));

        $names = $data->pluck('name');
        $this->assertContains('phpunit shown', $names);
        $this->assertNotContains('phpunit hidden', $names);
        $this->assertNotContains('phpunit empty', $names);

        $videos = $data->firstWhere('id', $shown->id)['videos'];
        $this->assertSame(['phpunit first', 'phpunit visible'], array_column($videos, 'title'));
        $this->assertSame('vimeo', $videos[0]['provider']);
        $this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $videos[1]['thumbnail']);

        // The player opens without a login, only with its signed address
        $player = $videos[1]['player_url'];
        $this->assertStringContainsString('signature=', $player);
        $path = parse_url($player, PHP_URL_PATH).'?'.parse_url($player, PHP_URL_QUERY);
        $this->app['auth']->forgetGuards();
        $this->get($path)->assertOk()->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $vimeo = $videos[0]['player_url'];
        $this->get(parse_url($vimeo, PHP_URL_PATH).'?'.parse_url($vimeo, PHP_URL_QUERY))
            ->assertOk()->assertSee('https://player.vimeo.com/video/76979871?h=a1b2c3d4e5', false);

        $this->get('/academy/player/'.$video->id)->assertForbidden();
        $this->get(str_replace('/'.$video->id.'?', '/'.$first->id.'?', $path))->assertForbidden();

        // A video hidden after the list was read does not play
        $video->update(['is_active' => false]);
        $this->get($path)->assertNotFound();

        // An expired address does not play
        $first->update(['is_active' => true]);
        $old = URL::temporarySignedRoute('academy.player', now()->subMinute(), ['id' => $first->id]);
        $this->get(parse_url($old, PHP_URL_PATH).'?'.parse_url($old, PHP_URL_QUERY))->assertForbidden();
    }
}
