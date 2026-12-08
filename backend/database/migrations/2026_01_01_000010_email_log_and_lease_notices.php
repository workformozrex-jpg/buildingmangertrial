<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminder_logs', function (Blueprint $t) {
            $t->string('subject')->nullable()->after('sent_to');
            $t->foreignId('lease_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
            $t->date('ref_date')->nullable()->after('lease_id'); // escalation / lease-end date a notice was about
            $t->foreignId('sent_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $t->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('reminder_logs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('lease_id');
            $t->dropConstrainedForeignId('sent_by');
            $t->dropIndex(['tenant_id', 'created_at']);
            $t->dropColumn(['subject', 'ref_date']);
        });
    }
};
