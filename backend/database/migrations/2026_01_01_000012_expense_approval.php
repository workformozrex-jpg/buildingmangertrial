<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every expense needs an admin's approval before it counts or can be paid. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $t) {
            $t->string('approval_status', 12)->default('pending')->after('payment_status'); // pending | approved | rejected
            $t->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete(); // also who rejected
            $t->timestamp('approved_at')->nullable()->after('approved_by');
            $t->string('rejection_reason', 500)->nullable()->after('approved_at');
            $t->json('pending_payment')->nullable()->after('rejection_reason'); // "already paid" entered by the person lodging it, recorded on approval
            $t->index(['approval_status']);
        });
        // Expenses entered before this change are treated as approved.
        DB::table('expenses')->update(['approval_status' => 'approved', 'approved_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approved_by');
            $t->dropIndex(['approval_status']);
            $t->dropColumn(['approval_status', 'approved_at', 'rejection_reason', 'pending_payment']);
        });
    }
};
