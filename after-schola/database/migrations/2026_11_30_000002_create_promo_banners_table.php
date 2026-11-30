<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('placement', 20)->default('both');
            $table->string('badge', 60)->default('PROMO');
            $table->string('title', 180);
            $table->text('subtitle')->nullable();
            $table->string('cta_text', 80)->default('Daftar Sekarang');
            $table->string('cta_url', 255)->nullable();
            $table->string('voucher_code', 40)->nullable();
            $table->string('bg_color', 20)->default('#0B2A5B');
            $table->string('poster_path', 255)->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->string('attachment_name', 160)->nullable();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'promo_banners_active_sort_idx');
            $table->index(['branch_id', 'is_active'], 'promo_banners_branch_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_banners');
    }
};
