<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('branch_code', 24)->unique();
            $table->string('branch_name', 160);
            $table->string('branch_type', 32)->default('other')->index();
            $table->text('address')->nullable();
            $table->string('contact_number', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('branch_manager', 160)->nullable();
            $table->date('opening_date')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('company_id');
            $table->index('created_by');
            $table->index('updated_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
