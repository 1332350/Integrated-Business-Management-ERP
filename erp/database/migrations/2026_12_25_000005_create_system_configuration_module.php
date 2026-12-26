<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('legal_name', 160)->nullable();
            $table->string('default_language', 10)->nullable();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 24);
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'branch_id', 'key'], 'system_setting_scope_unique');
            $table->index(['tenant_id', 'company_id', 'scope']);
        });

        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24);
            $table->string('name', 100);
            $table->decimal('rate', 7, 4);
            $table->string('calculation_method', 24)->default('exclusive');
            $table->boolean('is_active')->default(true);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('tax_registration_number', 100)->nullable();
            $table->string('reporting_code', 100)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'code'], 'tax_code_company_unique');
            $table->index(['tenant_id', 'company_id', 'effective_from', 'effective_to']);
        });

        Schema::create('financial_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('financial_year_start_month');
            $table->unsignedSmallInteger('financial_year_start_day')->default(1);
            $table->unsignedSmallInteger('financial_year_end_month');
            $table->unsignedSmallInteger('financial_year_end_day');
            $table->string('base_currency', 3);
            $table->json('supported_currencies');
            $table->unsignedTinyInteger('decimal_precision')->default(2);
            $table->string('number_format', 24)->default('thousands');
            $table->boolean('period_lock_enabled')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id']);
        });

        Schema::create('financial_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('period_code', 32);
            $table->date('starts_at');
            $table->date('ends_at');
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'period_code']);
            $table->index(['tenant_id', 'company_id', 'starts_at', 'ends_at']);
        });

        Schema::create('document_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('document_type', 32);
            $table->string('prefix', 24)->default('');
            $table->boolean('use_financial_year')->default(false);
            $table->unsignedSmallInteger('padding')->default(5);
            $table->string('reset_policy', 16)->default('never');
            $table->string('period_key', 32)->default('never');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->string('separator', 8)->default('-');
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'branch_id', 'document_type'], 'document_sequence_unique');
        });

        Schema::create('issued_document_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('document_type', 32);
            $table->string('period_key', 32);
            $table->unsignedBigInteger('sequence_number');
            $table->string('document_number', 100);
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'branch_id', 'document_type', 'period_key', 'sequence_number'], 'issued_document_sequence_unique');
            $table->unique(['tenant_id', 'company_id', 'document_number'], 'issued_document_number_unique');
            $table->index(['tenant_id', 'company_id', 'document_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_document_numbers');
        Schema::dropIfExists('document_number_sequences');
        Schema::dropIfExists('financial_periods');
        Schema::dropIfExists('financial_settings');
        Schema::dropIfExists('tax_codes');
        Schema::dropIfExists('system_settings');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['legal_name', 'default_language']);
        });
    }
};
