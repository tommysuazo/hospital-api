<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\User;
use App\Repositories\DoctorRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StaffProfilePhotoService
{
    private const URL_PREFIX = '/storage/';

    public function __construct(
        private readonly UserRepository $users,
        private readonly DoctorRepository $doctors,
    ) {}

    public function update(User $user, array $data): void
    {
        if (! isset($data['photo']) && ! ($data['remove_photo'] ?? false)) {
            return;
        }

        $directory = "users/{$user->uuid}";
        $oldPath = $this->ownedPath($user, $directory);
        $disk = Storage::disk('public');
        $photo = null;

        if (isset($data['photo'])) {
            $path = $disk->putFile($directory, $data['photo']);
            if ($path === false) {
                throw new KnownException('No se pudo guardar la foto de perfil.');
            }

            DB::afterRollBack(fn () => $disk->delete($path));
            $photo = self::URL_PREFIX.$path;
        }

        $this->users->updateProfilePhoto($user, $photo);

        if ($oldPath !== null) {
            DB::afterCommit(fn () => $disk->delete($oldPath));
        }
    }

    private function ownedPath(User $user, string $directory): ?string
    {
        $photo = $user->profile_photo;
        if ($photo === null || ! str_starts_with($photo, self::URL_PREFIX)) {
            return null;
        }

        $path = substr($photo, strlen(self::URL_PREFIX));
        if (dirname($path) === $directory) {
            return $path;
        }

        if (str_starts_with($path, 'doctors/') && ($doctor = $this->doctors->findForAccount($user))
            && dirname($path) === "doctors/{$doctor->uuid}") {
            return $path;
        }

        return null;
    }
}
