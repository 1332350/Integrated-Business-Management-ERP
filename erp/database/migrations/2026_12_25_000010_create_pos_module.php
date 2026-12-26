<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_terminals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->string('terminal_code', 24);
            $table->string('terminal_name', 160);
            $table->json('receipt_settings')->nullable();
            $table->json('payment_methods')->nullable();
            $table->json('authorized_cashier_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'company_id', 'terminal_code'], 'pos_terminal_code_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id', 'is_active']);
        });

        Schema::create('pos_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('terminal_id')->constrained('pos_terminals')->cascadeOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('opening_float', 18, 4)->default(0);
            $table->decimal('expected_cash', 18, 4)->default(0);
            $table->decimal('actual_cash', 18, 4)->nullable();
            $table->decimal('cash_difference', 18, 4)->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'branch_id', 'terminal_id', 'status']);
        });

        Schema::create('pos_session_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('pos_sessions')->cascadeOnDelete();
            $table->string('movement_type', 16);
            $table->decimal('amount', 18, 4);
            $table->text('reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'session_id']);
        });

        Schema::create('pos_held_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('terminal_id')->constrained('pos_terminals')->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('pos_sessions')->nullOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('held_number', 100);
            $table->json('cart_snapshot');
            $table->string('status', 16)->default('held');
            $table->timestamp('held_at');
            $table->timestamp('resumed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'company_id', 'held_number'], 'pos_held_number_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id', 'status']);
        });

        Schema::create('pos_held_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('held_sale_id')->constrained('pos_held_sales')->cascadeOnDelete();
            $table->string('item_code', 100)->nullable();
            $table->string('barcode', 100)->nullable();
            $table->text('description');
            $table->string('unit', 32)->default('unit');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->string('discount_type', 16)->default('fixed');
            $table->decimal('discount_value', 18, 4)->default(0);
            $table->foreignId('tax_code_id')->nullable()->constrained('tax_codes')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('terminal_id')->constrained('pos_terminals')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('pos_sessions')->cascadeOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('customer_payments')->nullOnDelete();
            $table->string('pos_number', 100);
            $table->string('checkout_key', 100)->nullable();
            $table->decimal('subtotal', 18, 4);
            $table->decimal('discount_total', 18, 4)->default(0);
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('grand_total', 18, 4);
            $table->decimal('cash_tendered', 18, 4)->default(0);
            $table->decimal('change_amount', 18, 4)->default(0);
            $table->json('payment_breakdown')->nullable();
            $table->string('status', 24)->default('completed');
            $table->timestamps();
            $table->unique(['tenant_id', 'company_id', 'pos_number'], 'pos_sale_number_unique');
            $table->unique(['tenant_id', 'company_id', 'checkout_key'], 'pos_checkout_key_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id', 'terminal_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('pos_held_sale_items');
        Schema::dropIfExists('pos_held_sales');
        Schema::dropIfExists('pos_session_movements');
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('pos_terminals');
    }
};
