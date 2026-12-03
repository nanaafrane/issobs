<?php

namespace App\Services\Receipts;

use App\Models\Department;
use App\Models\Role;
use App\Models\category;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Receipt;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Approval routing and client payment-category rules, in one place so the
 * single-invoice and multi-invoice receipt screens behave the same.
 */
class ReceiptWorkflow
{
    /**
     * Where a new receipt starts, by the maker's permissions (docs/access-control.md):
     *  - receipts.approve_ho (the Finance Manager): approved at head office straight away.
     *  - receipts.approve_branch (branch managers): branch approved, head office pending with $staff.
     *  - branch staff (may make receipts for their offices only): branch + collector pending,
     *    assigned to $staff (a branch approver for their office).
     *  - anyone else (head-office accounts staff): head office pending.
     */
    public function applyApproval(Receipt $receipt, $staff = null): void
    {
        $user = Auth::user();
        $userId = $user?->id;

        if (self::isHeadOfficeApprover($user)) {
            $receipt->ho_status = 'approved';
            $receipt->user_id2 = $userId;
            $receipt->ho_date = now();

            return;
        }
        if ($user?->canDo('receipts.approve_branch')) {
            $receipt->ho_status = 'pending';
            $receipt->user_id2 = $staff;
            $receipt->bran_status = 'approved';
            $receipt->user_id1 = $userId;
        } elseif ($user && self::isBranchStaff($user)) {
            $receipt->bran_status = 'pending';
            $receipt->user_id1 = $staff;
            $receipt->coll_status = 'pending';
        }

        // Anyone else (e.g. head-office accounts staff): still needs the Finance Manager.
        // Without this the receipt had no status and never reached the approvals inbox.
        if (! $receipt->ho_status) {
            $receipt->ho_status = 'pending';
        }
    }

    /**
     * An edited receipt. The Finance Manager / a Director: the edit takes effect at once
     * (approved). Anyone else: the changed amounts must be approved again at head office,
     * so an approval can never carry over to figures the approver did not see.
     */
    public function applyEditApproval(Receipt $receipt): void
    {
        $user = Auth::user();
        if (self::isHeadOfficeApprover($user)) {
            if ($receipt->ho_status !== 'approved') {
                $receipt->ho_status = 'approved';
                $receipt->user_id2 = $user->id;
                $receipt->ho_date = now();
            }

            return;
        }

        if ($receipt->ho_status === 'approved' || ! $receipt->ho_status) {
            $receipt->ho_status = 'pending';
            $receipt->ho_date = null;
        }
    }

    /** Head-office approvers (receipts.approve_ho): their receipts and edits need no approval. */
    public static function isHeadOfficeApprover($user): bool
    {
        return $user && ($user->canDo('receipts.approve_ho') || \App\Support\Access\HeadOffice::isApprover($user));
    }

    /** Makes receipts for their own offices only: their receipts go to a branch approver first. */
    public static function isBranchStaff($user): bool
    {
        $scope = \App\Support\Access\Access::for($user)->scope('receipts.create');

        return $scope !== null && $scope !== \App\Support\Access\Access::ALL;
    }

    /**
     * Who a new receipt by $user can be sent to: a branch approver for their office (branch
     * staff), or a head-office approver (branch approvers). Head office sends to no one.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\User>
     */
    public static function approversFor($user): \Illuminate\Support\Collection
    {
        if (! $user || self::isHeadOfficeApprover($user)) {
            return collect();
        }
        if ($user->canDo('receipts.approve_branch')) {
            return \App\Support\Access\Access::holders('receipts.approve_ho');
        }
        if (self::isBranchStaff($user)) {
            return \App\Support\Access\Access::holders('receipts.approve_branch', $user->field_id ? (int) $user->field_id : null)
                ->reject(fn ($u) => $u->id === $user->id)->values();
        }

        return collect();
    }

    /** Only receipts approved at head office reach the bank accounts and Bank Deposit. */
    public static function isApproved(Receipt $receipt): bool
    {
        return $receipt->ho_status === 'approved';
    }

    /**
     * Payment-promptness category for the client for the invoice's month
     * (A: paid in the invoice month or earlier; B: 1st-9th of next month;
     * C: 10th-15th; D: 16th-25th). When one already exists for that month it
     * is left alone on a new receipt, and re-graded when a receipt is edited
     * (its date may have changed) — same as the old create/edit screens.
     *
     * @return bool true if a category was assigned or re-graded
     */
    public function assignCategory(Receipt $receipt, Invoice $invoice, bool $updateExisting = false): bool
    {
        if (! $invoice->invoice_month || ! $receipt->receipt_month) {
            return false;
        }

        $inv = Carbon::parse($invoice->invoice_month);
        $rec = Carbon::parse($receipt->receipt_month);

        $existing = category::where('client_id', $receipt->client_id)
            ->whereYear('category_month', $inv->year)
            ->whereMonth('category_month', $inv->month)
            ->first();
        if ($existing && ! $updateExisting) {
            return false;
        }

        $name = null;
        if ($rec->isSameMonth($inv) || $rec->lt($inv)) {
            $name = 'Category A';
        } elseif ($rec->isSameMonth($inv->copy()->addMonth())) {
            $name = match (true) {
                $rec->day <= 9 => 'Category B',
                $rec->day <= 15 => 'Category C',
                $rec->day <= 25 => 'Category D',
                default => null,
            };
        }

        if (! $name) {
            return false;
        }

        $category = $existing ?? new category();
        $category->name = $name;
        $category->client_id = $receipt->client_id;
        $category->user_id = Auth::id();
        $category->category_month = $invoice->invoice_month;
        $category->save();

        $client = Client::find($receipt->client_id);
        if ($client) {
            $client->category_id = $category->id;
            $client->category_name = $name;
            $client->category_month = $invoice->invoice_month;
            $client->user_id = Auth::id();
            $client->save();
        }

        return true;
    }
}
