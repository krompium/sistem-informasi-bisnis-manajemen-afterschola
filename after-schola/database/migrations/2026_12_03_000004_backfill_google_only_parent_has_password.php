<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'has_password') || ! Schema::hasColumn('users', 'google_id')) {
            return;
        }

        // Backfill legacy Google-registered parent accounts created before Wave 1 so they get
        // the helpful GOOGLE_ONLY_ACCOUNT message & passwordless first-password creation in /profil.
        // Self-healing in AuthController::login() flips has_password back to true if they do know a password.
        $parentRoleId = DB::table('roles')->where('name', 'parent')->value('id');
        if (! $parentRoleId) {
            return;
        }

        $parentUserIds = DB::table('model_has_roles')
            ->where('role_id', $parentRoleId)
            ->pluck('model_id')
            ->all();

        if ($parentUserIds === []) {
            return;
        }

        DB::table('users')
            ->whereIn('id', $parentUserIds)
            ->whereNotNull('google_id')
            ->update(['has_password' => false]);
    }

    public function down(): void
    {
        // Safe no-op: data backfill is non-destructive.
    }
};
