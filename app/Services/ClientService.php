<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\Client;
use App\Repositories\ClientRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClientService
{
    public function __construct(
        private readonly ClientRepository $clientRepository,
        private readonly AuditService $audit,
    ) {}

    public function listForStaff(array $filters): LengthAwarePaginator
    {
        return $this->clientRepository->paginateForStaff($filters);
    }

    public function recentAppointments(Client $client): Collection
    {
        return $this->clientRepository->recentAppointments($client);
    }

    public function recentResults(Client $client): Collection
    {
        return $this->clientRepository->recentResults($client);
    }

    public function updateProfile(Client $client, array $data): void
    {
        try {
            DB::transaction(function () use ($client, $data): void {
                $client = $this->clientRepository->lockForUpdate($client);
                $this->clientRepository->updateProfile($client, $data);
                if ($client->wasChanged()) {
                    $this->audit->account('updated', $client);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw new KnownException('Ese documento ya está registrado para otro cliente.');
        }
    }

    public function setActive(Client $client, bool $active): void
    {
        DB::transaction(function () use ($client, $active): void {
            $client = $this->clientRepository->lockForUpdate($client);

            if ($client->is_active === $active) {
                return;
            }

            $this->clientRepository->updateStatus($client, $active);

            if (! $active) {
                $this->clientRepository->invalidateAccess($client);
            }
            $this->audit->account($active ? 'activated' : 'deactivated', $client);
        });
    }

    public function create(array $data): Client
    {
        return $this->clientRepository->create([
            ...$data,
            'uuid' => (string) Str::uuid(),
        ]);
    }

    public function findActiveByEmail(string $email): ?Client
    {
        return $this->clientRepository->findActiveByEmail($email);
    }

    public function findActiveById(int $id): ?Client
    {
        return $this->clientRepository->findActiveById($id);
    }

    public function markEmailAsVerified(Client $client): void
    {
        $this->clientRepository->markEmailAsVerified($client);
    }

    public function updateLastLogin(Client $client): void
    {
        $this->clientRepository->updateLastLogin($client);
    }

    public function resetPassword(Client $client, string $password): void
    {
        $this->clientRepository->updatePassword($client, $password);
        $this->clientRepository->invalidateAccess($client);
    }
}
