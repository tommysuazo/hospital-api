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
use Illuminate\Support\Facades\Storage;
use SensitiveParameter;

class AccountProfileService
{
    private const PHOTO_DIRECTORY = 'client-profile-photos';

    private const PHOTO_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(
        private readonly ClientRepository $clients,
        private readonly UserRepository $users,
        private readonly AuditService $audit,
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
            $client = $this->clients->lockForUpdate($client);
            if (! $client->is_active) {
                throw new KnownException('Esta cuenta ya no está activa.');
            }

            $disk = Storage::disk('local');
            $directory = self::PHOTO_DIRECTORY;
            $oldPhoto = $this->photoFilename($client);
            $timestamp = now()->getTimestampMs();
            $extension = $photo->extension();
            do {
                $filename = "profile-{$client->id}-{$timestamp}.{$extension}";
                $path = "{$directory}/{$filename}";
                $timestamp++;
            } while ($filename === $oldPhoto || $disk->exists($path));

            DB::afterRollBack(fn () => $disk->delete($path));
            if ($disk->putFileAs($directory, $photo, $filename, 'private') === false) {
                throw new KnownException('No se pudo guardar la foto de perfil.');
            }

            $this->clients->updateProfilePhoto($client, $filename);
            $this->audit->account('updated', $client, $client);

            if ($oldPhoto !== null) {
                DB::afterCommit(fn () => $disk->delete("{$directory}/{$oldPhoto}"));
            }
        });
    }

    /** @return array{stream: resource, mime: string}|null */
    public function photo(Client $client, string $version): ?array
    {
        $filename = $this->photoFilename($client);
        if ($filename === null || $client->profilePhotoVersion() !== $version) {
            return null;
        }

        $stream = Storage::disk('local')->readStream(self::PHOTO_DIRECTORY.'/'.$filename);
        if (! is_resource($stream)) {
            return null;
        }

        return ['stream' => $stream, 'mime' => self::PHOTO_TYPES[pathinfo($filename, PATHINFO_EXTENSION)]];
    }

    private function photoFilename(Client $client): ?string
    {
        $filename = $client->profile_photo;

        return $filename !== null && preg_match('/^profile-'.$client->id.'-[0-9]+\.(?:jpe?g|png|webp)$/D', $filename)
            ? $filename
            : null;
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
