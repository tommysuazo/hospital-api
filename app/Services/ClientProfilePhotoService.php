<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\Client;
use App\Repositories\ClientRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ClientProfilePhotoService
{
    private const DIRECTORY = 'client-profile-photos';

    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(private readonly ClientRepository $clients) {}

    public function matchesCurrent(Client $client, UploadedFile $photo): bool
    {
        $filename = $this->filename($client);
        if ($filename === null) {
            return false;
        }

        $disk = Storage::disk('local');
        $path = self::DIRECTORY.'/'.$filename;
        if (! $disk->exists($path)) {
            return false;
        }

        $checksum = $disk->checksum($path, ['checksum_algo' => 'sha256']);

        return $checksum !== false && $checksum === hash_file('sha256', $photo->getRealPath());
    }

    public function replace(Client $client, UploadedFile $photo): Client
    {
        return DB::transaction(function () use ($client, $photo): Client {
            $client = $this->clients->lockForUpdate($client);
            if (! $client->is_active) {
                throw new KnownException('Esta cuenta ya no está activa.');
            }

            $disk = Storage::disk('local');
            $directory = self::DIRECTORY;
            $oldPhoto = $this->filename($client);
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
            if ($oldPhoto !== null) {
                DB::afterCommit(fn () => $disk->delete("{$directory}/{$oldPhoto}"));
            }

            return $client;
        });
    }

    /** @return array{stream: resource, mime: string}|null */
    public function read(Client $client, string $version): ?array
    {
        $filename = $this->filename($client);
        if ($filename === null || $client->profilePhotoVersion() !== $version) {
            return null;
        }

        $stream = Storage::disk('local')->readStream(self::DIRECTORY.'/'.$filename);
        if (! is_resource($stream)) {
            return null;
        }

        return ['stream' => $stream, 'mime' => self::TYPES[pathinfo($filename, PATHINFO_EXTENSION)]];
    }

    private function filename(Client $client): ?string
    {
        $filename = $client->profile_photo;

        return $filename !== null && preg_match('/^profile-'.$client->id.'-[0-9]+\.(?:jpe?g|png|webp)$/D', $filename)
            ? $filename
            : null;
    }
}
