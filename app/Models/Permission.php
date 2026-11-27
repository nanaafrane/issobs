<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One "<module>.<action>" from config/modules.php. */
class Permission extends Model
{
    protected $fillable = ['key', 'module', 'action', 'label'];
}
