<?php

namespace App\Models;

use App\Enums\MedicalResultStatusEnum;
use Database\Factories\MedicalResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'uuid',
    'client_id',
    'appointment_id',
    'status',
    'published_at',
    'published_by',
    'withdrawn_at',
    'withdrawn_by',
    'created_by',
    'uploaded_by',
])]
class MedicalResult extends Model
{
    /** @use HasFactory<MedicalResultFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (MedicalResult $medicalResult): void {
            $medicalResult->uuid ??= (string) Str::uuid();
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function wasUploadedBy(User $user): bool
    {
        return $this->uploaded_by === $user->id;
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by')->withTrashed();
    }

    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by')->withTrashed();
    }

    public function isPublished(): bool
    {
        return $this->status === MedicalResultStatusEnum::Published->value && $this->published_at !== null;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', MedicalResultStatusEnum::Published->value)->whereNotNull('published_at');
    }

    public function scopeUnpublished(Builder $query): Builder
    {
        return $query->where(fn (Builder $result) => $result
            ->where('status', '!=', MedicalResultStatusEnum::Published->value)
            ->orWhereNull('published_at'));
    }

    public function displayStatus(): string
    {
        if ($this->isPublished()) {
            return MedicalResultStatusEnum::Published->value;
        }

        return $this->withdrawn_at ? 'withdrawn' : MedicalResultStatusEnum::Draft->value;
    }

    public function translations(): HasMany
    {
        return $this->hasMany(MedicalResultTranslation::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(MedicalResultDocument::class);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return [
            'status' => 'string',
            'uploaded_by' => 'integer',
            'published_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }
}
