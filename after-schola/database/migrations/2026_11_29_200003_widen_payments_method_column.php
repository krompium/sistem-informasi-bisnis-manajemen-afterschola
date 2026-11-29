<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Allow gateway methods (midtrans_qris, midtrans_va, midtrans_ewallet) alongside transfer & tunai.
            $table->string('method', 40)->change();
        });
    }

    public function down(): void
    {
        // Keep widened column on rollback to avoid truncating gateway payment methods.
    }
};
