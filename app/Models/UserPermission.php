<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One user's exception to their role: allow (with a scope) or deny. */
class UserPermission extends Model
{
    public const ALLOW = 'allow';
    public const DENY = 'deny';

    protected $table = 'user_permission';

    protected $fillable = ['user_id', 'permission_id', 'effect', 'scope', 'granted_by'];

    public function permission()
    {
        return $this->belongsTo(Permission::class);
    }
}
