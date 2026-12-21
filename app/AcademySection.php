<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class AcademySection extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function videos()
    {
        return $this->hasMany(AcademyVideo::class, 'section_id')->orderBy('sort_order')->orderBy('id');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
