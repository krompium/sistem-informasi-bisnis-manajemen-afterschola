<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'has_password')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            // Distinguishes accounts that have set their own password vs Google-only / pending trial accounts.
            $table->boolean('has_password')->default(true)->after('password');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'has_password')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('has_password');
        });
    }
};
