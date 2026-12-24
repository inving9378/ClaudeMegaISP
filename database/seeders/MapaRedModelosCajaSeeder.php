<?php

namespace Database\Seeders;

use App\Modules\Addons\MapaRed\Models\MapaRedModeloCaja;
use Illuminate\Database\Seeder;

/** #3229 — repone los modelos de caja genéricos que falten (la migración ya los inserta). */
class MapaRedModelosCajaSeeder extends Seeder
{
    public function run(): void
    {
        MapaRedModeloCaja::sembrar();
    }
}
