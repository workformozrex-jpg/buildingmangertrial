<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Invoice numbers are unique within each issuing company (each GSTIN keeps its own series),
 *    so two companies may both use "Inv/26-27/12/001".
 * 2. Issuing an invoice and emailing it are tracked separately: a failed email leaves the invoice issued
 *    and shows "Email failed" so it can be sent again without raising a new invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $default = DB::table('lessors')->where('is_default', true)->value('id') ?? DB::table('lessors')->min('id');
        if ($default) {
            DB::table('invoices')->whereNull('lessor_id')->update(['lessor_id' => $default]);
        }
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropUnique('invoices_invoice_no_unique');
            $t->unique(['lessor_id', 'invoice_no']);
            $t->index('invoice_no');
            $t->string('email_status', 10)->nullable()->after('sent_at'); // null = not emailed yet | sent | failed
            $t->timestamp('emailed_at')->nullable()->after('email_status');
        });

        // Backfill from the email log: the latest invoice email of each invoice decides.
        $latest = DB::table('reminder_logs')->where('type', 'invoice')->whereNotNull('invoice_id')
            ->select('invoice_id', DB::raw('MAX(id) as id'))->groupBy('invoice_id')->pluck('id');
        DB::table('reminder_logs')->whereIn('id', $latest)->orderBy('id')->each(function ($log) {
            DB::table('invoices')->where('id', $log->invoice_id)->update([
                'email_status' => $log->status === 'sent' ? 'sent' : 'failed',
                'emailed_at' => $log->status === 'sent' ? $log->created_at : null,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropColumn(['email_status', 'emailed_at']);
            $t->dropIndex(['invoice_no']);
            $t->dropUnique(['lessor_id', 'invoice_no']);
            $t->unique('invoice_no');
        });
    }
};
