<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 30)->unique();
            $table->boolean('use_global_logo')->default(true);
            $table->string('custom_logo_path', 255)->nullable();
            $table->string('theme_variant', 30)->default('classic_navy');
            $table->string('title', 180);
            $table->string('subtitle', 255)->nullable();
            $table->text('body_template')->nullable();
            $table->string('signatory_1_name', 150)->nullable();
            $table->string('signatory_1_role', 120)->nullable();
            $table->string('signature_1_path', 255)->nullable();
            $table->string('signatory_2_name', 150)->nullable();
            $table->string('signatory_2_role', 120)->nullable();
            $table->string('signature_2_path', 255)->nullable();
            $table->string('stamp_path', 255)->nullable();
            $table->boolean('show_stamp')->default(true);
            $table->boolean('show_qr')->default(true);
            $table->boolean('show_attendance_section')->default(true);
            $table->boolean('show_sel_section')->default(true);
            $table->boolean('show_project_section')->default(true);
            $table->text('footer_note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
    }
};
