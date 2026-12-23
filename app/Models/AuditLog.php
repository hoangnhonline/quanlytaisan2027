<?php

namespace App\Models;

use App\Enums\AuditAction;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use LogicException;

/** Nhật ký chỉ được thêm. Model chặn sửa/xóa; trigger trong MySQL chặn cả câu lệnh SQL trực tiếp. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'user_role' => Role::class,
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không được sửa nhật ký.'));
        static::deleting(fn () => throw new LogicException('Không được xóa nhật ký.'));
    }

    public static function record(
        AuditAction $action,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?User $user = null,
        ?string $label = null,
    ): self {
        $user ??= Auth::user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return static::create([
            'user_id' => $user?->getKey(),
            'user_name' => $user?->name,
            'user_role' => $user?->role,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label ?? ($subject && method_exists($subject, 'auditLabel') ? $subject->auditLabel() : null),
            'before' => $before,
            'after' => $after,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
