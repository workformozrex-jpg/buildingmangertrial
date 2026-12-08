<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - settings: company profile (printed on invoices, emails and rent agreements) and the invoice counter.
 * - buildings: head-lease details used in the rent agreement, and GST on electricity.
 * - leases: minimum monthly electricity charge.
 * - invoices.kind: rent / electricity / other (electricity is invoiced separately).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 50)->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });

        Schema::table('buildings', function (Blueprint $t) {
            $t->string('head_owner_name')->nullable()->after('owner_name');
            $t->date('head_lease_date')->nullable()->after('head_owner_name');
            $t->date('authority_permission_date')->nullable()->after('head_lease_date');
            $t->decimal('electricity_gst_rate', 5, 2)->default(18)->after('electricity_rate');
        });

        Schema::table('leases', function (Blueprint $t) {
            $t->decimal('min_electricity_charge', 12, 2)->default(0)->after('cam_charge');
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->string('kind', 20)->default('rent')->after('lease_id');
        });
        DB::table('invoices')->whereNull('lease_id')->update(['kind' => 'other']);
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('leases', fn (Blueprint $t) => $t->dropColumn('min_electricity_charge'));
        Schema::table('buildings', fn (Blueprint $t) => $t->dropColumn(['head_owner_name', 'head_lease_date', 'authority_permission_date', 'electricity_gst_rate']));
        Schema::dropIfExists('settings');
    }
};
