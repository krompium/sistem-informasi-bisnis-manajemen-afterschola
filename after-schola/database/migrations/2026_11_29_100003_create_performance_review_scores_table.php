<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_review_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->cascadeOnDelete();
            $table->foreignId('kpi_template_id')->nullable()->constrained('kpi_templates')->nullOnDelete();
            $table->string('kpi_name', 150);
            $table->unsignedSmallInteger('weight_percent')->default(25);
            $table->unsignedSmallInteger('max_score')->default(100);
            $table->decimal('score', 6, 2)->default(0);
            $table->decimal('weighted_score', 6, 2)->default(0);
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index('performance_review_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_review_scores');
    }
};
