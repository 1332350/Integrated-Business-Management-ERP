<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('company_code', 24)->unique();
            $table->string('name', 160);
            $table->string('registration_number', 100)->nullable();
            $table->string('vat_registration_number', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('currency_code', 3)->nullable();
            $table->boolean('tax_enabled')->default(false);
            $table->string('tax_name', 80)->nullable();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
