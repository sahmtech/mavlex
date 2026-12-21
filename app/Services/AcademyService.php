<?php

namespace App\Services;

use App\AcademySection;
use App\AcademyVideo;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

/**
 * The academy: reads YouTube and Vimeo links, checks that they may play inside another site, and lists the lessons for the apps.
 */
class AcademyService
{
    /** How long the player address given to an app stays valid */
    public const PLAYER_HOURS = 12;

    /**
     * The provider and the video of a link, or null when it is not a YouTube or Vimeo video.
     *
     * @return array{provider: string, video_id: string, video_hash: ?string}|null
     */
    public function parse(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }

        $parts = parse_url($url);
        $host = strtolower(preg_replace('/^(www\.|m\.|music\.)/i', '', $parts['host'] ?? ''));
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);

        if (in_array($host, ['youtube.com', 'youtube-nocookie.com', 'youtu.be'], true)) {
            $id = null;
            if ($host === 'youtu.be') {
                $id = explode('/', $path)[0];
            } elseif (isset($query['v']) && is_string($query['v'])) {
                $id = $query['v'];
            } elseif (preg_match('~^(shorts|embed|live|v)/([^/]+)~', $path, $m)) {
                $id = $m[2];
            }

            return $id !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)
                ? ['provider' => 'youtube', 'video_id' => $id, 'video_hash' => null]
                : null;
        }

        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true)) {
            $segments = explode('/', $path);
            foreach ($segments as $i => $segment) {
                if (preg_match('/^\d{5,12}$/', $segment)) {
                    $hash = $query['h'] ?? ($segments[$i + 1] ?? null);

                    return [
                        'provider' => 'vimeo',
                        'video_id' => $segment,
                        'video_hash' => is_string($hash) && preg_match('/^[A-Za-z0-9]{6,40}$/', $hash) ? $hash : null,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Asks the provider about the video: its title and picture, and whether it may play inside another site.
     * When the provider cannot be reached the video is accepted with what is known.
     *
     * @return array{error: ?string, title: ?string, thumbnail: ?string}
     */
    public function inspect(array $video): array
    {
        if ($video['provider'] === 'vimeo') {
            $link = 'https://vimeo.com/'.$video['video_id'].($video['video_hash'] ? '/'.$video['video_hash'] : '');
            $endpoint = 'https://vimeo.com/api/oembed.json';
        } else {
            $link = 'https://www.youtube.com/watch?v='.$video['video_id'];
            $endpoint = 'https://www.youtube.com/oembed';
        }

        try {
            $response = Http::withOptions(['connect_timeout' => 3])->timeout(6)->acceptJson()
                ->get($endpoint, ['url' => $link, 'format' => 'json']);
        } catch (\Throwable $e) {
            return ['error' => null, 'title' => null, 'thumbnail' => null];
        }

        if (in_array($response->status(), [401, 403], true)) {
            return ['error' => 'academy.embed_blocked', 'title' => null, 'thumbnail' => null];
        }
        if (in_array($response->status(), [400, 404], true)) {
            return ['error' => 'academy.video_missing', 'title' => null, 'thumbnail' => null];
        }
        if (! $response->successful()) {
            return ['error' => null, 'title' => null, 'thumbnail' => null];
        }

        $title = $response->json('title');
        $thumbnail = $response->json('thumbnail_url');

        return [
            'error' => null,
            'title' => is_string($title) ? mb_substr($title, 0, 200) : null,
            'thumbnail' => is_string($thumbnail) && str_starts_with($thumbnail, 'https://') ? mb_substr($thumbnail, 0, 500) : null,
        ];
    }

    /**
     * The active sections that have active videos, for the apps.
     */
    public function catalog(): array
    {
        $expires = now()->addHours(self::PLAYER_HOURS);

        return AcademySection::where('is_active', true)->ordered()
            ->with(['videos' => fn ($q) => $q->where('is_active', true)])
            ->get()
            ->filter(fn ($section) => $section->videos->isNotEmpty())
            ->map(fn ($section) => [
                'id' => $section->id,
                'name' => $section->name,
                'videos' => $section->videos->map(fn (AcademyVideo $video) => [
                    'id' => $video->id,
                    'title' => $video->title,
                    'description' => $video->description,
                    'provider' => $video->provider,
                    'thumbnail' => $video->thumbnail(),
                    'player_url' => URL::temporarySignedRoute('academy.player', $expires, ['id' => $video->id]),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
