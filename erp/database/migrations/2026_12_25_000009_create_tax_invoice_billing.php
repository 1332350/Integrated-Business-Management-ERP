<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->decimal('invoiced_quantity', 18, 4)->default(0)->after('ordered_quantity');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_type', 16)->default('direct');
            $table->string('invoice_number', 100);
            $table->string('reference_number', 100)->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->date('invoice_date');
            $table->date('due_date');
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('document_discount', 18, 4)->default(0);
            $table->string('document_discount_type', 16)->default('fixed');
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('grand_total', 18, 4)->default(0);
            $table->decimal('total_credited', 18, 4)->default(0);
            $table->decimal('total_debited', 18, 4)->default(0);
            $table->decimal('issued_subtotal', 18, 4)->nullable();
            $table->decimal('issued_tax_total', 18, 4)->nullable();
            $table->decimal('issued_grand_total', 18, 4)->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision_number')->default(1);
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('customer_snapshot')->nullable();
            $table->json('company_snapshot')->nullable();
            $table->json('branch_snapshot')->nullable();
            $table->json('document_settings_snapshot')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'company_id', 'invoice_number'], 'invoice_number_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id', 'status']);
            $table->index(['tenant_id', 'company_id', 'customer_id', 'due_date']);
            $table->index(['tenant_id', 'company_id', 'sales_order_id']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('item_code', 100)->nullable();
            $table->text('description');
            $table->string('unit', 32)->default('unit');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->string('discount_type', 16)->default('fixed');
            $table->decimal('discount_value', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->foreignId('tax_code_id')->nullable()->constrained('tax_codes')->nullOnDelete();
            $table->decimal('tax_rate_snapshot', 7, 4)->default(0);
            $table->string('tax_method_snapshot', 24)->default('exempt');
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('line_subtotal', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'invoice_id']);
        });

        Schema::create('invoice_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['invoice_id', 'revision_number'], 'invoice_revision_unique');
        });

        Schema::create('invoice_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'invoice_id']);
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('payment_number', 100);
            $table->date('payment_date');
            $table->string('method', 24);
            $table->string('reference', 100)->nullable();
            $table->string('bank_reference', 100)->nullable();
            $table->decimal('amount', 18, 4);
            $table->char('currency', 3);
            $table->string('status', 24)->default('posted');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'company_id', 'payment_number'], 'payment_number_unique');
            $table->index(['tenant_id', 'company_id', 'customer_id', 'payment_date']);
        });

        Schema::create('invoice_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 4);
            $table->timestamps();
            $table->unique(['customer_payment_id', 'invoice_id'], 'payment_invoice_allocation_unique');
            $table->index(['tenant_id', 'company_id', 'invoice_id']);
        });

        Schema::create('customer_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 4);
            $table->string('allocation_type', 24)->default('advance');
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'customer_id']);
        });

        Schema::create('invoice_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('adjustment_type', 16);
            $table->string('adjustment_number', 100);
            $table->decimal('amount', 18, 4);
            $table->text('reason');
            $table->string('status', 24)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'company_id', 'adjustment_number'], 'adjustment_number_unique');
            $table->index(['tenant_id', 'company_id', 'invoice_id', 'status']);
        });

        Schema::create('invoice_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 24);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['invoice_id', 'action'], 'invoice_approval_decision_unique');
            $table->index(['tenant_id', 'company_id', 'invoice_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_approvals');
        Schema::dropIfExists('invoice_adjustments');
        Schema::dropIfExists('customer_payment_allocations');
        Schema::dropIfExists('invoice_payment_allocations');
        Schema::dropIfExists('customer_payments');
        Schema::dropIfExists('invoice_status_histories');
        Schema::dropIfExists('invoice_revisions');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropColumn('invoiced_quantity');
        });
    }
};
