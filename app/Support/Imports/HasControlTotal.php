<?php

namespace App\Support\Imports;

/**
 * An import whose rows add up to an amount the user can check against the old system
 * (bank balances, open invoices ...). The upload form asks for the expected total; the
 * preview shows the total of the ready rows and the difference.
 */
interface HasControlTotal
{
    /** E.g. "Total of the opening balances". */
    public function controlLabel(): string;

    /** The amount one ready row adds. */
    public function amountOf(array $result): float;
}
