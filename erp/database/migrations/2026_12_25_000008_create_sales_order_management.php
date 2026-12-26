<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->string('source_type', 16)->default('direct');
            $table->string('sales_order_number', 100);
            $table->string('customer_reference', 100)->nullable();
            $table->string('subject', 255)->nullable();
            $table->text('description')->nullable();
            $table->date('order_date');
            $table->date('requested_delivery_date')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->json('billing_address_snapshot')->nullable();
            $table->json('delivery_address_snapshot')->nullable();
            $table->json('contact_snapshot')->nullable();
            $table->text('payment_terms')->nullable();
            $table->text('delivery_terms')->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->text('internal_notes')->nullable();
            $table->text('customer_notes')->nullable();
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('line_discount_total', 18, 4)->default(0);
            $table->decimal('document_discount', 18, 4)->default(0);
            $table->string('document_discount_type', 16)->default('fixed');
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('grand_total', 18, 4)->default(0);
            $table->decimal('issued_subtotal', 18, 4)->nullable();
            $table->decimal('issued_tax_total', 18, 4)->nullable();
            $table->decimal('issued_grand_total', 18, 4)->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision_number')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->json('customer_snapshot')->nullable();
            $table->json('company_snapshot')->nullable();
            $table->json('branch_snapshot')->nullable();
            $table->json('document_settings_snapshot')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'company_id', 'sales_order_number'], 'sales_order_number_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id', 'status']);
            $table->index(['tenant_id', 'company_id', 'customer_id', 'order_date']);
            $table->index(['tenant_id', 'company_id', 'source_quotation_id']);
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('item_code', 100)->nullable();
            $table->text('description');
            $table->string('unit', 32)->default('unit');
            $table->decimal('ordered_quantity', 18, 4)->default(0);
            $table->decimal('fulfilled_quantity', 18, 4)->default(0);
            $table->decimal('cancelled_quantity', 18, 4)->default(0);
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
            $table->index(['tenant_id', 'company_id', 'sales_order_id']);
        });

        Schema::create('sales_order_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->foreignId('modified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['sales_order_id', 'revision_number'], 'sales_order_revision_unique');
        });

        Schema::create('sales_order_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 24);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['sales_order_id', 'action'], 'sales_order_approval_decision_unique');
            $table->index(['tenant_id', 'company_id', 'sales_order_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_approvals');
        Schema::dropIfExists('sales_order_revisions');
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
    }
};
