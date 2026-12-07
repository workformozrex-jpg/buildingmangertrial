<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Building partners and their ledgers.
 *
 * - partners: one profile per person, who may hold shares in several buildings.
 * - building_partner: share (%) of each partner in each building. Shares of a building add up to 100.
 * - bank_accounts: the company bank account(s) of each building.
 * - payments.bank_account_id / payments.partner_id: where the rent went (company account or a partner's pocket).
 * - expenses.bank_account_id / expenses.partner_id: who paid the expense.
 * - partner_entries: money paid in by a partner, payouts to a partner, profit shares and adjustments.
 * - profit_runs: profit of a building for a period, split between the partners by share.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('pan', 20)->nullable();
            $t->string('address', 500)->nullable();
            $t->string('bank_name', 100)->nullable();
            $t->string('bank_account', 40)->nullable();
            $t->string('ifsc', 20)->nullable();
            $t->string('notes', 1000)->nullable();
            $t->timestamps();
        });

        Schema::create('building_partner', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->decimal('share_pct', 6, 3);
            $t->timestamps();
            $t->unique(['building_id', 'partner_id']);
        });

        Schema::create('bank_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('bank_name', 100)->nullable();
            $t->string('account_no', 40)->nullable();
            $t->string('ifsc', 20)->nullable();
            $t->decimal('opening_balance', 14, 2)->default(0);
            $t->date('opening_date')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('bank_account_id')->nullable()->after('mode')->constrained()->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->after('bank_account_id')->constrained()->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $t) {
            $t->foreignId('bank_account_id')->nullable()->after('payment_mode')->constrained()->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->after('bank_account_id')->constrained()->nullOnDelete();
        });

        Schema::create('profit_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->date('period_from');
            $t->date('period_to');
            $t->decimal('income', 14, 2)->default(0);
            $t->decimal('expenses', 14, 2)->default(0);
            $t->decimal('profit', 14, 2);
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['building_id', 'period_from']);
        });

        Schema::create('partner_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->date('entry_date');
            // paid_in: partner put money into the building's bank account (credit to partner)
            // payout: building paid the partner from its bank account (debit to partner)
            // profit_share: partner's share of profit for a period (credit; negative for a loss)
            // adjustment: any correction (signed: + credit, - debit)
            $t->enum('type', ['paid_in', 'payout', 'profit_share', 'adjustment']);
            $t->decimal('amount', 14, 2);
            $t->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('profit_run_id')->nullable()->constrained()->cascadeOnDelete();
            $t->enum('mode', ['cash', 'bank', 'upi', 'cheque'])->nullable();
            $t->string('reference', 100)->nullable();
            $t->string('description', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['partner_id', 'entry_date']);
            $t->index(['building_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_entries');
        Schema::dropIfExists('profit_runs');
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('partner_id');
            $t->dropConstrainedForeignId('bank_account_id');
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('partner_id');
            $t->dropConstrainedForeignId('bank_account_id');
        });
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('building_partner');
        Schema::dropIfExists('partners');
    }
};
