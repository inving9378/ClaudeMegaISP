<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\DisposicionInventarioService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** #1667 — inventario de SOLO LECTURA de equipos y cómo se dibujan hoy. Con --json guarda el detalle (solo ids). */
class DisposicionInventarioCommand extends Command
{
    protected $signature = 'mapared:disposicion-inventario {--tipo= : router|switch|organizer|olt} {--site= : id de la capa (site)} {--json : guarda el detalle por equipo en storage/app/mapared/inventario-disposicion.json}';

    protected $description = '#1667: inventario (solo lectura) de routers, switches, ODF y OLT: puertos, datos colgados y cómo se dibujan hoy.';

    public function handle(DisposicionInventarioService $svc): int
    {
        $site = $this->option('site');
        $equipos = $svc->equipos($this->option('tipo') ?: null, $site !== null && $site !== '' ? (int) $site : null);
        $resumen = $svc->resumen($equipos);

        $filas = [];
        foreach ($resumen as $tipo => $r) {
            $dib = implode('; ', array_map(fn ($k, $v) => "{$v} × {$k}", array_keys($r['dibujos']), $r['dibujos']));
            $filas[] = [$tipo, $r['equipos'], $r['en_rack'], $r['puertos'], $r['conectados'], $r['hilos'], $r['con_zona'], $r['con_mediciones'], $r['config_nueva'], $r['repetidos'], $dib];
        }
        $this->table(['Tipo', 'Equipos', 'En rack', 'Puertos', 'Conectados', 'Hilos', 'Con zona', 'Medidos', 'Config nueva', 'Núm. repetidos', 'Cómo se dibuja hoy'], $filas);

        if ($this->option('json')) {
            $ruta = 'mapared/inventario-disposicion.json';
            Storage::disk('local')->put($ruta, json_encode(['fecha' => now()->toDateTimeString(), 'resumen' => $resumen, 'equipos' => $equipos], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $this->info('Detalle guardado en storage/app/'.$ruta);
        }

        return self::SUCCESS;
    }
}
