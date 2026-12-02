<?php

namespace App\Support\Imports;

/**
 * An import that brings money balances at the cut-over date (accounts, open invoices,
 * client credit, creditors, cash waiting to be banked). Once the company goes live these
 * are locked: corrections go through the normal screens. docs/company-setup.md
 */
interface OpeningBalance
{
}
