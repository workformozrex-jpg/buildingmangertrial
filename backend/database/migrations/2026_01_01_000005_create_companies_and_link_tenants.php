<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Companies group a client's tenant records across buildings (one tenant record per building / premises).
 * A tenant portal login can belong to one tenant record or to a whole company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('contact_person')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('gstin', 20)->nullable();
            $t->string('pan', 10)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index('name');
        });

        Schema::table('tenants', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->after('building_id')->constrained()->nullOnDelete();
            $t->foreignId('moved_from_tenant_id')->nullable()->after('company_id')->constrained('tenants')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        Schema::table('tenants', function (Blueprint $t) {
            $t->dropConstrainedForeignId('moved_from_tenant_id');
            $t->dropConstrainedForeignId('company_id');
        });
        Schema::dropIfExists('companies');
    }
};
