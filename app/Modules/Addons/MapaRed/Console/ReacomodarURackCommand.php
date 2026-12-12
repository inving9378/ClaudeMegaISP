<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\ReacomodarURackService;
use Illuminate\Console\Command;

/** #2789 — reacomodo de U de un rack con ODF por buffer. Vista previa por defecto; site y rack por nombre, nunca por id de otro entorno. */
class ReacomodarURackCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:reacomodar-u-rack {--site= : nombre del site (o su id en ESTE entorno)} {--rack= : nombre del rack dentro del site} {--solo-odf : mueve solo los ODF; switches y OLT conservan su U (#2792)} {--aplicar : escribe (sin esto solo vista previa)} {--deshacer= : ruta de un respaldo a restaurar} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#2789: apila los equipos de un rack (orden actual, sin huecos) con las U que pide su disposición; solo rack_u/alto_u. Vista previa por defecto; --deshacer=<respaldo>. '
        .'Correr DESPUÉS de mapared:disposicion-reconfigurar. En PRODUCCIÓN lo corre Irving, con entrada previa en docs/bitacora/.';

    public function tablasQueEscribe(): array
    {
        return ['mapared_devices'];
    }

    public function handle(ReacomodarURackService $svc): int
    {
        if ($ruta = $this->option('deshacer')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            $r = $svc->deshacer((string) $ruta);
            if ($r['error']) {
                $this->error($r['error']);

                return self::FAILURE;
            }
            foreach ($r['equipos'] as $id => $m) {
                $this->line("  equipo {$id}: {$m}");
            }
            $this->bitacoraCandado(['lote' => basename((string) $ruta), 'filas_tocadas' => count($r['equipos']), 'reversa' => 'no aplica (es la reversa)']);

            return self::SUCCESS;
        }

        $rack = $this->resolverRack();
        if (! $rack) {
            return self::FAILURE;
        }
        $p = $svc->propuesta($rack, (bool) $this->option('solo-odf'));
        $this->info("Rack «{$rack->name}» (#{$rack->id}): {$p['estado']}".($p['motivo'] ? " ({$p['motivo']})" : '')." — {$p['usadas']}U de {$p['capacidad']}U");
        foreach ($p['equipos'] as $id => $x) {
            $this->line(sprintf('  #%d %s: U %s·%sU → U %d·%dU', $id, $x['nombre'], $x['rack_u_antes'] ?? '—', $x['alto_u_antes'] ?? '—', $x['rack_u'], $x['alto_u']));
        }
        if (! $this->option('aplicar')) {
            $this->line('Vista previa: no se escribió nada. Usa --aplicar para escribir.');

            return $p['estado'] === 'no_cabe' ? self::FAILURE : self::SUCCESS;
        }
        if ($p['estado'] === 'no_cabe') {
            $this->error('No se escribió nada: '.$p['motivo']);

            return self::FAILURE;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $r = $svc->aplicar($rack, (bool) $this->option('solo-odf'));
        foreach ($r['equipos'] as $id => $m) {
            $this->line("- equipo {$id}: {$m}");
        }
        $this->line('- Respaldo: '.($r['archivo'] ?? '(no hizo falta)'));
        $this->bitacoraCandado(['lote' => $r['archivo'] ? basename($r['archivo']) : null, 'filas_tocadas' => count($r['equipos']),
            'reversa' => $r['archivo'] ? "php artisan mapared:reacomodar-u-rack --deshacer={$r['archivo']} --confirmar-produccion=\"APLICAR EN PRODUCCION\"" : null]);

        return self::SUCCESS;
    }

    private function resolverRack(): ?MapaRedDevice
    {
        $site = trim((string) $this->option('site'));
        $nombre = trim((string) $this->option('rack'));
        if ($site === '' || $nombre === '') {
            $this->error('Indica --site=<nombre> y --rack=<nombre del rack>.');

            return null;
        }
        $layers = MapaRedLayer::where('dialog', 'site')->get()
            ->filter(fn ($l) => mb_strtolower((string) ($l->data['name'] ?? '')) === mb_strtolower($site) || (ctype_digit($site) && (int) $l->id === (int) $site));
        if ($layers->count() !== 1) {
            $this->error($layers->isEmpty() ? "No se encontró el site «{$site}»." : "El site «{$site}» es ambiguo ({$layers->count()} coincidencias): usa su id.");

            return null;
        }
        $racks = MapaRedDevice::where('type', 'rack')->where('layer_id', $layers->first()->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($nombre)])->get();
        if ($racks->count() !== 1) {
            $this->error($racks->isEmpty() ? "No se encontró el rack «{$nombre}» en ese site." : "Hay {$racks->count()} racks llamados «{$nombre}» en ese site.");

            return null;
        }

        return $racks->first();
    }
}
