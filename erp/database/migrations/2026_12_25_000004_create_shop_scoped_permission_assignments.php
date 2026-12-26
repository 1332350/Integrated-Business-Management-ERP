<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_branch_permission_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 8)->default('allow');
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'user_id', 'branch_id', 'permission_id'], 'branch_permission_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id']);
            $table->index(['tenant_id', 'user_id', 'branch_id', 'effect']);
        });

        Schema::create('user_invitation_permission_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invitation_id')->constrained('user_invitations')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 8)->default('allow');
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['invitation_id', 'branch_id', 'permission_id'], 'invitation_branch_permission_unique');
            $table->index(['tenant_id', 'company_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitation_permission_assignments');
        Schema::dropIfExists('user_branch_permission_assignments');
    }
};
