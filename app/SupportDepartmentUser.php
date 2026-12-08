<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SupportDepartmentUser extends Model
{
    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(SupportDepartment::class, 'department_id');
    }
}
