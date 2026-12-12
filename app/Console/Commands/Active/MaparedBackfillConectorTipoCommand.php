<?php

namespace App\Console\Commands\Active;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use Illuminate\Console\Command;

/**
 * #2773 (F2 de #2721) — asigna conector_tipo a los puertos que lo tienen vacío, tomando el
 * conector_defecto de la plantilla del modelo de catálogo. Solo equipos con modelo_id (de catálogo);
 * el resto queda vacío. Idempotente (solo toca vacíos). Por defecto SOLO simula: --aplicar escribe.
 */
class MaparedBackfillConectorTipoCommand extends Command
{
    protected $signature = 'mapared:backfill-conector-tipo {--aplicar : Escribe los cambios (sin esto solo simula)}';

    protected $description = 'Rellena conector_tipo vacío de puertos desde conector_defecto del modelo de catálogo (dry-run por defecto)';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $t = ['equipos' => 0, 'puertos_vacios' => 0, 'asignables' => 0, 'sin_plantilla' => 0, 'sin_catalogo' => 0];

        $sinCatalogo = MapaRedDevicePort::query()
            ->where(fn ($q) => $q->whereNull('conector_tipo')->orWhere('conector_tipo', ''))
            ->whereIn('device_id', MapaRedDevice::query()->whereNull('modelo_id')->select('id'))
            ->count();
        $t['sin_catalogo'] = $sinCatalogo;

        $modelos = [];
        MapaRedDevice::query()->whereNotNull('modelo_id')->chunkById(200, function ($equipos) use (&$t, $aplicar, &$modelos) {
            foreach ($equipos as $eq) {
                $mapa = [];
                $modelo = $modelos[$eq->modelo_id] ??= MapaRedEquipoModelo::with('plantillas')->find($eq->modelo_id);
                foreach ($modelo?->plantillas ?? [] as $p) {
                    if (! $p->conector_defecto) {
                        continue;
                    }
                    for ($i = 0; $i < $p->cantidad; $i++) {
                        $n = $p->numeracion_inicio + $i;
                        $mapa[$p->grupo . ' ' . ($n <= 9 ? '0' . $n : $n)] = $p->conector_defecto;
                    }
                }
                $vacios = MapaRedDevicePort::where('device_id', $eq->id)
                    ->where(fn ($q) => $q->whereNull('conector_tipo')->orWhere('conector_tipo', ''))
                    ->get(['id', 'name']);
                if ($vacios->isEmpty()) {
                    continue;
                }
                $t['equipos']++;
                foreach ($vacios as $pt) {
                    $t['puertos_vacios']++;
                    if (! isset($mapa[$pt->name])) {
                        $t['sin_plantilla']++;
                        continue;
                    }
                    $t['asignables']++;
                    if ($aplicar) {
                        MapaRedDevicePort::where('id', $pt->id)->update(['conector_tipo' => $mapa[$pt->name]]);
                    }
                }
            }
        });

        $this->info(($aplicar ? 'APLICADO' : 'DRY-RUN (no se escribió nada)') . ': ' . json_encode($t));

        return self::SUCCESS;
    }
}
