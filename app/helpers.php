<?php

use App\Support\Company;

/*
| Document numbers and company details, for code and views. The prefixes are the
| company's own (Company setup › Settings). See App\Support\Company.
*/

if (! function_exists('company')) {
    /** A company setting: company('legal_name'), company('phone') ... */
    function company(string $key, ?string $default = null): string
    {
        return Company::get($key, $default);
    }
}

if (! function_exists('employee_no')) {
    /** 45 -> "FWSS 45" */
    function employee_no(int|string|null $id): string
    {
        return Company::employeeNo($id);
    }
}

if (! function_exists('invoice_no')) {
    /** 12 -> "FWSSi12" */
    function invoice_no(int|string|null $id): string
    {
        return Company::invoiceNo($id);
    }
}

if (! function_exists('receipt_no')) {
    /** 7 -> "FWSSR7" */
    function receipt_no(int|string|null $id): string
    {
        return Company::receiptNo($id);
    }
}

if (! function_exists('employee_prefix')) {
    function employee_prefix(): string
    {
        return Company::employeePrefix();
    }
}

if (! function_exists('invoice_prefix')) {
    function invoice_prefix(): string
    {
        return Company::invoicePrefix();
    }
}

if (! function_exists('receipt_prefix')) {
    function receipt_prefix(): string
    {
        return Company::receiptPrefix();
    }
}

if (! function_exists('employee_id_from')) {
    /** "FWSS 45", "fwss45", "45" -> 45; anything else -> null */
    function employee_id_from(?string $value): ?int
    {
        return Company::idFrom($value, 'employee');
    }
}
