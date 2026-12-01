<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One bulk employee UPDATE upload (EmployeeBulkUpdateController). New-employee uploads moved
 * to data_imports (App\Models\DataImport, the shared import engine) on 2 Dec 2026; their
 * old rows here (mode = create) are kept but no longer read.
 */
class EmployeeImport extends Model
{
    protected $fillable = [
        'user_id', 'mode', 'approver_id', 'original_name', 'stored_path', 'status', 'total_rows', 'valid_rows',
        'error_rows', 'created_count', 'skipped_count', 'created_ids', 'changes', 'completed_at',
    ];

    protected $casts = [
        'created_ids' => 'array',
        'changes' => 'array',
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
