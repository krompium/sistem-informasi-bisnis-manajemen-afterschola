<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->string('attendance_status', 20)->default('hadir')->after('is_present');
            $table->index(['class_session_id', 'attendance_status'], 'stud_att_session_status_idx');
        });

        DB::table('student_attendances')->where('is_present', true)->update(['attendance_status' => 'hadir']);
        DB::table('student_attendances')->where('is_present', false)->update(['attendance_status' => 'alpha']);
    }

    public function down(): void
    {
        Schema::table('student_attendances', function (Blueprint $table) {
            $table->dropIndex('stud_att_session_status_idx');
            $table->dropColumn('attendance_status');
        });
    }
};
