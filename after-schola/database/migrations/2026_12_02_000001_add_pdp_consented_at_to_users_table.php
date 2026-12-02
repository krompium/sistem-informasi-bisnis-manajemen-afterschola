<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'pdp_consented_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('pdp_consented_at')->nullable()->after('email_verified_at');
            });
        }

        // Backfill existing users who already provided a phone number so legacy/seeded accounts are not blocked.
        DB::table('users')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereNull('pdp_consented_at')
            ->update(['pdp_consented_at' => now()]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'pdp_consented_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('pdp_consented_at');
            });
        }
    }
};
