<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Our companies": several company profiles (name, GSTIN, PAN, bank, stamp, signatories, invoice series).
 * Each building belongs to one; its invoices, emails and rent agreements come from that company.
 * The single company profile kept in settings becomes the first (default) company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessors', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);                 // short name shown in lists, e.g. "Corporate Canvas"
            $t->json('profile')->nullable();         // legal name, address, GSTIN, PAN, bank, signatories, invoice prefix…
            $t->string('signature_path')->nullable(); // stamp / signature for invoices
            $t->string('logo_path')->nullable();      // logo on invoices (else the app logo)
            $t->json('invoice_counter')->nullable(); // running number per financial year: {"26-27": 61}
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::table('buildings', function (Blueprint $t) {
            $t->foreignId('lessor_id')->nullable()->after('id')->constrained('lessors')->nullOnDelete();
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('lessor_id')->nullable()->after('building_id')->constrained('lessors')->nullOnDelete();
        });

        $get = fn ($k) => json_decode((string) DB::table('settings')->where('key', $k)->value('value'), true) ?: [];
        $profile = $get('company');
        $sig = $profile['signature_path'] ?? null;
        unset($profile['signature_path']);
        $id = DB::table('lessors')->insertGetId([
            'name' => $profile['legal_name'] ?? 'Corporate Canvas Private Limited',
            'profile' => json_encode($profile),
            'signature_path' => $sig,
            'invoice_counter' => json_encode($get('invoice_counter')),
            'is_default' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('buildings')->update(['lessor_id' => $id]);
        DB::table('invoices')->update(['lessor_id' => $id]);
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('lessor_id'));
        Schema::table('buildings', fn (Blueprint $t) => $t->dropConstrainedForeignId('lessor_id'));
        Schema::dropIfExists('lessors');
    }
};
