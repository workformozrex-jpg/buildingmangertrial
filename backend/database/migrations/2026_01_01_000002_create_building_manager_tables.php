<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 10)->unique();
            $t->string('address', 500);
            $t->string('city', 100);
            $t->string('state', 100);
            $t->string('pincode', 10)->nullable();
            $t->unsignedSmallInteger('total_floors')->default(1);
            $t->decimal('total_area', 12, 2)->nullable();
            $t->string('owner_name');
            $t->string('gstin', 20)->nullable();
            $t->text('bank_details')->nullable();
            $t->unsignedTinyInteger('invoice_day')->default(1);
            $t->boolean('auto_send_invoices')->default(true);
            $t->decimal('electricity_rate', 8, 2)->default(10);
            $t->boolean('bill_electricity_with_rent')->default(true);
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
        });

        Schema::create('building_user', function (Blueprint $t) {
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['building_id', 'user_id']);
        });

        Schema::create('offices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->string('unit_no', 50);
            $t->string('floor', 20);
            $t->decimal('carpet_area', 10, 2);
            $t->decimal('super_area', 10, 2)->nullable();
            $t->decimal('asking_rent', 12, 2);
            $t->decimal('cam_charge', 12, 2)->default(0);
            $t->enum('furnishing', ['bare_shell', 'warm_shell', 'furnished'])->nullable();
            $t->unsignedSmallInteger('parking_slots')->default(0);
            $t->string('meter_no', 50)->nullable();
            $t->string('amenities', 500)->nullable();
            $t->enum('status', ['available', 'in_process', 'occupied', 'notice', 'maintenance'])->default('available');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['building_id', 'unit_no']);
        });

        Schema::create('office_status_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('office_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('contact_person');
            $t->string('email');
            $t->string('phone', 20);
            $t->string('billing_address', 500);
            $t->string('gstin', 20)->nullable();
            $t->string('pan', 10)->nullable();
            $t->boolean('is_interstate')->default(false);
            $t->enum('status', ['active', 'notice', 'vacated'])->default('active');
            $t->timestamps();
        });

        Schema::create('leases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->date('move_out_date')->nullable();
            $t->unsignedSmallInteger('lock_in_months')->default(0);
            $t->decimal('monthly_rent', 12, 2);
            $t->decimal('cam_charge', 12, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->unsignedTinyInteger('rent_due_day')->default(5);
            $t->unsignedTinyInteger('invoice_day')->nullable();
            $t->unsignedTinyInteger('grace_days')->default(3);
            $t->enum('late_fee_type', ['none', 'flat', 'percent'])->default('none');
            $t->decimal('late_fee_value', 12, 2)->default(0);
            $t->decimal('escalation_pct', 5, 2)->default(0);
            $t->unsignedSmallInteger('escalation_every_months')->default(12);
            $t->decimal('tds_pct', 5, 2)->default(10);
            $t->unsignedTinyInteger('notice_months')->default(3);
            $t->enum('status', ['draft', 'active', 'ended'])->default('active');
            $t->timestamps();
        });

        Schema::create('lease_office', function (Blueprint $t) {
            $t->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $t->foreignId('office_id')->constrained()->cascadeOnDelete();
            $t->primary(['lease_id', 'office_id']);
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
            $t->string('invoice_no', 50)->unique();
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->date('issue_date');
            $t->date('due_date');
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('gst_amount', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->decimal('amount_paid', 12, 2)->default(0);
            $t->decimal('balance', 12, 2)->default(0);
            $t->enum('status', ['draft', 'sent', 'partly_paid', 'paid', 'overdue', 'cancelled'])->default('draft');
            $t->boolean('is_auto')->default(false);
            $t->timestamp('sent_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['lease_id', 'period_start']);
            $t->index(['status', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->enum('type', ['rent', 'cam', 'electricity', 'late_fee', 'other']);
            $t->string('description');
            $t->string('sac_code', 10)->default('997212');
            $t->decimal('amount', 12, 2);
            $t->decimal('gst_rate', 5, 2)->default(0);
            $t->decimal('gst_amount', 12, 2)->default(0);
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->decimal('tds_amount', 12, 2)->default(0);
            $t->date('paid_on');
            $t->enum('mode', ['cash', 'bank', 'upi', 'cheque']);
            $t->string('reference', 100)->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('electricity_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $t->date('billing_month');
            $t->decimal('prev_reading', 12, 2)->default(0);
            $t->decimal('curr_reading', 12, 2)->default(0);
            $t->decimal('units', 12, 2)->default(0);
            $t->decimal('rate', 8, 2)->default(0);
            $t->decimal('fixed_charges', 12, 2)->default(0);
            $t->decimal('amount', 12, 2);
            $t->enum('status', ['unpaid', 'invoiced', 'paid'])->default('unpaid');
            $t->date('paid_on')->nullable();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('security_deposits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->date('received_on')->nullable();
            $t->enum('mode', ['cash', 'bank', 'upi', 'cheque'])->nullable();
            $t->string('reference', 100)->nullable();
            $t->json('deductions')->nullable();
            $t->decimal('refund_amount', 12, 2)->default(0);
            $t->date('refunded_on')->nullable();
            $t->enum('status', ['held', 'partly_refunded', 'refunded', 'adjusted'])->default('held');
            $t->timestamps();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->enum('type', ['vendor', 'employee']);
            $t->string('name');
            $t->string('category', 100);
            $t->string('contact_person')->nullable();
            $t->string('phone', 20);
            $t->string('alt_phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('address', 500)->nullable();
            $t->string('gstin', 20)->nullable();
            $t->string('pan', 10)->nullable();
            $t->text('bank_details')->nullable();
            $t->string('rate_info')->nullable();
            $t->date('amc_start')->nullable();
            $t->date('amc_end')->nullable();
            $t->decimal('amc_amount', 12, 2)->nullable();
            $t->string('employee_code', 30)->nullable();
            $t->date('joining_date')->nullable();
            $t->date('leaving_date')->nullable();
            $t->string('shift', 50)->nullable();
            $t->decimal('salary', 12, 2)->nullable();
            $t->string('emergency_contact', 100)->nullable();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->text('notes')->nullable();
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
            $t->index(['type', 'category']);
        });

        Schema::create('building_contact', function (Blueprint $t) {
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->primary(['building_id', 'contact_id']);
        });

        Schema::create('tags', function (Blueprint $t) {
            $t->id();
            $t->string('name', 50)->unique();
            $t->string('color', 7)->default('#64748b');
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained()->cascadeOnDelete();
            $t->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vendor_id')->nullable()->constrained('contacts')->nullOnDelete();
            $t->date('expense_date');
            $t->string('description');
            $t->decimal('amount', 12, 2);
            $t->decimal('gst_amount', 12, 2)->default(0);
            $t->enum('payment_status', ['paid', 'unpaid'])->default('paid');
            $t->enum('payment_mode', ['cash', 'bank', 'upi', 'cheque'])->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['building_id', 'expense_date']);
        });

        Schema::create('expense_tag', function (Blueprint $t) {
            $t->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->primary(['expense_id', 'tag_id']);
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->string('documentable_type', 50);
            $t->unsignedBigInteger('documentable_id');
            $t->string('doc_type', 50);
            $t->string('original_name');
            $t->string('path', 500);
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->nullable();
            $t->text('id_number')->nullable();
            $t->date('expiry_date')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['documentable_type', 'documentable_id']);
        });

        Schema::create('reminder_logs', function (Blueprint $t) {
            $t->id();
            $t->string('type', 50);
            $t->foreignId('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('channel', 20)->default('email');
            $t->string('sent_to')->nullable();
            $t->string('status', 20)->default('sent');
            $t->timestamps();
            $t->index(['type', 'invoice_id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'reminder_logs', 'documents', 'expense_tag', 'expenses', 'tags', 'building_contact', 'contacts',
            'security_deposits', 'electricity_bills', 'payments', 'invoice_lines', 'invoices', 'lease_office',
            'leases', 'tenants', 'office_status_history', 'offices', 'building_user', 'buildings',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
