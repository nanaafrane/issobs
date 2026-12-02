<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opening balances of a company moving to ISSOBS (Company setup › Import data).
 *
 * invoices (origin = 'opening'): one per invoice still open in the old system.
 *   total = what is still owed, so outstanding = total - SUM(allocations.settled) holds as
 *   for any invoice. The rest is for the record and for receipts:
 *   legacy_number        the old system's invoice number ("INV-0453", or "B/F" for a balance)
 *   original_total       the invoice as first raised
 *   paid_before_golive   money received in the old system
 *   wht_before_golive / vat7_before_golive / wht_certificate_ref
 *                        tax the client already withheld, and the WHT certificate number
 *                        (blank = certificate still to collect)
 *   wht_expected / vat7_expected
 *                        tax still to be withheld when the client pays (pre-fills the receipt)
 *
 * receipts (origin = 'opening'): client credit (money paid ahead) brought from the old system.
 *   No money fields: it is not cash received in ISSOBS. opening_amount = the credit brought in,
 *   unapplied_amount = what is left of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'origin')) {
                $table->string('origin', 20)->nullable()->index();
                $table->string('legacy_number', 60)->nullable()->index();
                $table->decimal('original_total', 15, 2)->nullable();
                $table->decimal('paid_before_golive', 15, 2)->nullable();
                $table->decimal('wht_before_golive', 15, 2)->nullable();
                $table->decimal('vat7_before_golive', 15, 2)->nullable();
                $table->string('wht_certificate_ref', 60)->nullable();
                $table->decimal('wht_expected', 15, 2)->nullable();
                $table->decimal('vat7_expected', 15, 2)->nullable();
                $table->string('opening_note', 255)->nullable();
                $table->unsignedBigInteger('import_id')->nullable()->index();
            }
        });

        Schema::table('receipts', function (Blueprint $table) {
            if (! Schema::hasColumn('receipts', 'origin')) {
                $table->string('origin', 20)->nullable()->index();
                $table->decimal('opening_amount', 15, 2)->nullable();
                $table->unsignedBigInteger('import_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['origin']);
            $table->dropIndex(['legacy_number']);
            $table->dropIndex(['import_id']);
            $table->dropColumn(['origin', 'legacy_number', 'original_total', 'paid_before_golive', 'wht_before_golive',
                'vat7_before_golive', 'wht_certificate_ref', 'wht_expected', 'vat7_expected', 'opening_note', 'import_id']);
        });
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex(['origin']);
            $table->dropIndex(['import_id']);
            $table->dropColumn(['origin', 'opening_amount', 'import_id']);
        });
    }
};
