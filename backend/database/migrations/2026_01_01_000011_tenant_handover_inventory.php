<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            // Handover inventory (Annexure-A of the rent agreement): [{item, qty, condition, remarks}]
            $t->json('handover_items')->nullable()->after('contacts');
            $t->date('handover_date')->nullable()->after('handover_items');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['handover_items', 'handover_date']));
    }
};
