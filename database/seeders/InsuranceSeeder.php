<?php

namespace Database\Seeders;

use App\Repositories\InsuranceRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class InsuranceSeeder extends Seeder
{
    private const INSURANCES = [
        ['ARS Universal', 'ars-universal.png'],
        ['Humano', 'humano.png'],
        ['SeNaSa', 'senasa.webp'],
        ['ARS CMD', 'ars-cmd.png'],
        ['ARS SIMAG', 'ars-simag.png'],
        ['ARS Renacer', 'ars-renacer.png'],
        ['ARS Futuro', 'ars-futuro.png'],
        ['BMI', 'bmi.png'],
        ['ARS Yunen', 'ars-yunen.png'],
        ['ARS MetaSalud', 'metasalud.png'],
        ['MAPFRE Salud ARS', 'mapfre.webp'],
    ];

    public function run(InsuranceRepository $insurances): void
    {
        $disk = Storage::disk('public');

        foreach (self::INSURANCES as $index => [$name, $filename]) {
            $slug = Str::slug($name);
            $path = 'insurances/'.$filename;
            $insurance = $insurances->findBySlug($slug);

            if ($insurance !== null && $insurance->logo_path !== $path) {
                continue;
            }

            if (! $disk->exists($path) && ! $disk->put($path, File::get(resource_path('js/Assets/images/insurance/'.$filename)))) {
                throw new RuntimeException('No se pudo copiar el logo de '.$name.'.');
            }

            if ($insurance === null) {
                $insurances->createSeeded($slug, $name, $path, $index + 1);
            }
        }
    }
}
