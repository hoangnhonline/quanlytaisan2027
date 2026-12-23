<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class Document extends Model
{
    use Auditable;

    /** Vùng riêng tư, không nằm trong public. */
    public const DISK = 'local';

    protected $fillable = ['documentable_type', 'documentable_id', 'kind', 'title', 'path', 'original_name', 'expires_at', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'expires_at' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        // Chỉ xóa tệp sau khi database đã xóa xong, để lỗi giữa chừng không làm mất tệp.
        static::deleted(fn (self $document) => DB::afterCommit(
            fn () => Storage::disk(self::DISK)->delete($document->path),
        ));
    }

    public function temporaryUrl(): string
    {
        return URL::temporarySignedRoute('documents.show', now()->addMinutes(30), $this);
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
