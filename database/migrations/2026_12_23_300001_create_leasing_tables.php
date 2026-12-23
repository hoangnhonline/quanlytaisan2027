<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tenant_id')->constrained();
            $table->date('start_date');
            $table->date('end_date')->index();
            $table->date('ended_on')->nullable();
            // Hợp đồng ký từ trước: chỉ lập hóa đơn từ kỳ này trở đi.
            $table->date('billing_from');
            $table->unsignedBigInteger('rent');
            $table->unsignedBigInteger('deposit')->default(0);
            $table->unsignedTinyInteger('due_day');
            $table->decimal('rental_percent', 5, 2);
            $table->unsignedInteger('electricity_price')->default(0);
            $table->unsignedInteger('water_price')->default(0);
            $table->unsignedInteger('electricity_start')->default(0);
            $table->unsignedInteger('water_start')->default(0);
            $table->string('status', 20)->index();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('lease_rent_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained();
            $table->date('from_date');
            $table->unsignedBigInteger('rent');

            $table->unique(['lease_id', 'from_date']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date')->index();
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('paid')->default(0);
            $table->string('status', 20)->index();
            $table->timestamps();

            $table->unique(['lease_id', 'period_start']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->string('kind', 20);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('amount');

            $table->unique(['invoice_id', 'kind']);
        });

        Schema::create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->string('kind', 20);
            $table->unsignedInteger('old_value');
            $table->unsignedInteger('new_value');
            $table->timestamps();

            $table->unique(['invoice_id', 'kind']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->string('idempotency_key', 100)->unique();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('rent_amount');
            $table->unsignedBigInteger('utility_amount');
            $table->unsignedBigInteger('fee_amount');
            $table->dateTime('paid_at');
            $table->string('bank_ref', 100);
            // Bằng bank_ref khi còn hiệu lực, trống khi đã đảo. Nhờ vậy mã ngân hàng không trùng,
            // nhưng khoản ghi nhầm hóa đơn vẫn đảo và ghi lại được.
            $table->string('active_bank_ref', 100)->nullable()->unique();
            $table->foreignId('ledger_transaction_id')->constrained();
            $table->dateTime('reversed_at')->nullable();
            $table->string('reverse_reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE leases ADD CONSTRAINT leases_dates CHECK (end_date > start_date AND billing_from >= start_date AND due_day BETWEEN 1 AND 31)');
        DB::statement('ALTER TABLE meter_readings ADD CONSTRAINT meter_readings_order CHECK (new_value >= old_value)');
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_paid CHECK (paid <= total)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_split CHECK (amount > 0 AND amount = rent_amount + utility_amount)');
    }

    public function down(): void
    {
        foreach (['payments', 'meter_readings', 'invoice_lines', 'invoices', 'lease_rent_steps', 'leases', 'tenants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
