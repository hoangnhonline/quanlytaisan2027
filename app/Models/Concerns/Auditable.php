<?php

namespace App\Models\Concerns;

use App\Enums\AuditAction;
use App\Models\AuditLog;

/**
 * Tự ghi nhật ký khi tạo, sửa, xóa model.
 * Khai báo $auditRedacted cho trường nhạy cảm: nhật ký chỉ ghi là có thay đổi, không ghi giá trị.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (self $model) => $model->writeAudit(
            AuditAction::Created,
            null,
            $model->auditValues($model->getAttributes()),
        ));

        static::updated(function (self $model): void {
            $after = $model->auditValues($model->getChanges());

            if ($after === []) {
                return;
            }

            $before = array_intersect_key($model->getRawOriginal(), $after);

            $model->writeAudit(AuditAction::Updated, $model->auditValues($before), $after);
        });

        static::deleted(fn (self $model) => $model->writeAudit(
            AuditAction::Deleted,
            $model->auditValues($model->getRawOriginal()),
            null,
        ));
    }

    public function auditLabel(): string
    {
        return (string) ($this->getAttribute('name') ?? $this->getKey());
    }

    private function auditValues(array $values): array
    {
        $values = array_diff_key($values, array_flip(['created_at', 'updated_at', 'remember_token']));

        foreach ($this->auditRedacted ?? [] as $key) {
            if (isset($values[$key])) {
                $values[$key] = '[đã ẩn]';
            }
        }

        return $values;
    }

    private function writeAudit(AuditAction $action, ?array $before, ?array $after): void
    {
        AuditLog::record($action, subject: $this, before: $before, after: $after);
    }
}
