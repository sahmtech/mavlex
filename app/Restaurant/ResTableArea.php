<?php

namespace App\Restaurant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A place of a branch where tables stand: hall, terrace, family section...
 */
class ResTableArea extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public function tables()
    {
        return $this->hasMany(ResTable::class, 'area_id');
    }

    /** The name in the language of the page, or the Arabic one when there is no English name */
    public function getDisplayNameAttribute()
    {
        return app()->getLocale() == 'ar' || empty($this->name_en) ? $this->name_ar : $this->name_en;
    }

    /** The places of a branch, or of every branch, for a dropdown: [id => name] */
    public static function forDropdown($business_id, $location_id = null)
    {
        return self::where('business_id', $business_id)
            ->when($location_id, fn ($q) => $q->where('location_id', $location_id))
            ->orderBy('name_ar')
            ->get()
            ->mapWithKeys(fn ($area) => [$area->id => $area->display_name]);
    }
}
