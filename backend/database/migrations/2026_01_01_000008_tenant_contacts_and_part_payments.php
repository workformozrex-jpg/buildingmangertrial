<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - tenants.contacts: more contact persons for a tenant (name, designation, phone, email, copy on invoices).
 * - Electricity bills paid in parts (electricity_payments), from a bank account or to a partner.
 * - Security deposits received in parts (deposit_receipts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->json('contacts')->nullable()->after('email');
        });

        Schema::create('electricity_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('electricity_bill_id')->constrained()->cascadeOnDelete();
            $t->date('paid_on');
            $t->decimal('amount', 12, 2);
            $t->enum('mode', ['cash', 'bank', 'upi', 'cheque'])->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reference', 100)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('electricity_bills', function (Blueprint $t) {
            $t->decimal('amount_paid', 12, 2)->default(0)->after('amount');
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE electricity_bills MODIFY status ENUM('unpaid','partly_paid','invoiced','paid') NOT NULL DEFAULT 'unpaid'");
        }

        Schema::create('deposit_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('security_deposit_id')->constrained()->cascadeOnDelete();
            $t->date('received_on');
            $t->decimal('amount', 12, 2);
            $t->enum('mode', ['cash', 'bank', 'upi', 'cheque'])->nullable();
            $t->string('reference', 100)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('security_deposits', function (Blueprint $t) {
            $t->decimal('amount_received', 12, 2)->default(0)->after('amount');
        });

        // Existing records: a paid electricity bill and a received deposit become one payment for the full amount.
        $now = now();
        DB::table('electricity_bills')->where('status', 'paid')->orderBy('id')->each(function ($b) use ($now) {
            DB::table('electricity_payments')->insert(['electricity_bill_id' => $b->id, 'paid_on' => $b->paid_on ?? $b->billing_month, 'amount' => $b->amount, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('electricity_bills')->where('id', $b->id)->update(['amount_paid' => $b->amount]);
        });
        DB::table('security_deposits')->whereNotNull('received_on')->where('amount', '>', 0)->orderBy('id')->each(function ($d) use ($now) {
            DB::table('deposit_receipts')->insert(['security_deposit_id' => $d->id, 'received_on' => $d->received_on, 'amount' => $d->amount, 'mode' => $d->mode, 'reference' => $d->reference, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('security_deposits')->where('id', $d->id)->update(['amount_received' => $d->amount]);
        });
    }

    public function down(): void
    {
        Schema::table('security_deposits', fn (Blueprint $t) => $t->dropColumn('amount_received'));
        Schema::dropIfExists('deposit_receipts');
        Schema::table('electricity_bills', fn (Blueprint $t) => $t->dropColumn('amount_paid'));
        Schema::dropIfExists('electricity_payments');
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('contacts'));
    }
};
