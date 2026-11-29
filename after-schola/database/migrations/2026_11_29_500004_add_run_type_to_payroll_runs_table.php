<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('run_type', 30)->default('regular')->after('period_month');
            $table->index(['period_month', 'run_type'], 'payroll_runs_period_type_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropIndex('payroll_runs_period_type_idx');
            $table->dropColumn('run_type');
        });
    }
};
