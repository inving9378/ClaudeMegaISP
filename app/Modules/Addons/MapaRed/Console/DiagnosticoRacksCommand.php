<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\DiagnosticoRacksService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** #1714 — diagnóstico (SOLO LECTURA) de equipos en racks de sites vs el modelo nuevo. Con --json guarda el detalle (no se commitea). */
class DiagnosticoRacksCommand extends Command
{
    protected $signature = 'mapared:diagnostico-racks {--site= : id de la capa (site)} {--json : guarda el detalle en storage/app/mapared/diagnostico-racks.json}';

    protected $description = '#1714: qué equipos de racks de sites no tienen el diseño nuevo, qué se arregla solo (mapared:disposicion-reconfigurar) y qué pide captura humana. No escribe en la BD.';

    public function handle(DiagnosticoRacksService $svc): int
    {
        $site = $this->option('site');
        $filas = $svc->equipos($site !== null && $site !== '' ? (int) $site : null);

        $this->table(['Site', 'Rack', 'Equipo', 'Tipo', 'Estado', 'Faltan', 'Automático', 'Captura humana'], array_map(fn ($f) => [
            $f['site'], $f['rack'], $f['id'], $f['tipo'], $f['estado'], implode(',', $f['faltan']) ?: '-',
            implode(',', $f['automatico']) ?: '-', count($f['captura_humana']),
        ], $filas));

        $this->line('Resumen por tipo (genérico):');
        foreach ($svc->resumenPorTipo($filas) as $t => $r) {
            $this->line("  {$t}: {$r['equipos']} equipos; {$r['automatico']} se arreglan solos; {$r['con_captura_humana']} piden captura humana; sin nada pendiente {$r['sin_cambio']}.");
        }

        if ($this->option('json')) {
            $ruta = 'mapared/diagnostico-racks.json';
            Storage::disk('local')->put($ruta, json_encode(['fecha' => now()->toDateTimeString(), 'resumen' => $svc->resumenPorTipo($filas), 'equipos' => $filas], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $this->info('Detalle guardado en storage/app/'.$ruta.' (no se commitea).');
        }

        return self::SUCCESS;
    }
}
