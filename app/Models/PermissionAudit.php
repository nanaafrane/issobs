<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A change to what a role or a user can do: who made it, and the grants before and after. */
class PermissionAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['changed_by', 'subject_type', 'subject_id', 'before', 'after'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
