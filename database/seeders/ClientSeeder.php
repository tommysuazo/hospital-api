<?php

namespace Database\Seeders;

use App\Models\Client;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ClientSeeder extends Seeder
{
    private const LEGACY_EMAIL = 'tommysuazoxd@gmail.com';

    /** @return list<string> */
    public static function emails(): array
    {
        return array_map(fn (int $number): string => "client{$number}@example.test", range(1, 10));
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            Client::query()->where('email', self::LEGACY_EMAIL)->delete();

            foreach (self::emails() as $index => $email) {
                $client = Client::withTrashed()->where('email', $email)->lockForUpdate()->first();
                $data = [
                    'email' => $email,
                    'password' => 'password',
                    'is_active' => true,
                    'email_verified_at' => $client?->email_verified_at ?? now(),
                ];

                if ($client === null) {
                    Client::factory()->withSpanishName()->create($data);
                } else {
                    if ($client->first_name === 'Cliente' && $client->last_name === (string) ($index + 1)) {
                        $data += Client::factory()->state(['gender' => $client->gender])->withSpanishName()->make()
                            ->only(['first_name', 'last_name']);
                    }

                    $client->forceFill([...$data, 'deleted_at' => null])->save();
                }
            }

            $this->call(ClientProfilePhotoSeeder::class);
        });
    }
}
