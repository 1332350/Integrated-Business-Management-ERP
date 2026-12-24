<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->string('status', 24)->default('active')->index();
            $table->json('settings')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->index('tenant_id');
        });

        Schema::create('tenant_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('active')->index();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('account_expires_at')->nullable();
            $table->boolean('force_password_change')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('display_name', 160)->nullable();
            $table->string('mobile_number', 40)->nullable();
            $table->string('profile_photo_path')->nullable();
            $table->boolean('two_factor_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('tenant_user_profiles', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('user_id');
            $table->string('employee_code', 80)->nullable();
            $table->string('department', 120)->nullable();
            $table->string('designation', 120)->nullable();
            $table->string('employee_reference', 120)->nullable();
            $table->json('login_restrictions')->nullable();
            $table->timestamps();

            $table->primary(['tenant_id', 'user_id']);
            $table->foreign(['tenant_id', 'user_id'])
                ->references(['tenant_id', 'user_id'])
                ->on('tenant_memberships')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user_profiles');
        Schema::dropIfExists('user_profiles');
        Schema::dropIfExists('tenant_memberships');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
        });

        Schema::dropIfExists('tenants');
    }
};
