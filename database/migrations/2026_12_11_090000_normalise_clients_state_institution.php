<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * clients.state_institution held '1', '0', null and the odd 'yes': the client form saved
 * '1' or null, the importer '1' or '0', and the client list only counted null as standard,
 * so imported standard clients were in neither tab. Now: '1' = state institution,
 * '0' = standard (App\Support\ClientType).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('clients')->whereIn(DB::raw('LOWER(TRIM(state_institution))'), ['1', 'yes', 'y', 'true', 'on'])->update(['state_institution' => '1']);
        DB::table('clients')->where(fn ($q) => $q->whereNull('state_institution')->orWhere('state_institution', '<>', '1'))->update(['state_institution' => '0']);
    }

    public function down(): void
    {
        // Nothing to undo: '0' and null both meant standard.
    }
};
