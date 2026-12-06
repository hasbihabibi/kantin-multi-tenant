<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('withdrawals')) {
            Schema::create('withdrawals', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
                $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reference', 40)->unique();
                $table->unsignedBigInteger('amount');
                $table->string('status', 20)->default('pending'); // pending|approved|rejected|paid
                $table->json('bank_snapshot');
                $table->string('rejection_reason', 200)->nullable();
                $table->string('transfer_reference', 80)->nullable();
                $table->timestampTz('processed_at', 6)->nullable();
                $table->timestamps(6);
                $table->index(['tenant_id', 'status']);
            });

            return;
        }

        Schema::table('withdrawals', function (Blueprint $table): void {
            if (Schema::hasColumn('withdrawals', 'bank_account_id')) {
                $table->unsignedBigInteger('bank_account_id')->nullable()->change();
            }
            if (! Schema::hasColumn('withdrawals', 'reference')) {
                $table->string('reference', 40)->unique()->after('id');
            }
            if (! Schema::hasColumn('withdrawals', 'bank_snapshot')) {
                $table->json('bank_snapshot')->nullable()->after('status');
            }
            if (! Schema::hasColumn('withdrawals', 'rejection_reason')) {
                $table->string('rejection_reason', 200)->nullable()->after('bank_snapshot');
            }
            if (! Schema::hasColumn('withdrawals', 'transfer_reference')) {
                $table->string('transfer_reference', 80)->nullable()->after('rejection_reason');
            }
            if (! Schema::hasColumn('withdrawals', 'processed_by')) {
                $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('withdrawals', 'processed_at')) {
                $table->timestampTz('processed_at', 6)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Pertahankan tabel withdrawals jika sudah ada dari migrasi awal.
    }
};
