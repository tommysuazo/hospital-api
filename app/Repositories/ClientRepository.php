<?php

namespace App\Repositories;

use App\Models\Client;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class ClientRepository
{
    public function paginateForStaff(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? null;
        $sort = $filters['sort'] ?? null;
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        $query = Client::query()
            ->select(['id', 'uuid', 'first_name', 'last_name', 'document_type', 'document_number', 'email', 'phone', 'is_active', 'created_at', 'profile_photo'])
            ->when($status !== null, fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $name = $query->getConnection()->getDriverName() === 'sqlite'
                    ? "trim(first_name) || ' ' || trim(last_name)"
                    : "concat(trim(first_name), ' ', trim(last_name))";

                $query->where(fn (Builder $match) => $match
                    ->whereRaw("{$name} like ?", [$pattern])
                    ->orWhereLike('document_number', $pattern)
                    ->orWhereLike('email', $pattern)
                    ->orWhereLike('phone', $pattern));
            });

        if ($sort === null) {
            return $query->orderByDesc('id')->paginate(10)->withQueryString();
        }

        match ($sort) {
            'name' => $query->orderBy('first_name', $direction)->orderBy('last_name', $direction),
            'documentNumber' => $query->orderBy('document_number', $direction),
            'email' => $query->orderBy('email', $direction),
            'phone' => $query->orderBy('phone', $direction),
            'registeredAt' => $query->orderBy('created_at', $direction),
            'isActive' => $query->orderBy('is_active', $direction === 'asc' ? 'desc' : 'asc'),
            default => $query,
        };

        return $query->orderBy('first_name')->orderBy('last_name')->orderBy('id')->paginate(10)->withQueryString();
    }

    public function recentAppointments(Client $client): Collection
    {
        return $client->appointments()->with('doctor.user:id,first_name,last_name')
            ->orderByDesc('appointment_date')->orderByDesc('turn_number')->orderByDesc('id')->limit(5)->get();
    }

    public function recentResults(Client $client): Collection
    {
        return $client->medicalResults()->with('translations')
            ->latest()->orderByDesc('id')->limit(5)->get();
    }

    public function findActiveByEmail(string $email): ?Client
    {
        return Client::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->first();
    }

    public function findActiveById(int $id): ?Client
    {
        return Client::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->first();
    }

    public function findActiveByUuid(string $uuid): ?Client
    {
        return Client::query()
            ->where('uuid', $uuid)
            ->where('is_active', true)
            ->first();
    }

    /** @return Collection<int, Client> */
    public function getActiveAppointmentDirectory(): Collection
    {
        return Client::query()
            ->select(['id', 'uuid', 'first_name', 'last_name', 'document_number', 'email', 'phone'])
            ->where('is_active', true)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    public function create(array $data): Client
    {
        return Client::query()->create([
            'uuid' => $data['uuid'],
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'document_type' => $data['document_type'],
            'document_number' => $data['document_number'],
            'birth_date' => $data['birth_date'],
            'gender' => $data['gender'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'password' => $data['password'],
            'is_active' => true,
        ]);
    }

    public function markEmailAsVerified(Client $client): void
    {
        if ($client->email_verified_at === null) {
            $client->email_verified_at = now();
            $client->save();
        }
    }

    public function updateProfile(Client $client, array $data): void
    {
        $client->fill(Arr::only($data, ['first_name', 'last_name', 'document_type', 'document_number', 'birth_date', 'gender', 'phone']));
        if ($client->isDirty('phone')) {
            $client->forceFill(['whatsapp_consent_id' => null, 'whatsapp_opted_in_at' => null]);
        }
        $client->save();
    }

    public function updateWhatsAppConsent(Client $client, ?string $consent): void
    {
        $client->forceFill([
            'whatsapp_consent_id' => $consent,
            'whatsapp_opted_in_at' => $consent === null ? null : now(),
        ])->save();
    }

    public function updateProfilePhoto(Client $client, string $filename): void
    {
        $client->forceFill(['profile_photo' => $filename])->save();
    }

    public function lockForUpdate(Client $client): Client
    {
        return Client::query()->lockForUpdate()->findOrFail($client->id);
    }

    public function updateStatus(Client $client, bool $active): void
    {
        $client->update(['is_active' => $active]);
    }

    public function updateLastLogin(Client $client): void
    {
        $client->last_login_at = now();
        $client->save();
    }

    public function updatePassword(Client $client, string $password): void
    {
        $client->password = $password;
        $client->save();
    }

    public function invalidateAccess(Client $client): void
    {
        $client->remember_token = Str::random(60);
        $client->save();
        $client->tokens()->delete();
    }
}
