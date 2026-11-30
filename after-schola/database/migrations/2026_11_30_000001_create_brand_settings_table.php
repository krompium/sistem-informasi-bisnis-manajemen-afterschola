<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_settings', function (Blueprint $table) {
            $table->id();
            $table->string('brand_name', 120)->default('AfterSchola');
            $table->string('tagline', 180)->default('Brain-Based Learning Academy');
            $table->string('primary_color', 20)->default('#0B2A5B');
            $table->string('accent_color', 20)->default('#F8B21B');
            $table->string('global_logo_path', 255)->nullable();
            $table->string('office_address', 500)->nullable();
            $table->string('whatsapp_number', 30)->nullable();
            $table->string('support_email', 150)->nullable();
            $table->string('hero_badge', 180)->default('Metode Brain-Based Learning • Akademi Afterschool');
            $table->string('hero_headline', 255)->default('Belajar Hari Ini, Berkarya untuk Indonesia Emas 2045');
            $table->text('hero_description')->nullable();
            $table->string('hero_cta_text', 80)->default('Daftar Trial Gratis');
            $table->unsignedInteger('stat_students_override')->nullable();
            $table->unsignedInteger('stat_partners_count')->default(26);
            $table->decimal('stat_rating', 3, 1)->default(4.9);
            $table->boolean('show_hero')->default(true);
            $table->boolean('show_promo_slider')->default(true);
            $table->boolean('show_stats')->default(true);
            $table->boolean('show_programs')->default(true);
            $table->boolean('show_portfolio')->default(true);
            $table->boolean('show_branches')->default(true);
            $table->boolean('show_testimonials')->default(true);
            $table->boolean('show_faq')->default(true);
            $table->text('partner_schools_text')->nullable();
            $table->text('testimonials_text')->nullable();
            $table->text('faqs_text')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_settings');
    }
};
