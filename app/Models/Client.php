<?php

namespace App\Models;

use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'uuid',
    'first_name',
    'last_name',
    'document_type',
    'document_number',
    'birth_date',
    'gender',
    'phone',
    'email',
    'password',
    'is_active',
    'email_verified_at',
    'last_login_at',
])]
#[Hidden([
    'password',
    'remember_token',
    'profile_photo',
    'whatsapp_consent_id',
    'whatsapp_opted_in_at',
])]
class Client extends Authenticatable
{
    /** @use HasFactory<ClientFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function medicalResults(): HasMany
    {
        return $this->hasMany(MedicalResult::class);
    }

    public function profilePhotoVersion(): ?string
    {
        return $this->profile_photo === null ? null : hash('xxh128', $this->profile_photo);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'whatsapp_opted_in_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }
}
