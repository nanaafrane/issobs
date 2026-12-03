<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One hire, termination, re-instatement or office transfer. See App\Support\EmployeeMovements. */
class EmployeeMovement extends Model
{
    protected $guarded = ['id'];

    /**
     * Attendance follows HR movements by date (App\Support\Attendance\Employment). When a
     * waiting termination's last day moves (the first "T" on the sheet moved), the guard's
     * status date and posting move with it.
     */
    protected static function booted(): void
    {
        static::saved(function (self $m) {
            \App\Support\Attendance\Employment::flush();
            if ($m->type === \App\Support\EmployeeMovements::TERMINATION && $m->wasChanged('effective_date') && ! $m->wasRecentlyCreated
                && in_array($m->status, [\App\Support\EmployeeMovements::PENDING, \App\Support\EmployeeMovements::APPROVED], true)) {
                $e = $m->employee;
                if ($e && $e->status === 'Terminated' && $m->effective_date) {
                    $e->status_date = $m->effective_date->toDateString();
                    $e->save();
                }
            }
        });
        static::deleted(fn () => \App\Support\Attendance\Employment::flush());
    }

    protected $casts = [
        'effective_date' => 'date',
        'date_estimated' => 'boolean',
        'requested_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(employee::class);
    }

    public function field()
    {
        return $this->belongsTo(Field::class);
    }

    public function fromField()
    {
        return $this->belongsTo(Field::class, 'from_field_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
