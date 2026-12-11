<?php

namespace App\Models;

use App\Support\Attendance\ShiftReasons;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Overtime extends Model
{
    /** Whose approve_branch / approve_ho decide its approval stages. */
    public const APPROVAL_MODULE = 'overtime';

    use SoftDeletes;

    /** Same list as attendance (see ShiftReasons): Absent / Sick / Off Duty / Pass also mark the named guard. */
    public const REASONS = ShiftReasons::ALL;

    public const STAGE_LABELS = [
        1 => 'Submitted',
        2 => 'Branch Review',
        3 => 'Finance / H.O Approval',
    ];

    protected $fillable = [
        'entry_date', 'shift', 'field_id',
        'absent_employee_id', 'absent_employee_note',
        'client_id', 'client_site_note',
        'ot_employee_id', 'officer_id',
        'reason', 'amount', 'phone_number', 'notes',
        'user_1', 'status_1', 'date_1',
        'user_2', 'status_2', 'date_2',
        'user_3', 'status_3', 'date_3',
        'expense_id',
        'type', 'pay_by', 'pay_note', 'checks',
        'voided_at', 'voided_by', 'void_reason',
    ];

    public const DISBURSE_METHODS = [
        'cash' => 'Cash',
        'momo' => 'MoMo',
        'payroll' => 'With salary',
        'payment' => 'Paid from Bank & cash (before pay-outs)',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'amount' => 'decimal:2',
        'date_1' => 'datetime',
        'date_2' => 'datetime',
        'date_3' => 'datetime',
        'disbursed_at' => 'date',
        'voided_at' => 'datetime',
        'checks' => 'array',
    ];

    /** Type and pay route default from the entry itself (App\Support\OvertimePay). */
    protected static function booted(): void
    {
        static::saving(function (self $o) {
            $o->type = $o->type ?: \App\Support\OvertimePay::guessType($o->absent_employee_id ? (int) $o->absent_employee_id : null, $o->reason);
            $o->pay_by = $o->pay_by ?: 'cash';
        });
    }

    public function typeLabel(): string
    {
        return \App\Support\OvertimePay::TYPES[$this->type] ?? 'Other';
    }

    public function payByLabel(): string
    {
        return \App\Support\OvertimePay::PAY_BY[$this->pay_by ?: 'cash'];
    }

    public function setDisbursedAtAttribute($v): void
    {
        $this->attributes['disbursed_at'] = $v ? \Carbon\Carbon::parse($v)->toDateString() : null;
    }

    public function payout()
    {
        return $this->belongsTo(OvertimePayout::class, 'payout_id');
    }

    /** Approved, not on a pay-out and not paid: money the company owes the guard. */
    public function scopeOwed($q)
    {
        return $q->where('status_3', 'approved')->whereNull('payout_id')->whereNull('disbursed_at');
    }

    /** On a pay-out or already paid: amount, guard and date can no longer change. */
    public function isLockedForPay(): bool
    {
        return (bool) $this->payout_id || (bool) $this->disbursed_at;
    }

    // ---------------------------------------------------------------
    // Relationships
    // ---------------------------------------------------------------

    public function field()
    {
        return $this->belongsTo(Field::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /** The regular/absent guard whose post is being covered (may be null - "SHORTAGE") */
    public function absentEmployee()
    {
        return $this->belongsTo(employee::class, 'absent_employee_id');
    }

    /** The guard who actually worked and is being paid the overtime */
    public function otEmployee()
    {
        return $this->belongsTo(employee::class, 'ot_employee_id');
    }

    /** Supervisor / officer on duty who authorised the entry */
    public function officer()
    {
        return $this->belongsTo(employee::class, 'officer_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_1');
    }

    public function branchReviewer()
    {
        return $this->belongsTo(User::class, 'user_2');
    }

    public function financeApprover()
    {
        return $this->belongsTo(User::class, 'user_3');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    /** What this entry wrote to the attendance sheet (see OvertimeAttendanceSync). */
    public function attendanceLinks()
    {
        return $this->hasMany(OvertimeAttendanceLink::class);
    }

    // ---------------------------------------------------------------
    // Approval helpers (mirrors Expense::currentStage / canActOnStage)
    // ---------------------------------------------------------------

    public function currentStage(): ?int
    {
        if ($this->status_1 !== 'approved') {
            return null;
        }
        if (is_null($this->status_2)) {
            return 2;
        }
        if ($this->status_2 === 'rejected') {
            return null;
        }
        if (is_null($this->status_3)) {
            return 3;
        }

        return null;
    }

    public function isFullyApproved(): bool
    {
        return $this->status_3 === 'approved';
    }

    public function isRejected(): bool
    {
        return in_array('rejected', [$this->status_1, $this->status_2, $this->status_3], true);
    }

    public function approvalTimeline(): array
    {
        $stages = [];
        foreach ([1, 2, 3] as $n) {
            $status = $this->{"status_{$n}"};
            $stages[] = [
                'stage' => $n,
                'label' => self::STAGE_LABELS[$n],
                'status' => $status ?? ($n === 1 ? 'pending' : 'waiting'),
                'date' => $this->{"date_{$n}"},
            ];
        }

        return $stages;
    }

    /**
     * Stage 2 (branch review): whoever holds the module's approve_branch for this record's
     * office, or a head-office approver. Stage 3: head-office approvers (approve_ho).
     * docs/access-control.md
     */
    public function canActOnStage($user, int $stage): bool
    {
        if (! $user) {
            return false;
        }
        $module = static::APPROVAL_MODULE;
        $headOffice = \App\Support\Access\Access::approvesAtHeadOffice($user, $module);

        return match ($stage) {
            2 => $headOffice || \App\Support\Access\Access::for($user)->coversField("$module.approve_branch", $this->field_id ? (int) $this->field_id : null),
            3 => $headOffice,
            default => false,
        };
    }

    /** Finance / H.O has approved it: from then on it is voided, not edited or deleted. */
    public function isFinanceApproved(): bool
    {
        return $this->status_3 === 'approved';
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Edited or deleted on the daily page until Finance approves it: by whoever entered it,
     * whoever may edit (or review) overtime for its office, and head office.
     * On a pay-out or paid: never (take it off the pay-out first).
     */
    public function isEditableBy($user): bool
    {
        if (! $user || $this->trashed() || $this->isVoided() || $this->isLockedForPay() || $this->isFinanceApproved()) {
            return false;
        }
        if (\App\Support\Access\Access::approvesAtHeadOffice($user, static::APPROVAL_MODULE)) {
            return true;
        }
        if ((int) $this->user_1 === (int) $user->id) {
            return true;
        }
        $access = \App\Support\Access\Access::for($user);
        $field = $this->field_id ? (int) $this->field_id : null;

        return $access->coversField(static::APPROVAL_MODULE . '.edit', $field)
            || $access->coversField(static::APPROVAL_MODULE . '.approve_branch', $field);
    }

    /** Approved by Finance and not yet on a pay-out or paid: Finance / H.O can void it. */
    public function isVoidableBy($user): bool
    {
        return $user && ! $this->trashed() && ! $this->isVoided() && $this->isFinanceApproved()
            && ! $this->isLockedForPay()
            && \App\Support\Access\Access::approvesAtHeadOffice($user, static::APPROVAL_MODULE);
    }

    /**
     * Void a Finance-approved entry: kept with who, when and why, then soft deleted so totals,
     * pay-outs and salaries leave it out and the attendance sheet is put back (OvertimeObserver).
     */
    public function voidBy($user, string $reason): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $reason) {
            $this->forceFill(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason]);
            $this->saveQuietly();
            $this->delete();
        });
    }

    // ---------------------------------------------------------------
    // Display helpers
    // ---------------------------------------------------------------

    public function absentLabel(): string
    {
        return $this->absentEmployee?->name ?: ($this->absent_employee_note ?: '-');
    }

    public function clientLabel(): string
    {
        return $this->client?->business_name ?: ($this->client?->name ?: ($this->client_site_note ?: '-'));
    }
}
