<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            // Mức tối đa mỗi lần chi khẩn cấp từ quỹ dự phòng, gồm cả phí. 0 = không cho chi.
            $table->unsignedBigInteger('reserve_limit')->default(0);
        });

        Schema::create('repair_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('title');
            $table->text('reason');
            $table->boolean('is_emergency')->default(false);
            $table->string('status', 20)->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->decimal('repair_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('current_rent')->default(0);
            $table->unsignedBigInteger('approved_option_id')->nullable();
            // Các mức tiền dưới đây là tiền làm, chưa gồm phí quản lý.
            $table->unsignedBigInteger('approved_amount')->default(0);
            $table->unsignedBigInteger('extra_amount')->nullable();
            $table->string('extra_reason', 1000)->nullable();
            $table->unsignedBigInteger('actual_cost')->default(0);
            $table->unsignedBigInteger('fee')->default(0);
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('repair_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_job_id')->constrained();
            $table->unsignedSmallInteger('version');
            $table->unsignedTinyInteger('position');
            $table->string('name');
            $table->unsignedSmallInteger('days');
            $table->unsignedBigInteger('expected_rent')->nullable();

            $table->unique(['repair_job_id', 'version', 'position']);
        });

        Schema::table('repair_jobs', fn (Blueprint $table) => $table->foreign('approved_option_id')->references('id')->on('repair_options'));

        Schema::create('repair_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_option_id')->constrained();
            $table->string('name');
            $table->unsignedBigInteger('amount');
        });

        Schema::create('repair_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_job_id')->constrained();
            $table->foreignId('option_id')->nullable()->constrained('repair_options');
            $table->string('decision', 30);
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('repair_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_job_id')->constrained();
            $table->string('idempotency_key', 100)->unique();
            $table->string('vendor');
            $table->unsignedBigInteger('amount');
            $table->dateTime('spent_at');
            $table->string('bank_ref', 100);
            $table->string('note', 500)->nullable();
            $table->foreignId('ledger_transaction_id')->constrained();
            $table->dateTime('reversed_at')->nullable();
            $table->string('reverse_reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        foreach (['update', 'delete'] as $event) {
            DB::unprepared(<<<SQL
                CREATE TRIGGER repair_approvals_no_{$event} BEFORE {$event} ON repair_approvals
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'repair_approvals is append-only'
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('repair_expenses');
        Schema::dropIfExists('repair_approvals');
        Schema::dropIfExists('repair_items');
        Schema::table('repair_jobs', fn (Blueprint $table) => $table->dropForeign(['approved_option_id']));
        Schema::dropIfExists('repair_options');
        Schema::dropIfExists('repair_jobs');
        Schema::table('owners', fn (Blueprint $table) => $table->dropColumn('reserve_limit'));
    }
};
