<?php

namespace Database\Seeders;

use App\Http\Requests\Auth\UpdateProfilePhotoRequest;
use App\Models\Client;
use App\Services\ClientProfilePhotoService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ClientProfilePhotoSeeder extends Seeder
{
    public function run(ClientProfilePhotoService $photos): void
    {
        $sources = glob(public_path('images/clients/paciente_*.png')) ?: [];
        if ($sources === []) {
            return;
        }

        DB::transaction(function () use ($photos, $sources): void {
            foreach (ClientSeeder::emails() as $email) {
                $client = Client::query()->where('email', $email)->where('is_active', true)->lockForUpdate()->first();
                if ($client === null) {
                    continue;
                }

                $source = $sources[array_rand($sources)];
                $photo = new UploadedFile($source, basename($source), test: true);
                Validator::validate(['photo' => $photo], UpdateProfilePhotoRequest::uploadRules());

                if (! $photos->matchesCurrent($client, $photo)) {
                    $photos->replace($client, $photo);
                }
            }
        });
    }
}
