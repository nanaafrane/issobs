<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
// use App\Models\employee;

class Salary extends Model
{
    //
    protected $fillable = [
        'salary_month',
        'approval_date',
        'employee_id',
        'field_id',
        'department_id',
        'role_id',
        'client_id',
        'location',
        'shift',
        'account_number',
        'bank_id',
        'branch',
        'payment_type',
        'status1',
        'status2',
        'hubtel_id',
        'payment_status',
        'hold_reason',
        'basic_salary',
        'allowances',
        'airtime_allowance',
        'overtime',
        'reimbursements',
        'transport_allowance',
        'ssnit_tier2_5d',
        'ssnit_tier2_5',
        'tax',
        'ssnit_tier1_0_5',
        'welfare',
        'maintenance',
        'absent',
        'boot',
        'iou',
        'hostel',
        'insurance',
        'reprimand',
        'scouter',
        'raincoat',
        'meal',
        'loan',
        'walkin',
        'amnt_ded_cof_start_date',
        'other_deductions',
        'gross_salary',
        'total_deductions',
        'net_salary',
        'ssnit_comp_cont_13',
        'ssnit_tobe_paid13_5',
        'cost_to_company',
        'user_id',
        'user_id1',
        'user_id2',

        
    ];

    /**
     * What clients and creditors paid of this salary, once looked up (App\Support\SalaryBalance).
     * Not a column.
     */
    public ?array $others = null;

    /** Part (or all) of the net somebody else paid the guard: a client, or a creditor (a director). */
    public function paidByOthers(): float
    {
        if ($this->others === null) {
            \App\Support\SalaryBalance::load([$this]);
        }

        return $this->others['amount'];
    }

    /** Part (or all) of the net a client paid the guard, with a receipt. */
    public function clientPaid(): float
    {
        $this->paidByOthers();

        return $this->others['client'];
    }

    /** What the company pays: the net less what clients and creditors paid. */
    public function toPay(): float
    {
        return max(0.0, round((float) $this->net_salary - $this->paidByOthers(), 2));
    }

    /**
     * Priority is taken from this salary's own snapshot (client / field / location) and
     * frozen once paid, so past payroll keeps showing why someone was paid first.
     */
    protected static function booted(): void
    {
        // A receipt may be waiting for this salary (pay salary with a receipt before the
        // month's salaries were generated): it is paid with that receipt now.
        static::created(function (self $salary) {
            try {
                app(\App\Services\Receipts\ReceiptSalaries::class)->linkSalary($salary);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Pay salary with receipt: salary ' . $salary->id . ' not linked: ' . $e->getMessage());
            }
        });

        // Net worked out for the first time: a receipt line that waited for it is paid now.
        static::updated(function (self $salary) {
            if ($salary->net_salary !== null && $salary->wasChanged('net_salary') && $salary->getOriginal('net_salary') === null) {
                try {
                    app(\App\Services\Receipts\ReceiptSalaries::class)->linkSalary($salary);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Pay salary with receipt: salary ' . $salary->id . ' not linked: ' . $e->getMessage());
                }
            }
        });

        // Net lowered to (or below) what others already paid: nothing is left for the pay list.
        static::updated(function (self $salary) {
            if ($salary->payment_status === 'pending' && $salary->wasChanged(['net_salary', 'payment_status'])) {
                \App\Support\SalaryBalance::settleIfCovered($salary);
            }
        });

        static::saving(function (self $salary) {
            if (in_array($salary->getOriginal('payment_status'), \App\Support\PayPriority::FROZEN_STATUSES, true)) {
                return;
            }
            if (! $salary->exists || $salary->isDirty(['client_id', 'field_id', 'location', 'employee_id'])) {
                $gender = $salary->employee_id
                    ? \Illuminate\Support\Facades\DB::table('employees')->where('id', $salary->employee_id)->value('gender')
                    : null;
                [$salary->pay_priority, $salary->pay_priority_reason] = \App\Support\PayPriority::evaluate(
                    $salary->client_id, $salary->field_id, $salary->location, $gender
                );
            }
        });
    }

    protected $casts = [
        'salary_month' => 'date',
        'approval_date' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(employee::class); 
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function user1()
    {
        return $this->belongsTo(User::class, 'user_id1');
    }

    public function user2()
    {
        return $this->belongsTo(User::class, 'user_id2');
    }

    public function field()
    {
        return $this->belongsTo(Field::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }   

    /** His role as the salary was made, else (older salaries) as it is now. */
    public function roleName(): string
    {
        return (string) ($this->role?->name ?: $this->employee?->role?->name);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    } 

    
    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function paymentInfo()
    {
        return $this->hasOneThrough(PaymentInfo::class, Employee::class, 'id', 'employee_id', 'employee_id', 'id');
    }


    public function category($categories, $salary)
    {

        foreach ($categories as $category) {

            if ($salary->client_id == $category->client_id) 
            {
                return $category->name;
            }
        }
    }


}
