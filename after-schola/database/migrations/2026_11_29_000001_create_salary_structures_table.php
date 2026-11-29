<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->unique()->constrained('employee_profiles')->cascadeOnDelete();
            $table->decimal('base_salary', 14, 2)->default(0);
            $table->decimal('fixed_allowance', 14, 2)->default(0);
            $table->decimal('transport_allowance', 14, 2)->default(0);
            $table->decimal('meal_allowance', 14, 2)->default(0);
            $table->decimal('session_rate_utama', 12, 2)->default(0);
            $table->decimal('session_rate_asisten', 12, 2)->default(0);
            $table->decimal('session_rate_pengganti', 12, 2)->default(0);
            $table->decimal('overtime_hourly_rate', 12, 2)->nullable();
            $table->boolean('bpjs_kesehatan_enrolled')->default(true);
            $table->boolean('bpjs_tk_enrolled')->default(true);
            $table->decimal('jkk_rate_percent', 5, 2)->default(0.24);
            $table->date('effective_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_structures');
    }
};
