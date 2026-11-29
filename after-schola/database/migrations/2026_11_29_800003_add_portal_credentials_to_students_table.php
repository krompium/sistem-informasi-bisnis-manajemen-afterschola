<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('student_code', 24)->nullable()->unique()->after('name');
            $table->string('pin_hash', 255)->nullable()->after('student_code');
            $table->boolean('pin_enabled')->default(false)->after('pin_hash');
        });

        Schema::create('student_portal_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'expires_at'], 'stud_portal_tokens_exp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_portal_tokens');
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['student_code']);
            $table->dropColumn(['student_code', 'pin_hash', 'pin_enabled']);
        });
    }
};
