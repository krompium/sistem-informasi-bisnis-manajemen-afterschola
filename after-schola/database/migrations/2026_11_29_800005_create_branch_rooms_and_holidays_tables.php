<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code', 24);
            $table->string('name', 120);
            $table->unsignedSmallInteger('capacity')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code'], 'branch_rooms_branch_code_uniq');
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->foreignId('branch_room_id')->nullable()->after('mode')->constrained('branch_rooms')->nullOnDelete();
            $table->index(['branch_room_id', 'date'], 'class_sessions_room_date_idx');
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 150);
            $table->boolean('is_national')->default(true);
            $table->timestamps();

            $table->index(['date', 'branch_id'], 'holidays_date_branch_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropIndex('class_sessions_room_date_idx');
            $table->dropConstrainedForeignId('branch_room_id');
        });
        Schema::dropIfExists('branch_rooms');
    }
};
