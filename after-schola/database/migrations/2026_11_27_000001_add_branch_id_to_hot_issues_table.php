<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hot_issues', function (Blueprint $table) {
            // Null branch_id denotes a global announcement from HQ; non-null scopes to one branch.
            $table->foreignId('branch_id')->nullable()->after('is_active')->constrained('branches')->nullOnDelete();
            $table->index(['branch_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('hot_issues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
