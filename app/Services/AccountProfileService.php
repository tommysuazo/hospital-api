<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\Client;
use App\Models\User;
use App\Repositories\ClientRepository;
use App\Repositories\UserRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

class AccountProfileService
{
    public function __construct(
        private readonly ClientRepository $clients,
        private readonly UserRepository $users,
        private readonly AuditService $audit,
        private readonly ClientProfilePhotoService $photos,
    ) {}

    public function details(Client|User $account): Client|User
    {
        return $account instanceof User ? $this->users->loadStaffDetails($account) : $account;
    }

    public function updatePhone(Client|User $account, ?string $phone): void
    {
        DB::transaction(function () use ($account, $phone): void {
            if ($account instanceof Client) {
                $account = $this->clients->lockForUpdate($account);
            }
            $repository = $account instanceof Client ? $this->clients : $this->users;
            $repository->updateProfile($account, ['phone' => $phone]);
            if ($account->wasChanged('phone')) {
                $this->audit->account('updated', $account, $account);
            }
        });
    }

    public function updatePhoto(Client $client, UploadedFile $photo): void
    {
        DB::transaction(function () use ($client, $photo): void {
            $client = $this->photos->replace($client, $photo);
            $this->audit->account('updated', $client, $client);
        });
    }

    public function changePassword(
        Client|User $account,
        #[SensitiveParameter] string $currentPassword,
        #[SensitiveParameter] string $password,
    ): Client|User {
        return DB::transaction(function () use ($account, $currentPassword, $password): Client|User {
            $locked = $account instanceof Client ? $this->clients->lockForUpdate($account) : $this->users->lockAccount($account->id);

            if (! $locked?->is_active) {
                throw new KnownException('Esta cuenta ya no está activa.');
            }

            if (! Hash::check($currentPassword, $locked->password)) {
                throw new KnownException('La contraseña actual es incorrecta.');
            }

            if ($locked instanceof Client) {
                $this->clients->updatePassword($locked, $password);
                $this->clients->invalidateAccess($locked);
            } else {
                $this->users->updateStaffAccount($locked, ['password' => $password]);
                $this->users->invalidateAccess($locked);
            }

            $this->audit->account('password_changed', $locked, $locked);

            return $locked;
        });
    }
}
