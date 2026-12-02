<?php

namespace App\Models;

use App\Models\Concerns\HasStableKey;
use Illuminate\Database\Eloquent\Model;

/**
 * A role. Code refers to the standard ones by key (Role::FINANCE_MANAGER), never by ID or
 * name: see App\Support\Organisation and docs/organisation.md.
 */
class Role extends Model
{
    use HasStableKey;

    public const INVOICE_OFFICER = 'invoice_officer';
    public const FINANCE_MANAGER = 'finance_manager';
    public const MANAGER = 'manager';
    public const ADMIN_ASSISTANT = 'admin_assistant';
    public const OFFICER = 'officer';
    public const DIRECTOR = 'director';
    public const INTERNAL_AUDITOR = 'internal_auditor';
    public const GUARD = 'guard';
    public const DRIVER = 'driver';
    public const RIDER = 'rider';

    // "key" is not fillable on purpose: forms never set it.
    protected $fillable = [
        'name',
        'department_id'
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
