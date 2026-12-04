<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles become: admin, manager (sub-admin for assigned buildings), accountant, ca (read-only accounts), tenant (own portal).
 * Tenant logins are linked to a tenant record. Old "viewer" users become "ca".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'manager', 'accountant', 'viewer', 'ca', 'tenant'])->default('manager')->change();
        });
        DB::table('users')->where('role', 'viewer')->update(['role' => 'ca']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'manager', 'accountant', 'ca', 'tenant'])->default('manager')->change();
            $table->foreignId('tenant_id')->nullable()->after('role')->constrained()->nullOnDelete();
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['must_change_password', 'last_login_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'manager', 'accountant', 'viewer', 'ca', 'tenant'])->default('manager')->change();
        });
        DB::table('users')->whereIn('role', ['ca', 'tenant'])->update(['role' => 'viewer']);
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'manager', 'accountant', 'viewer'])->default('manager')->change();
        });
    }
};
