<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('legal_name', 160)->nullable()->after('name');
            $table->boolean('credit_eligible')->default(true)->after('credit_limit');
            $table->unsignedSmallInteger('credit_period_days')->default(0)->after('credit_eligible');
        });

        Schema::table('customer_activities', function (Blueprint $table) {
            $table->dateTime('activity_date')->nullable()->after('activity_type');
            $table->foreignId('assigned_to')->nullable()->after('activity_date')->constrained('users')->nullOnDelete();
        });

        Schema::create('customer_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('review_date');
            $table->unsignedTinyInteger('rating');
            $table->text('feedback')->nullable();
            $table->string('status', 24)->default('submitted');
            $table->text('internal_notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'company_id', 'customer_id', 'review_date']);
            $table->index(['tenant_id', 'company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_reviews');
        Schema::table('customer_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn('activity_date');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['legal_name', 'credit_eligible', 'credit_period_days']);
        });
    }
};
