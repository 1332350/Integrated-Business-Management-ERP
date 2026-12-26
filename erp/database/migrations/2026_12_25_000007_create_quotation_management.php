<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('original_quotation_id')->nullable();
            $table->string('quotation_number', 100);
            $table->string('reference_number', 100)->nullable();
            $table->string('subject', 255)->nullable();
            $table->text('description')->nullable();
            $table->text('payment_terms')->nullable();
            $table->text('delivery_terms')->nullable();
            $table->text('internal_notes')->nullable();
            $table->text('customer_notes')->nullable();
            $table->date('quotation_date');
            $table->date('valid_until');
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->string('discount_type', 16)->default('fixed');
            $table->string('document_discount_type', 16)->default('fixed');
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('grand_total', 18, 4)->default(0);
            $table->decimal('issued_subtotal', 18, 4)->nullable();
            $table->decimal('issued_tax_total', 18, 4)->nullable();
            $table->decimal('issued_grand_total', 18, 4)->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision_number')->default(1);
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('customer_snapshot')->nullable();
            $table->json('company_snapshot')->nullable();
            $table->json('branch_snapshot')->nullable();
            $table->json('document_settings_snapshot')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'company_id', 'quotation_number'], 'quotation_number_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id', 'status']);
            $table->index(['tenant_id', 'company_id', 'customer_id', 'quotation_date']);
            $table->index(['tenant_id', 'company_id', 'valid_until']);
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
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
            $table->string('tax_method_snapshot', 24)->default('exclusive');
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('line_subtotal', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'quotation_id']);
        });

        Schema::create('quotation_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['quotation_id', 'revision_number']);
        });

        Schema::create('quotation_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 24);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['quotation_id', 'action'], 'quotation_approval_decision_unique');
            $table->index(['tenant_id', 'company_id', 'quotation_id', 'action']);
        });

        Schema::create('quotation_conversion_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('target_module', 32)->default('sales_order');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('prepared');
            $table->json('snapshot')->nullable();
            $table->timestamps();
            $table->unique(['quotation_id', 'target_module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_conversion_histories');
        Schema::dropIfExists('quotation_approvals');
        Schema::dropIfExists('quotation_revisions');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
    }
};
