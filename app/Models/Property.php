<?php

namespace App\Models;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\UnitStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use Auditable, HasFactory;

    public const TERMS = [6 => '6 tháng', 12 => '1 năm', 36 => '3 năm', 60 => '5 năm', 84 => '7 năm'];

    protected $fillable = ['owner_id', 'type', 'name', 'address', 'area_m2', 'desired_term_months', 'status', 'note'];

    protected $attributes = ['status' => 'dang_quan_ly'];

    protected function casts(): array
    {
        return [
            'type' => PropertyType::class,
            'status' => PropertyStatus::class,
            'area_m2' => 'decimal:2',
        ];
    }

    /** Nhà trọ có nhiều phòng; tài sản khác có đúng một đơn vị cho thuê. */
    public function createUnits(int $rooms = 1): void
    {
        if ($this->type !== PropertyType::NhaTro) {
            $this->units()->create(['name' => 'Toàn bộ', 'status' => UnitStatus::Trong]);

            return;
        }

        for ($i = 1; $i <= $rooms; $i++) {
            $this->units()->create(['name' => "Phòng {$i}", 'status' => UnitStatus::Trong]);
        }
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function repairJobs(): HasMany
    {
        return $this->hasMany(RepairJob::class);
    }

    public function commissionRules(): HasMany
    {
        return $this->hasMany(CommissionRule::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
