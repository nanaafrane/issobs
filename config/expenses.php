<?php

return [
    /*
     | A picture of the receipt is required for expenses of this amount (GH₵) and above.
     | Empty: never required. EXPENSE_RECEIPT_FROM=500 in .env.
     */
    'receipt_required_from' => is_numeric(env('EXPENSE_RECEIPT_FROM')) ? (float) env('EXPENSE_RECEIPT_FROM') : null,
];
