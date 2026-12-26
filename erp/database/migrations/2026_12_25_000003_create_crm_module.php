<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'company_id', 'code']);
            $table->index(['tenant_id', 'company_id', 'is_active']);
        });

        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'company_id', 'code']);
            $table->index(['tenant_id', 'company_id', 'is_active']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('customer_categories')->nullOnDelete();
            $table->foreignId('assigned_salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_code', 24);
            $table->string('customer_type', 32);
            $table->string('name', 160);
            $table->string('display_name', 160)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('identification_number', 100)->nullable();
            $table->string('tax_registration_number', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('mobile', 40)->nullable();
            $table->string('website')->nullable();
            $table->string('payment_terms', 120)->nullable();
            $table->string('currency_code', 3)->nullable();
            $table->decimal('credit_limit', 18, 2)->default(0);
            $table->string('status', 24)->default('active')->index();
            $table->text('remarks')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'company_id', 'customer_code']);
            $table->index(['tenant_id', 'company_id', 'status']);
            $table->index(['tenant_id', 'company_id', 'category_id']);
        });

        Schema::create('customer_group_members', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_group_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['customer_id', 'customer_group_id']);
        });

        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('designation', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('mobile', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_billing')->default(false);
            $table->boolean('is_decision_maker')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'customer_id']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('address_type', 24);
            $table->string('address_line_1', 255)->nullable();
            $table->string('address_line_2', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('district', 120)->nullable();
            $table->string('province', 120)->nullable();
            $table->string('postal_code', 24)->nullable();
            $table->string('country', 120)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'customer_id']);
        });

        Schema::create('customer_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('customer_contacts')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('activity_type', 32);
            $table->string('subject', 160);
            $table->text('description')->nullable();
            $table->dateTime('scheduled_at');
            $table->string('priority', 16)->default('normal');
            $table->string('status', 24)->default('pending');
            $table->text('outcome')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('next_followup_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'status', 'scheduled_at']);
        });

        Schema::create('customer_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('activity_type', 32);
            $table->string('summary', 255);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'customer_id', 'created_at']);
        });

        Schema::create('customer_credit_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('credit_limit', 18, 2)->default(0);
            $table->string('payment_terms', 120)->nullable();
            $table->string('status', 24)->default('approved');
            $table->boolean('credit_hold')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'company_id', 'customer_id']);
        });

        Schema::create('customer_credit_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->decimal('previous_limit', 18, 2);
            $table->decimal('new_limit', 18, 2);
            $table->text('reason');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approval_status', 24)->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'approval_status']);
        });

        Schema::create('customer_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('document_type', 32)->default('other');
            $table->string('disk', 32)->default('private');
            $table->string('path');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'company_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'customer_documents',
            'customer_credit_reviews',
            'customer_credit_profiles',
            'customer_activities',
            'customer_followups',
            'customer_addresses',
            'customer_contacts',
            'customer_group_members',
            'customers',
            'customer_groups',
            'customer_categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
