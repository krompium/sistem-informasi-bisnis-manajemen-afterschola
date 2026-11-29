<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->unsignedTinyInteger('reschedule_count')->default(0)->after('trial_slot_id');
            $table->timestamp('rescheduled_at')->nullable()->after('reschedule_count');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['reschedule_count', 'rescheduled_at']);
        });
    }
};
