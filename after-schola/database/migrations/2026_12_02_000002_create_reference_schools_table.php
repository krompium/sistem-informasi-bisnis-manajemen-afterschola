<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reference_schools')) {
            return;
        }

        Schema::create('reference_schools', function (Blueprint $table) {
            $table->id();
            $table->string('name', 180);
            $table->string('normalized_name', 190);
            $table->string('education_level', 10)->index(); // sd | smp | sma
            $table->string('city', 80)->default('Kota Bandung');
            $table->string('district', 80)->nullable();
            $table->boolean('is_verified')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['education_level', 'normalized_name'], 'ref_schools_level_norm_unique');
            $table->index(['education_level', 'name'], 'ref_schools_level_name_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_schools');
    }
};
