<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->down();

        try {
            foreach (['update', 'delete'] as $event) {
                DB::unprepared(<<<SQL
                    CREATE TRIGGER audit_logs_no_{$event} BEFORE {$event} ON audit_logs
                    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'
                SQL);
            }
        } catch (QueryException $e) {
            // 1419: MySQL bật binary log và user không có quyền tạo trigger.
            if (($e->errorInfo[1] ?? null) === 1419) {
                throw new RuntimeException(
                    'MySQL chưa cho phép tạo trigger bảo vệ nhật ký. '
                    .'Nhờ quản trị máy chủ chạy: SET PERSIST log_bin_trust_function_creators = 1; rồi chạy lại php artisan migrate.',
                    previous: $e,
                );
            }

            throw $e;
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
    }
};
