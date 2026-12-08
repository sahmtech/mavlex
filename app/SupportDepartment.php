<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SupportDepartment extends Model
{
    protected $guarded = ['id'];

    public function assignee()
    {
        return $this->hasOne(SupportDepartmentUser::class, 'department_id');
    }

    public function tickets()
    {
        return $this->hasMany(SupportTicket::class, 'department_id');
    }
}
