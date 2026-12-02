<?php

namespace App\Support\Imports;

use App\Models\DataImport;
use App\Models\User;

/** An import with work to do once, after all its rows are saved (inside the same transaction). */
interface AfterImport
{
    public function afterImport(DataImport $import, User $user): void;
}
