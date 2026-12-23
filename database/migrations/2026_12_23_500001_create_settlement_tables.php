<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained();
            // Ngày đầu của tháng đối soát.
            $table->date('period');
            $table->string('status', 20)->index();
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('closing_balance')->default(0);
            $table->dateTime('closed_at')->nullable();
            // Trống khi tác vụ hằng ngày tự lập.
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['owner_id', 'period']);
        });

        // Mỗi bút toán chỉ nằm trong đúng một sao kê, nên không khoản nào bị sót hay tính hai lần.
        Schema::create('owner_statement_entries', function (Blueprint $table) {
            $table->foreignId('ledger_entry_id')->primary()->constrained();
            $table->foreignId('statement_id')->constrained('owner_statements');
        });

        Schema::create('money_orders', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('status', 20)->index();
            $table->unsignedBigInteger('amount');
            $table->foreignId('owner_id')->nullable()->constrained();
            $table->foreignId('statement_id')->nullable()->constrained('owner_statements');
            $table->foreignId('lease_id')->nullable()->constrained();
            $table->foreignId('invoice_id')->nullable()->constrained();
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->string('reason', 500)->nullable();
            $table->foreignId('prepared_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            // Tăng khi ngân hàng trả lại tiền và phải chuyển lần nữa.
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->dateTime('paid_at')->nullable();
            $table->string('bank_ref', 100)->nullable()->unique();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE money_orders ADD CONSTRAINT money_orders_two_people CHECK (decided_by IS NULL OR decided_by <> prepared_by)');
    }

    public function down(): void
    {
        foreach (['money_orders', 'owner_statement_entries', 'owner_statements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
