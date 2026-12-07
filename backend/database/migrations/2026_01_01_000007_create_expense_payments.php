<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Maintenance bills can be paid in parts. Each part records who paid it:
 * a company bank account of the building, or a partner from their own pocket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $t->date('paid_on');
            $t->decimal('amount', 12, 2);
            $t->enum('mode', ['cash', 'bank', 'upi', 'cheque'])->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reference', 100)->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['expense_id', 'paid_on']);
        });

        Schema::table('expenses', function (Blueprint $t) {
            $t->decimal('amount_paid', 12, 2)->default(0)->after('gst_amount');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE expenses MODIFY payment_status ENUM('unpaid','partly_paid','paid') NOT NULL DEFAULT 'unpaid'");
        }

        // Bills already marked paid become one payment for the full amount, from where they were paid.
        $now = now();
        DB::table('expenses')->where('payment_status', 'paid')->orderBy('id')->each(function ($e) use ($now) {
            $total = (float) $e->amount + (float) $e->gst_amount;
            DB::table('expense_payments')->insert([
                'expense_id' => $e->id, 'paid_on' => $e->expense_date, 'amount' => $total, 'mode' => $e->payment_mode,
                'bank_account_id' => $e->bank_account_id, 'partner_id' => $e->partner_id,
                'recorded_by' => $e->created_by, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('expenses')->where('id', $e->id)->update(['amount_paid' => $total]);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $t) => $t->dropColumn('amount_paid'));
        Schema::dropIfExists('expense_payments');
    }
};
