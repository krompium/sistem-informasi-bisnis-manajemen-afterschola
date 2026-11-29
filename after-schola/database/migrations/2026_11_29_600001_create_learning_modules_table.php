<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_level_id')->constrained('program_levels')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->string('title', 160);
            $table->text('summary')->nullable();
            $table->string('tools_used', 160)->nullable();
            $table->string('material_url', 500)->nullable();
            $table->text('assignment_prompt')->nullable();
            $table->unsignedSmallInteger('estimated_minutes')->default(90);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['program_level_id', 'sort_order'], 'lms_modules_level_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_modules');
    }
};
