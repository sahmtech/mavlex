<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class AcademyVideo extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function section()
    {
        return $this->belongsTo(AcademySection::class, 'section_id');
    }

    /**
     * The address of the provider's player, for an iframe.
     */
    public function embedUrl(): string
    {
        if ($this->provider === 'vimeo') {
            $query = array_filter(['h' => $this->video_hash, 'autoplay' => 1, 'dnt' => 1]);

            return 'https://player.vimeo.com/video/'.$this->video_id.'?'.http_build_query($query);
        }

        return 'https://www.youtube-nocookie.com/embed/'.$this->video_id.'?'.http_build_query([
            'autoplay' => 1, 'rel' => 0, 'modestbranding' => 1, 'playsinline' => 1,
        ]);
    }

    public function thumbnail(): ?string
    {
        if ($this->thumbnail_url) {
            return $this->thumbnail_url;
        }

        return $this->provider === 'youtube' ? 'https://i.ytimg.com/vi/'.$this->video_id.'/hqdefault.jpg' : null;
    }
}
