<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company settings: who this install belongs to and how its documents are numbered
 * (App\Support\Company). Until now these were typed into the code and the prints.
 *
 * On an install that already has data (the first company, First Watch), the values
 * its prints and documents have always shown are saved here, so nothing it prints
 * changes. A new company's install starts empty and is filled in on the settings page.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_settings')) {
            Schema::create('company_settings', function (Blueprint $table) {
                $table->string('key', 60)->primary();
                $table->text('value')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (DB::table('company_settings')->exists() || ! $this->hasData()) {
            return;
        }

        $now = now();
        $values = [
            'legal_name' => 'FIRST WATCH SECURITY SERVICE LIMITED',
            'short_name' => 'FIRST WATCH SECURITY SERVICES',
            'address' => "P.O.BOX AN 18529, GPS : GA-105-4850,\nBOUNDARY ROAD, ACCRA NORTH.",
            'phone' => '+233(0) 560 027 411',
            'email' => 'info@firstwatchsecgh.com',
            'invoice_email' => 'invoice.firstwatchsecgh@gmail.com',
            'website' => '',
            'tin' => '',
            'momo_number' => '0555062422',
            'momo_name' => 'FIRST WATCH SECURITY SERVICES LIMITED',
            'logo' => '',
            'employee_prefix' => 'FWSS',
            'invoice_prefix' => 'FWSSi',
            'receipt_prefix' => 'FWSSR',
            'prefixes_saved' => '1',
        ];
        DB::table('company_settings')->insert(array_map(
            fn ($key, $value) => ['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now],
            array_keys($values), $values,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }

    private function hasData(): bool
    {
        foreach (['employees', 'invoices', 'receipts', 'clients'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                return true;
            }
        }

        return false;
    }
};
