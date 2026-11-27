<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A permission a role gives; department_id set = only to holders in that department. */
class RolePermission extends Model
{
    protected $table = 'role_permission';

    protected $fillable = ['role_id', 'department_id', 'permission_id', 'scope'];

    public function permission()
    {
        return $this->belongsTo(Permission::class);
    }
}
