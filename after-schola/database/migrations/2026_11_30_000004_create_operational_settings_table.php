<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_settings', function (Blueprint $table) {
            $table->id();
            // Payroll & Trainer Honor Logic (0 default preserves legacy HrPayrollTest expectations; demo seeded separately).
            $table->decimal('default_session_rate_utama', 12, 2)->default(0);
            $table->decimal('default_session_rate_asisten', 12, 2)->default(0);
            $table->decimal('default_session_rate_pengganti', 12, 2)->default(0);
            $table->decimal('online_session_rate_multiplier', 5, 2)->default(1.00);
            $table->decimal('weekend_session_bonus', 12, 2)->default(0);
            $table->decimal('late_checkin_honor_deduction_pct', 5, 2)->default(0);
            $table->unsignedSmallInteger('overtime_divisor_hours')->default(173);
            $table->decimal('overtime_multiplier', 4, 2)->default(1.50);
            $table->unsignedSmallInteger('unpaid_leave_workdays_divisor')->default(22);
            $table->decimal('bpjs_kesehatan_cap', 14, 2)->default(12000000);
            $table->decimal('bpjs_jp_cap', 14, 2)->default(11086300);
            // Academic, Attendance, Make-Up & Report Grading Logic
            $table->unsignedSmallInteger('trainer_checkin_max_hours_after_end')->default(4);
            $table->unsignedSmallInteger('default_sessions_quota')->default(8);
            $table->unsignedSmallInteger('low_quota_alert_threshold')->default(1);
            $table->unsignedSmallInteger('makeup_credit_notice_hours')->default(4);
            $table->unsignedSmallInteger('makeup_credit_expiry_days')->default(60);
            $table->unsignedTinyInteger('max_trial_reschedules')->default(2);
            $table->boolean('streak_freeze_on_excused')->default(true);
            $table->unsignedTinyInteger('report_grade_sb_min')->default(90);
            $table->unsignedTinyInteger('report_grade_bsh_min')->default(75);
            $table->unsignedTinyInteger('report_grade_mb_min')->default(60);
            $table->text('trainer_quick_tags_text')->nullable();
            // Commerce, Direct Enrollment & Refund Logic
            $table->boolean('allow_direct_enrollment')->default(true);
            $table->unsignedTinyInteger('sibling_min_children')->default(2);
            $table->boolean('allow_partial_refund')->default(true);
            $table->text('refund_policy_summary')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_settings');
    }
};
