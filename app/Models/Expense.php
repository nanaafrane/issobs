<?php

namespace App\Models;

use App\Models\Concerns\HasApprovalStages;
use App\Support\Access\Access;
use App\Support\Access\Reach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One expense: what was spent, where, on what, and where it stands. docs/expenses.md
 *
 *  stages        1 recorded, 2 branch review, 3 head office (HasApprovalStages), decided by whoever
 *                holds approve_branch / approve_ho for Expenses on the Access screen. Whoever recorded
 *                or changed it leaves it to another approver when there is one (needsSomeoneElse()).
 *  source        what made it (SOURCES), or empty when typed in. A made entry is changed at its source.
 *  payment_id    the payment that paid it; creditor_entry_id: a creditor paid it for the company
 *  expense_date  the day it happened: every report goes by this
 */
class Expense extends Model
{
    /** Whose approve_branch / approve_ho decide its approval stages. */
    public const APPROVAL_MODULE = 'expenses';

    use SoftDeletes;
    use HasApprovalStages {
        canActOnStage as private permittedOnStage;
    }

    /** source_type => [what it is, route of its page]. */
    public const SOURCES = [
        'maintenance' => ['Vehicle maintenance', 'fleet.maintenance.edit'],
        'overtime' => ['Overtime pay-out', 'overtime.payouts.show'],
        'fuel' => ['Fuel pay-out', 'fleet.fuel.payouts.show'],
        'salary' => ['Salary payment', 'pay-list.show'],
        'creditor' => ['Creditor entry', 'creditors.entry'],
    ];

    /** Where an entry stands: exactly one of these (statusKey() in PHP, STATUS_SQL in queries). */
    public const STATUSES = [
        'waiting'  => 'Waiting for approval',
        'unpaid'   => 'Approved, to pay',
        'paid'     => 'Paid',
        'rejected' => 'Rejected',
    ];

    public const STATUS_SQL = "CASE WHEN expenses.payment_id IS NOT NULL OR expenses.creditor_entry_id IS NOT NULL THEN 'paid'"
        . " WHEN expenses.status_1 = 'rejected' OR expenses.status_2 = 'rejected' OR expenses.status_3 = 'rejected' THEN 'rejected'"
        . " WHEN expenses.status_3 = 'approved' THEN 'unpaid' ELSE 'waiting' END";

    protected $fillable = [
        'description', 'amount', 'expense_date',
        'field_id', 'expense_type_id',
        'user_1', 'status_1', 'date_1',
        'user_2', 'status_2', 'date_2',
        'user_3', 'status_3', 'date_3', 'image',
        'payee', 'reference', 'rejection_reason', 'edited_by', 'source_type', 'source_id',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'date_1' => 'datetime',
        'date_2' => 'datetime',
        'date_3' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $e) => $e->expense_date ??= now()->toDateString());   // reports go by it
    }

    public function type()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function field()
    {
        return $this->belongsTo(Field::class);
    }

    /** The payment that paid this expense (null = not paid yet). */
    public function payment()
    {
        return $this->belongsTo(AccountPayment::class, 'payment_id');
    }

    /** A creditor (e.g. the director) who paid this expense for the company. */
    public function creditorEntry()
    {
        return $this->belongsTo(CreditorEntry::class, 'creditor_entry_id');
    }

    /** Paid from a company account, or by a creditor on the company's behalf. */
    public function isPaid(): bool
    {
        return (bool) $this->payment_id || (bool) $this->creditor_entry_id;
    }

    /** Key in STATUSES; the same rule as STATUS_SQL. */
    public function statusKey(): string
    {
        return match (true) {
            $this->isPaid() => 'paid',
            $this->isRejected() => 'rejected',
            $this->isFullyApproved() => 'unpaid',
            default => 'waiting',
        };
    }

    /** Fully approved and not yet paid. */
    public function scopeAwaitingPayment($q)
    {
        return $q->where('status_3', 'approved')->whereNull('payment_id')->whereNull('creditor_entry_id');
    }

    public function isLockedForPay(): bool
    {
        return $this->isPaid();
    }

    /** Made by another part of the system (a maintenance job, a pay-out…), not typed in. */
    public function isMade(): bool
    {
        return $this->source_type !== null;
    }

    /** ['label' => what made it, 'url' => its page or null if the user cannot open it], or null. */
    public function source(): ?array
    {
        if (! $this->isMade()) {
            return null;
        }
        [$label, $route] = self::SOURCES[$this->source_type] ?? [ucfirst($this->source_type), null];

        return ['label' => $label . ' #' . $this->source_id,
            'url' => $route && $this->source_id && Reach::route($route) ? route($route, $this->source_id) : null];
    }

    /** The recorder until branch review starts, or a head-office approver until it is paid. Made entries: at their source. */
    public function isEditableBy($user): bool
    {
        if (! $user || $this->isPaid() || $this->isMade()) {
            return false;
        }

        return Access::approvesAtHeadOffice($user, self::APPROVAL_MODULE)
            || ((int) $this->user_1 === (int) $user->id && is_null($this->status_2));
    }

    public function isDeletableBy($user): bool
    {
        return $this->isEditableBy($user);
    }

    /** Holds the permission for the stage, and nobody else has to decide it. */
    public function canActOnStage($user, int $stage): bool
    {
        return $this->permittedOnStage($user, $stage) && ! $this->needsSomeoneElse($user, $stage);
    }

    /**
     * Has this user already had a hand in the entry (recorded or changed it, or gave the earlier
     * approval) while someone else also holds the permission to decide this stage? With nobody
     * else, the permission alone decides, so an entry can never get stuck.
     */
    public function needsSomeoneElse($user, int $stage): bool
    {
        $involved = $this->involved($stage);

        return in_array((int) $user->id, $involved, true)
            && array_diff(Access::approverIds(self::APPROVAL_MODULE, $stage, $this->field_id ? (int) $this->field_id : null), $involved) !== [];
    }

    /** @return list<int> who recorded or changed it and, for head office, who gave branch approval */
    public function involved(int $stage): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$this->user_1, $this->edited_by, $stage === 3 ? $this->user_2 : null]))));
    }

    /** Ids of waiting entries this user has permission for but must leave to someone else (the approvals inbox). */
    public static function leftToOthersIds(User $user): array
    {
        return static::query()->where('status_1', 'approved')->whereNull('status_3')
            ->where(fn ($q) => $q->where('user_1', $user->id)->orWhere('edited_by', $user->id)->orWhere('user_2', $user->id))
            ->get(['id', 'field_id', 'user_1', 'user_2', 'edited_by', 'status_1', 'status_2', 'status_3'])
            ->filter(fn (self $e) => ($stage = $e->currentStage()) && $e->needsSomeoneElse($user, $stage))
            ->pluck('id')->all();
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
