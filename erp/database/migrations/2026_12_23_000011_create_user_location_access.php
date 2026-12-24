<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unique(['id', 'tenant_id']);
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->unique(['id', 'company_id']);
        });
        Schema::table('warehouses', function (Blueprint $table) {
            $table->unique(['id', 'branch_id']);
        });

        Schema::create('user_access_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
            $table->boolean('all_branches')->default(false);
            $table->boolean('all_branches_read_only')->default(true);
            $table->unsignedBigInteger('default_branch_id')->nullable();
            $table->unsignedBigInteger('default_branch_company_id')->nullable();
            $table->boolean('all_warehouses')->default(false);
            $table->boolean('all_warehouses_read_only')->default(true);
            $table->unsignedBigInteger('default_warehouse_id')->nullable();
            $table->unsignedBigInteger('default_warehouse_branch_id')->nullable();
            $table->unsignedBigInteger('default_warehouse_company_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->foreign(['tenant_id', 'user_id'])
                ->references(['tenant_id', 'user_id'])
                ->on('tenant_memberships')
                ->cascadeOnDelete();
            $table->foreign(['default_branch_company_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('companies')
                ->restrictOnDelete();
            $table->foreign(['default_branch_id', 'default_branch_company_id'])
                ->references(['id', 'company_id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['default_warehouse_company_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('companies')
                ->restrictOnDelete();
            $table->foreign(['default_warehouse_branch_id', 'default_warehouse_company_id'])
                ->references(['id', 'company_id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['default_warehouse_id', 'default_warehouse_branch_id'])
                ->references(['id', 'branch_id'])
                ->on('warehouses')
                ->restrictOnDelete();
        });

        Schema::create('user_branch_access', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('access_level', 16)->default('manage');
            $table->timestamps();

            $table->primary(['tenant_id', 'user_id', 'branch_id']);
            $table->foreign(['tenant_id', 'user_id'])
                ->references(['tenant_id', 'user_id'])
                ->on('tenant_memberships')
                ->cascadeOnDelete();
            $table->foreign(['company_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('companies')
                ->cascadeOnDelete();
            $table->foreign(['branch_id', 'company_id'])
                ->references(['id', 'company_id'])
                ->on('branches')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'branch_id']);
        });

        Schema::create('user_warehouse_access', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('access_level', 16)->default('manage');
            $table->timestamps();

            $table->primary(['tenant_id', 'user_id', 'warehouse_id']);
            $table->foreign(['tenant_id', 'user_id'])
                ->references(['tenant_id', 'user_id'])
                ->on('tenant_memberships')
                ->cascadeOnDelete();
            $table->foreign(['company_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('companies')
                ->cascadeOnDelete();
            $table->foreign(['branch_id', 'company_id'])
                ->references(['id', 'company_id'])
                ->on('branches')
                ->cascadeOnDelete();
            $table->foreign(['warehouse_id', 'branch_id'])
                ->references(['id', 'branch_id'])
                ->on('warehouses')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_warehouse_access');
        Schema::dropIfExists('user_branch_access');
        Schema::dropIfExists('user_access_policies');
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropUnique(['id', 'branch_id']);
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique(['id', 'company_id']);
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['id', 'tenant_id']);
        });
    }
};
