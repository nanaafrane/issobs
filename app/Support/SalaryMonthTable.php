<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * The guards table of the Bank month (salariesBankMonth) and Cash / MoMo month
 * (salariesCashMonth) pages, served a page at a time (ServerTable). Same columns and cells
 * as the table the pages printed before; only the rows on screen are drawn.
 *
 * Bank:  0 tick, 1 #, 2 PAY, 3 STAFF ID, 4 STATUS, 5 CATEGORY, 6 NAME, 7 SHIFT, 8 WORKED, 9 FIELD,
 *        10 ROLE, 11 CLIENT, 12 CLIENT INVOICE, 13 LOCATION, 14 BRANCH CODE, 15 BRANCH,
 *        16 ACCOUNT NUMBER, 17 NET SALARY, 18 CREATED BY, 19 UPDATED, 20 UPDATED BY, 21 PERIOD, 22 Action
 * Cash:  the same up to 13 LOCATION, then 14 NET SALARY, 15 CREATED BY, 16 UPDATED, 17 UPDATED BY,
 *        18 PERIOD, 19 ACTION
 */
class SalaryMonthTable
{
    public const PAY = 2;
    public const NAME = 6;
    public const SHIFT = 7;
    public const INVOICE = 12;

    /** Column count of the page's table. */
    public static function columns(bool $bank): int
    {
        return $bank ? 23 : 20;
    }

    /**
     * @return array{0: Collection, 1: callable}  rows for ServerTable, and the cells of one row
     */
    public static function build(Collection $salaries, bool $bank, Collection $categories, array $clientPayments): array
    {
        $payList = PayList::statusMap($salaries);
        $budget = SalaryBudget::map($salaries->where('payment_status', 'pending'));
        SalaryBalance::load($salaries);   // the amount shown and paid is the net less what others paid
        // Unapproved and waiting again: the note shows in the STATUS column.
        $unapproved = SalaryUnapproval::latest($salaries->where('payment_status', 'pending')->pluck('id'));
        $shiftInfo = SalaryShifts::forSalaries($salaries);
        $catNames = $categories->groupBy('client_id')->map(fn ($c) => $c->pluck('name')->implode(' '));
        $levels = ['normal', 'priority', 'urgent'];
        $invOrder = ['paid' => 0, 'paid_late' => 1, 'part' => 2, 'unpaid' => 3, 'none' => 4];
        $byId = $salaries->keyBy('id');

        $client = function ($s) use ($bank) {
            $name = $s->client?->name || $s->client?->business_name ? $s->client?->name . $s->client?->business_name : $s->location;

            return $bank ? strtoupper((string) $name) : (string) $name;
        };

        $rows = $salaries->values()->map(function ($s) use ($bank, $payList, $unapproved, $shiftInfo, $catNames, $levels, $invOrder, $clientPayments, $client) {
            $si = $shiftInfo[$s->id] ?? [];
            $inv = $clientPayments[$s->client_id] ?? null;
            $level = (int) $s->pay_priority;
            $text = [
                2 => 'pay-' . ($levels[$level] ?? 'normal'),
                3 => employee_no($s->employee?->id),
                4 => trim($s->payment_status . ' ' . $s->status2 . ' ' . $s->approval_date?->format('F l d, Y') . ' ' . $s->user2?->name
                    . (isset($unapproved[$s->id]) ? ' ' . $unapproved[$s->id]->note : '')),
                5 => (string) ($catNames[$s->client_id] ?? ''),
                6 => strtoupper((string) $s->employee?->name),
                7 => ServerTable::text(SalaryShifts::badge($si['shift'] ?? null, $si['snapshot'] ?? true, $si['now'] ?? null)),
                8 => ServerTable::text(SalaryShifts::worked($si['worked'] ?? null, $si['shift'] ?? null)),
                9 => strtoupper((string) $s->field?->name),
                10 => $bank ? strtoupper((string) $s->employee?->role?->name) : (string) $s->employee?->role?->name,
                11 => $client($s),
                12 => $inv ? ClientInvoiceStatus::searchKey($inv['status']) : 'inv-noclient',
                13 => strtoupper((string) $s->location),
            ];
            $order = [
                2 => $level,
                7 => $si['shift'] ?? 'zz',
                12 => $inv ? $invOrder[$inv['status']['status']] + ($inv['status']['overdue'] ? 1 : 0) : 9,
            ];
            $tail = [
                'net' => number_format($s->toPay(), 2),
                'by' => (string) $s->user?->name,
                'updated' => $s->updated_at?->format('F l d, Y, H:i A'),
                'updatedBy' => (string) $s->user1?->name,
                'period' => $s->updated_at?->diffForHumans(),
            ];
            $i = 14;
            if ($bank) {
                $text[14] = (string) $s->paymentInfo?->branch_code;
                $text[15] = strtoupper((string) $s->branch);
                $text[16] = (string) $s->account_number;
                $i = 17;
            }
            $text[$i] = $tail['net'];
            $order[$i] = $s->toPay();
            $text[$i + 1] = $tail['by'];
            $text[$i + 2] = (string) $tail['updated'];
            $order[$i + 2] = $s->updated_at?->timestamp ?? 0;
            $text[$i + 3] = $tail['updatedBy'];
            $text[$i + 4] = (string) $tail['period'];
            $order[$i + 4] = $s->updated_at?->timestamp ?? 0;

            return [
                'id' => (int) $s->id,
                'text' => $text,
                'order' => $order,
                'meta' => [
                    'net' => $s->toPay(),
                    'channel' => SalaryFunding::channelOf($s),
                    'status' => (string) $s->payment_status,
                    'list' => $payList[$s->id] ?? '',
                ],
            ];
        });

        $cells = function (array $row, int $number) use ($bank, $byId, $budget, $unapproved, $shiftInfo, $clientPayments, $catNames, $client) {
            $s = $byId[$row['id']];
            $m = $row['meta'];
            $si = $shiftInfo[$s->id] ?? [];
            $inv = $clientPayments[$s->client_id] ?? null;
            $badge = $s->payment_status === 'pending' ? 'bg-label-info' : 'bg-label-success';
            $listBadge = $m['list'] !== ''
                ? '<span class="badge rounded-pill ms-1" style="background:' . ($m['list'] === 'confirmed' ? '#dcfce7;color:#166534' : '#e0e7ff;color:#3730a3') . '">' . e(ucfirst($m['list'])) . '</span>'
                : (isset($budget[$s->id]) ? '<span class="badge rounded-pill ms-1" style="background:#fef3c7;color:#92400e">Budget</span>' : '');
            $out = [
                '<input class="checkBoxes form-check-input" type="checkbox" value="' . $s->id . '" data-net="' . $m['net'] . '" data-channel="' . e($m['channel'])
                    . '" data-status="' . e($m['status']) . '" data-list="' . e($m['list']) . '" />' . $listBadge,
                (string) $number,
                PayPriority::badge($s->pay_priority, $s->pay_priority_reason),
                e(employee_no($s->employee?->id)),
                '<span class="badge ' . $badge . '">' . e($s->payment_status) . '</span> <br> ' . e($s->status2) . ' <br> ' . e($s->approval_date?->format('F l d, Y')) . ' <br> ' . e($s->user2?->name)
                    . SalaryUnapproval::hint($unapproved[$s->id] ?? null),
                e($catNames[$s->client_id] ?? ''),
                e(strtoupper((string) $s->employee?->name)),
                SalaryShifts::badge($si['shift'] ?? null, $si['snapshot'] ?? true, $si['now'] ?? null),
                SalaryShifts::worked($si['worked'] ?? null, $si['shift'] ?? null),
                e(strtoupper((string) $s->field?->name)),
                e($row['text'][10]),
                e($client($s)),
                $inv ? ClientInvoiceStatus::badge($inv['status']) . '<div class="mt-1">' . ClientInvoiceStatus::recordBadge($inv['record']) . '</div>' : '<span class="text-muted small">No client</span>',
                e(strtoupper((string) $s->location)),
            ];
            if ($bank) {
                $out[] = e($s->paymentInfo?->branch_code);
                $out[] = e(strtoupper((string) $s->branch));
                $out[] = e($s->account_number);
                $out[] = number_format($s->toPay(), 2) . SalaryBalance::note($s);
            } else {
                $out[] = 'GH&#x20B5; ' . number_format($s->toPay(), 2) . SalaryBalance::note($s);
            }
            $out[] = e($s->user?->name);
            $out[] = e($s->updated_at?->format('F l d, Y, H:i A'));
            $out[] = e($s->user1?->name);
            $out[] = e($s->updated_at?->diffForHumans());
            $out[] = '<div class="dropdown"><button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown"><i class="icon-base bx bx-dots-vertical-rounded"></i></button>'
                . '<div class="dropdown-menu"><a class="dropdown-item" href="' . e(url('salaries', $s->id)) . '"><i class="icon-base bx bxs-bullseye"></i> view</a>'
                . '<a class="dropdown-item" href="' . e(url('/salaries/' . $s->id . '/edit')) . '"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a></div></div>';

            return $out;
        };

        return [$rows, $cells];
    }

    /** Text columns for a CSV of the rows that match (Excel export of the filtered table). */
    public static function headings(bool $bank): array
    {
        $h = ['#', 'PAY', 'STAFF ID', 'STATUS', 'CATEGORY', 'NAME', 'SHIFT', 'WORKED', 'FIELD', 'ROLE', 'CLIENT', 'CLIENT INVOICE', 'LOCATION'];
        if ($bank) {
            array_push($h, 'BRANCH CODE', 'BRANCH', 'ACCOUNT NUMBER');
        }

        return array_merge($h, ['NET SALARY', 'CREATED BY', 'UPDATED', 'UPDATED BY', 'PERIOD', 'PAID BY OTHERS']);
    }
}
