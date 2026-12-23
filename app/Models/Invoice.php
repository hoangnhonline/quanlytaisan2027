<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Lập và thay đổi qua App\Billing\InvoiceService. */
class Invoice extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $attributes = ['paid' => 0];

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date:Y-m-d',
            'period_end' => 'immutable_date:Y-m-d',
            'due_date' => 'immutable_date:Y-m-d',
            'total' => 'integer',
            'paid' => 'integer',
            'status' => InvoiceStatus::class,
        ];
    }

    /** Khách ghi mã này trong nội dung chuyển khoản. */
    public function code(): string
    {
        return 'HD'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function remaining(): int
    {
        return $this->total - $this->paid;
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, [InvoiceStatus::ChoThu, InvoiceStatus::ThuMotPhan], true) && $this->due_date->lt(today());
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::ChoThu, InvoiceStatus::ThuMotPhan]);
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->unpaid()->whereDate('due_date', '<', today());
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
