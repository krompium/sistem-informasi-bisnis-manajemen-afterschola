<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operational_settings') && ! Schema::hasColumn('operational_settings', 'max_makeup_credits_per_cycle')) {
            Schema::table('operational_settings', function (Blueprint $table) {
                // Timedoor Academy benchmark: cap automatic Make-Up Credits per package cycle (default 2).
                $table->unsignedSmallInteger('max_makeup_credits_per_cycle')->default(2)->after('makeup_credit_expiry_days');
            });
        }

        if (Schema::hasTable('evaluation_scores')) {
            Schema::table('evaluation_scores', function (Blueprint $table) {
                // MF-49: Snapshot rubric criterion name & max score so historical report PDFs never corrupt.
                if (! Schema::hasColumn('evaluation_scores', 'criterion_name_snapshot')) {
                    $table->string('criterion_name_snapshot', 180)->nullable()->after('score');
                }
                if (! Schema::hasColumn('evaluation_scores', 'max_score_snapshot')) {
                    $table->unsignedInteger('max_score_snapshot')->nullable()->after('criterion_name_snapshot');
                }
            });
        }

        if (Schema::hasTable('hot_issues') && ! Schema::hasColumn('hot_issues', 'expires_at')) {
            Schema::table('hot_issues', function (Blueprint $table) {
                // G-03: Optional expiry timestamp so priority banners stop automatically.
                $table->timestamp('expires_at')->nullable()->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('hot_issues', 'expires_at')) {
            Schema::table('hot_issues', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        }
        if (Schema::hasColumn('evaluation_scores', 'max_score_snapshot')) {
            Schema::table('evaluation_scores', fn (Blueprint $table) => $table->dropColumn(['criterion_name_snapshot', 'max_score_snapshot']));
        }
        if (Schema::hasColumn('operational_settings', 'max_makeup_credits_per_cycle')) {
            Schema::table('operational_settings', fn (Blueprint $table) => $table->dropColumn('max_makeup_credits_per_cycle'));
        }
    }
};
