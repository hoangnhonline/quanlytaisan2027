<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\OwnerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Owner extends Model
{
    /** @use HasFactory<OwnerFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['name', 'residence', 'phone', 'email', 'bank_account', 'reserve_limit'];

    protected $hidden = ['bank_account'];

    protected array $auditRedacted = ['bank_account'];

    protected function casts(): array
    {
        return ['bank_account' => 'encrypted', 'reserve_limit' => 'integer'];
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function commissionRules(): HasMany
    {
        return $this->hasMany(CommissionRule::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
