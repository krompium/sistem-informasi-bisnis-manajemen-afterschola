<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Leads: capture birth_date, origin_class & gender right at Step 1 (M-33).
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'birth_date')) {
                $table->date('birth_date')->nullable()->after('name');
            }
            if (! Schema::hasColumn('leads', 'origin_class')) {
                $table->string('origin_class', 60)->nullable()->after('education_level');
            }
            if (! Schema::hasColumn('leads', 'gender')) {
                $table->string('gender', 10)->nullable()->after('birth_date');
            }
        });

        // 2. Registrations: equal safety & readiness fields for both Post-Trial & Direct Enrollment (M-11).
        Schema::table('registrations', function (Blueprint $table) {
            if (! Schema::hasColumn('registrations', 'gender')) {
                $table->string('gender', 10)->nullable()->after('birth_date');
            }
            if (! Schema::hasColumn('registrations', 'nickname')) {
                $table->string('nickname', 80)->nullable()->after('student_name');
            }
            if (! Schema::hasColumn('registrations', 'emergency_contact_name')) {
                $table->string('emergency_contact_name', 150)->nullable()->after('parent_address');
            }
            if (! Schema::hasColumn('registrations', 'emergency_contact_phone')) {
                $table->string('emergency_contact_phone', 30)->nullable()->after('emergency_contact_name');
            }
            if (! Schema::hasColumn('registrations', 'medical_notes')) {
                $table->text('medical_notes')->nullable()->after('emergency_contact_phone');
            }
            if (! Schema::hasColumn('registrations', 'device_readiness')) {
                $table->string('device_readiness', 60)->nullable()->after('medical_notes');
            }
            if (! Schema::hasColumn('registrations', 'prior_experience')) {
                $table->string('prior_experience', 60)->nullable()->after('device_readiness');
            }
            if (! Schema::hasColumn('registrations', 'portfolio_consent')) {
                $table->boolean('portfolio_consent')->default(false)->after('prior_experience');
            }
            if (! Schema::hasColumn('registrations', 'preferred_class_group_id')) {
                $table->foreignId('preferred_class_group_id')->nullable()->after('program_id')
                    ->constrained('class_groups')->nullOnDelete();
            }
        });

        // 3. Payment Bundles: support Multi-Child Combined Checkout (DEF-05 / C-05).
        if (! Schema::hasTable('payment_bundles')) {
            Schema::create('payment_bundles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('parent_id')->constrained('users')->cascadeOnDelete();
                $table->string('bundle_code', 50)->unique();
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->string('status', 24)->default('pending'); // pending | paid | cancelled | expired
                $table->timestamps();
            });
        }

        if (Schema::hasTable('invoices') && ! Schema::hasColumn('invoices', 'payment_bundle_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->foreignId('payment_bundle_id')->nullable()->after('registration_id')
                    ->constrained('payment_bundles')->nullOnDelete();
            });
        }

        if (Schema::hasTable('payment_gateway_transactions') && ! Schema::hasColumn('payment_gateway_transactions', 'payment_bundle_id')) {
            Schema::table('payment_gateway_transactions', function (Blueprint $table) {
                $table->foreignId('payment_bundle_id')->nullable()->after('invoice_id')
                    ->constrained('payment_bundles')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_gateway_transactions', 'payment_bundle_id')) {
            Schema::table('payment_gateway_transactions', function (Blueprint $table) {
                $table->dropConstrainedForeignId('payment_bundle_id');
            });
        }
        if (Schema::hasColumn('invoices', 'payment_bundle_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropConstrainedForeignId('payment_bundle_id');
            });
        }
        Schema::dropIfExists('payment_bundles');
    }
};
