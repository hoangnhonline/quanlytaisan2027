<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'role', 'owner_id', 'is_active', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_active' => true];

    protected array $auditRedacted = ['password'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if ($user->role !== Role::ChuNha) {
                $user->owner_id = null;
            } elseif (! $user->owner_id) {
                throw ValidationException::withMessages([
                    'data.owner_id' => 'Tài khoản chủ nhà phải gắn với một chủ nhà.',
                ]);
            }
        });

        static::updating(function (self $user): void {
            $wasActiveDirector = $user->getOriginal('role') === Role::GiamDoc && $user->getOriginal('is_active');
            $isActiveDirector = $user->role === Role::GiamDoc && $user->is_active;

            if (! $wasActiveDirector || $isActiveDirector) {
                return;
            }

            $anotherExists = static::query()
                ->whereKeyNot($user->getKey())
                ->where('role', Role::GiamDoc)
                ->where('is_active', true)
                ->lockForUpdate()
                ->exists();

            if (! $anotherExists) {
                throw ValidationException::withMessages([
                    'data.role' => 'Hệ thống phải còn ít nhất một giám đốc đang hoạt động.',
                ]);
            }
        });
    }

    /** Filament gọi hàm này ở mọi request, nên khóa tài khoản có hiệu lực ngay cả khi đang đăng nhập. */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return match ($panel->getId()) {
            'quan-tri' => $this->role->isStaff(),
            'chu-nha' => $this->role === Role::ChuNha,
            default => false,
        };
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }
}
