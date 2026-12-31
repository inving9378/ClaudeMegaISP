<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use App\Modules\Addons\MapaRed\Services\DropAutomaticoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #3127 — completa la columna canónica `client_main_information.geodata` con la legada `geo_data`.
 * Solo llena `geodata` vacía: nunca pisa un valor (en conflicto manda `geodata`) ni toca `geo_data`.
 * En seco por defecto. Con `--aplicar` guarda antes la lista de ids en storage/app (para revertir:
 * volver `geodata` a NULL en esos ids). Salida: solo conteos.
 */
class UnificarCoordenadasCommand extends Command
{
    protected $signature = 'mapared:unificar-coordenadas {--aplicar : escribe; sin esto solo cuenta}';

    protected $description = '#3127: copia geo_data a geodata donde falte (en seco por defecto).';

    public function handle(): int
    {
        $copiar = [];
        $distintas = 0;
        $lejanas = 0;
        foreach (DB::table('client_main_information')->whereRaw("TRIM(IFNULL(geo_data, '')) <> ''")
            ->select(['id', 'geodata', 'geo_data'])->lazyById(1000) as $f) {
            if (trim((string) $f->geodata) === '') {
                $copiar[$f->id] = ['geodata' => $f->geodata, 'geo_data' => $f->geo_data];

                continue;
            }
            $a = DropAutomaticoService::puntoDeTexto((string) $f->geodata);
            $b = DropAutomaticoService::puntoDeTexto((string) $f->geo_data);
            if (str_replace(' ', '', $f->geodata) !== str_replace(' ', '', $f->geo_data)) {
                $distintas++;
                if ($a && $b && MapaRedDrop::haversine(...array_merge($a, $b)) > 20) {
                    $lejanas++;
                }
            }
        }

        $this->line('Fichas a completar (geodata vacía, geo_data con valor): '.count($copiar));
        $this->line("Fichas con ambas distintas (manda geodata, no se tocan): {$distintas}; a más de 20 m: {$lejanas}");

        if (! $this->option('aplicar')) {
            $this->line('En seco: no se escribió nada.');

            return self::SUCCESS;
        }
        if (! $copiar) {
            return self::SUCCESS;
        }

        $ruta = storage_path('app/respaldos/coordenadas-'.now()->format('Ymd-His').'.json');
        if (! is_dir(dirname($ruta))) {
            mkdir(dirname($ruta), 0750, true);
        }
        if (file_put_contents($ruta, json_encode($copiar)) === false) {
            $this->error('No se pudo guardar el respaldo; no se escribió nada.');

            return self::FAILURE;
        }

        $escritas = 0;
        foreach (array_chunk(array_keys($copiar), 500) as $ids) {
            $escritas += DB::table('client_main_information')->whereIn('id', $ids)
                ->whereRaw("TRIM(IFNULL(geodata, '')) = ''")->update(['geodata' => DB::raw('geo_data')]);
        }
        // update() directo no pasa por el observer: la caché de zona del mapa se invalida aquí.
        MapaRedProyectRepository::invalidateNodesCache();
        $this->info("Escritas: {$escritas}. Respaldo: {$ruta}");

        return self::SUCCESS;
    }
}
