<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->unsignedSmallInteger('sessions_quota')->default(8)->after('price');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedSmallInteger('sessions_quota')->nullable()->after('status');
            $table->unsignedSmallInteger('sessions_used')->default(0)->after('sessions_quota');
            $table->timestamp('quota_alerted_at')->nullable()->after('sessions_used');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn(['sessions_quota', 'sessions_used', 'quota_alerted_at']);
        });
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('sessions_quota');
        });
    }
};
