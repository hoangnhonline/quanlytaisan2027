<?php

namespace App\Models;

use App\Enums\UnitStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    use Auditable;

    protected $fillable = ['property_id', 'name', 'status'];

    protected $attributes = ['status' => 'trong'];

    protected function casts(): array
    {
        return ['status' => UnitStatus::class];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    /** Trạng thái đang thuê hay trống luôn suy ra từ hợp đồng. Phòng ngừng sử dụng giữ nguyên. */
    public function syncStatus(): void
    {
        $occupied = $this->leases()->occupiedOn(today())->exists();

        if ($occupied) {
            $this->update(['status' => UnitStatus::DangThue]);
        } elseif ($this->status === UnitStatus::DangThue) {
            $this->update(['status' => UnitStatus::Trong]);
        }
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('property')->property->name.' / '.$this->name;
    }
}
