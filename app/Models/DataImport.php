<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Excel upload of any kind (employees, clients, opening invoices ...), checked in a
 * preview and saved on confirm. See App\Support\Imports\ImportRunner.
 */
class DataImport extends Model
{
    public const PREVIEWED = 'previewed';
    public const COMPLETED = 'completed';

    protected $fillable = [
        'type', 'user_id', 'original_name', 'stored_path', 'status', 'options',
        'total_rows', 'valid_rows', 'error_rows', 'warning_rows', 'created_count', 'skipped_count',
        'created_ids', 'expected_total', 'actual_total', 'completed_at',
    ];

    protected $casts = [
        'options' => 'array',
        'created_ids' => 'array',
        'expected_total' => 'float',
        'actual_total' => 'float',
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** One of the upload form's own fields, e.g. option('approver_id'). */
    public function option(string $key, mixed $default = null): mixed
    {
        return ($this->options ?? [])[$key] ?? $default;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::COMPLETED;
    }
}
