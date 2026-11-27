<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Field::managedIds() used to treat office 3 (Tema) as always including office 7 (Shai Hills),
 * "in case the sub-office link was never set". Sub-offices now come only from
 * fields.parent_field_id, so set that link where the code assumed it: office 7 becomes a
 * sub-office of office 3 when it has no parent yet and 3 is a main office.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tema = DB::table('fields')->where('id', 3)->first();
        $shai = DB::table('fields')->where('id', 7)->first();
        if ($tema && $shai && $tema->parent_field_id === null && $shai->parent_field_id === null) {
            DB::table('fields')->where('id', 7)->update(['parent_field_id' => 3]);
        }
    }

    public function down(): void
    {
        // Leave the link: it is what the code relied on before.
    }
};
