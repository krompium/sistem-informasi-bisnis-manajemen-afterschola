<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('progress_notes', function (Blueprint $table) {
            $table->string('project_title', 160)->nullable()->after('note');
            $table->string('project_url', 500)->nullable()->after('project_title');
            $table->string('attachment_path', 255)->nullable()->after('project_url');
            $table->boolean('is_featured_portfolio')->default(false)->after('attachment_path');
            $table->string('portfolio_category', 40)->nullable()->after('is_featured_portfolio');
            $table->index(['is_featured_portfolio', 'portfolio_category'], 'progress_notes_portfolio_idx');
        });
    }

    public function down(): void
    {
        Schema::table('progress_notes', function (Blueprint $table) {
            $table->dropIndex('progress_notes_portfolio_idx');
            $table->dropColumn(['project_title', 'project_url', 'attachment_path', 'is_featured_portfolio', 'portfolio_category']);
        });
    }
};
