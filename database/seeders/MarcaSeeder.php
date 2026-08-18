<?php

namespace Database\Seeders;

use App\Models\Marca;
use Illuminate\Database\Seeder;

class MarcaSeeder extends Seeder
{
    public function run(): void
    {
        $marcas = [
            'Fiat', 'Chevrolet', 'Ford', 'Volkswagen', 'Renault', 'Peugeot',
            'Toyota', 'Nissan', 'Honda', 'Hyundai', 'Kia', 'Citroën',
            'Mercedes-Benz', 'BMW', 'Audi', 'Jeep', 'Suzuki', 'Mitsubishi',
            'Dodge', 'Ram', 'Chery', 'Changan', 'Baic',
        ];

        foreach ($marcas as $nombre) {
            Marca::firstOrCreate(['nombre' => $nombre]);
        }
    }
}