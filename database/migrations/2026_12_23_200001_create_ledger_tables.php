<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->index();
            // Khóa chống ghi trùng: bấm hai lần chỉ tạo một giao dịch.
            $table->string('idempotency_key', 100)->unique();
            $table->unsignedBigInteger('amount');
            $table->foreignId('owner_id')->constrained();
            $table->foreignId('property_id')->nullable()->constrained();
            // Chứng từ gốc: hóa đơn, hợp đồng, việc sửa chữa, kỳ đối soát.
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of')->nullable()->unique()->constrained('ledger_transactions');
            $table->string('bank_ref', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('occurred_at')->index();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['source_type', 'source_id']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('ledger_transactions');
            $table->string('account', 20);
            $table->foreignId('owner_id')->constrained();
            $table->foreignId('property_id')->nullable()->constrained();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);

            $table->index(['owner_id', 'account', 'property_id']);
        });

        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_one_side CHECK ((debit = 0) <> (credit = 0))');

        foreach (['ledger_transactions', 'ledger_entries'] as $table) {
            foreach (['update', 'delete'] as $event) {
                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$table}_no_{$event} BEFORE {$event} ON {$table}
                    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'
                SQL);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_transactions');
    }
};
