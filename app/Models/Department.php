<?php

namespace App\Models;

use App\Models\Concerns\HasStableKey;
use Illuminate\Database\Eloquent\Model;

/**
 * A department. Code refers to the standard ones by key (Department::HR), never by ID or
 * name: see App\Support\Organisation and docs/organisation.md.
 */
class Department extends Model
{
    use HasStableKey;

    public const SYSTEM = 'system';
    /** Self-registered users, who see only the login page until placed. */
    public const GUEST = 'guest';
    public const ACCOUNTS = 'accounts';
    public const HR = 'hr';
    public const OPERATIONS = 'operations';
    /** The field offices. */
    public const ADMINISTRATION = 'administration';

    // "key" is not fillable on purpose: forms never set it.
    protected $fillable = [
        'name'
    ];
}
