<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('cover_image_path', 255)->nullable()->after('description');
            $table->string('syllabus_pdf_path', 255)->nullable()->after('cover_image_path');
            $table->string('promo_video_url', 500)->nullable()->after('syllabus_pdf_path');
            $table->string('cluster', 60)->nullable()->after('jenjang');
            $table->string('age_range', 40)->nullable()->after('cluster');
            $table->unsignedSmallInteger('duration_minutes')->default(90)->after('sessions_quota');
            $table->string('tools_used', 200)->nullable()->after('duration_minutes');
            $table->string('capstone_project', 200)->nullable()->after('tools_used');
        });

        Schema::table('learning_modules', function (Blueprint $table) {
            $table->string('slide_pdf_path', 255)->nullable()->after('material_url');
            $table->string('starter_file_path', 255)->nullable()->after('slide_pdf_path');
            $table->string('video_url', 500)->nullable()->after('starter_file_path');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->string('photo_path', 255)->nullable()->after('address');
            $table->string('maps_url', 500)->nullable()->after('photo_path');
            $table->string('operating_hours', 160)->nullable()->after('maps_url');
            $table->string('whatsapp_number', 30)->nullable()->after('operating_hours');
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->string('cover_image_path', 255)->nullable()->after('cover_image_url');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('cover_image_path');
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'maps_url', 'operating_hours', 'whatsapp_number']);
        });
        Schema::table('learning_modules', function (Blueprint $table) {
            $table->dropColumn(['slide_pdf_path', 'starter_file_path', 'video_url']);
        });
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn([
                'cover_image_path', 'syllabus_pdf_path', 'promo_video_url',
                'cluster', 'age_range', 'duration_minutes', 'tools_used', 'capstone_project',
            ]);
        });
    }
};
