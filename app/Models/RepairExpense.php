<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class RepairExpense extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'spent_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('reversed_at');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }

    public function ledgerTransaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function auditLabel(): string
    {
        return $this->vendor.', '.number_format($this->amount, 0, ',', '.').' đ';
    }
}
