<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Services\ReconfigurarDisposicionService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;

/** #1668 (S2 de #1666) — reconfigurar disposición en modo SOLO REDIBUJAR. Vista previa por defecto. */
class DisposicionReconfigurarCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:disposicion-reconfigurar {--ids= : ids de equipo separados por coma} {--site= : id del site (layer) a limitar} {--tipo= : organizer|router|switch|olt} {--ajustar-u : ODF que no caben: crece hacia U libres contiguas debajo o usa la versión compacta (no mueve otros equipos)} {--aplicar : escribe (sin esto solo vista previa)} {--dry-run : alias explícito de la vista previa (no escribe; no se combina con --aplicar)} {--deshacer= : ruta de un respaldo a restaurar} {--confirmar-cada : pide confirmación por equipo con --aplicar} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#1668: reconfigura cómo se DIBUJAN ODF/router/switch (solo claves de data; no renumera, no toca conexiones ni U). '
        .'Vista previa por defecto. Para PRODUCCIÓN: lo corre Irving, con respaldo de BD y entrada previa en docs/bitacora/ (regla permanente); deshacer con --deshacer=<respaldo>.';

    public function tablasQueEscribe(): array
    {
        return ['mapared_devices'];
    }

    public function handle(ReconfigurarDisposicionService $svc): int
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

        $tipos = $this->option('tipo') ? [(string) $this->option('tipo')] : ReconfigurarDisposicionService::TIPOS;
        $q = MapaRedDevice::whereIn('type', $tipos)->orderBy('id');
        if ($this->option('ids')) {
            $q->whereIn('id', array_filter(array_map('intval', explode(',', (string) $this->option('ids')))));
        }
        if ($this->option('site')) {
            $q->where('layer_id', (int) $this->option('site'));
        }
        $equipos = $q->get();

        $opciones = ['ajustar_u' => (bool) $this->option('ajustar-u')];
        $cuenta = ['cambia' => 0, 'sin_cambio' => 0, 'omitido' => 0, 'informativo' => 0];
        $avisos = 0;
        foreach ($equipos as $e) {
            $p = $svc->propuesta($e, $opciones);
            $cuenta[$p['estado']]++;
            $avisos += $p['aviso_u'] ? 1 : 0;
            $linea = "#{$p['id']} {$p['tipo']}: {$p['estado']}";
            $this->line($linea.($p['motivo'] ? " ({$p['motivo']})" : '').($p['info'] ? " — {$p['info']}" : ''));
            foreach ($p['cambios'] as $k => $c) {
                $this->line("    {$k}: ".json_encode($c['antes']).' → '.json_encode($c['despues']));
            }
            if ($p['u_necesarias'] !== null) {
                $this->line("    U necesarias {$p['u_necesarias']} / actuales {$p['u_actuales']}".($p['aviso_u'] ? '  ⚠ '.$p['aviso_u'] : ''));
            }
        }
        $this->info("Resumen: {$cuenta['cambia']} cambiarían, {$cuenta['sin_cambio']} sin cambio, {$cuenta['omitido']} omitidos, {$cuenta['informativo']} informativos (OLT); {$avisos} avisos de U.");

        if ($this->option('dry-run') && $this->option('aplicar')) {
            $this->error('--dry-run y --aplicar son excluyentes.');

            return self::FAILURE;
        }
        if (! $this->option('aplicar')) {
            $this->line('Vista previa: no se escribió nada. Usa --aplicar para escribir.');

            return self::SUCCESS;
        }

        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $confirmar = ($this->option('confirmar-cada') || $this->input->isInteractive())
            ? fn ($e, $p) => $this->confirm("¿Aplicar a #{$e->id} ({$p['tipo']})?", false)
            : null;
        $r = $svc->aplicar($equipos, $confirmar, $opciones);
        $this->newLine();
        $this->info('Para la bitácora:');
        $this->line('- Comando: php artisan mapared:disposicion-reconfigurar --aplicar');
        foreach ($r['equipos'] as $id => $m) {
            $this->line("- equipo {$id}: {$m}");
        }
        $this->line('- Respaldo: '.($r['archivo'] ?? '(no hizo falta)'));
        $this->bitacoraCandado(['lote' => $r['archivo'] ? basename($r['archivo']) : null, 'filas_tocadas' => count($r['equipos']),
            'reversa' => $r['archivo'] ? "php artisan mapared:disposicion-reconfigurar --deshacer={$r['archivo']} --confirmar-produccion=\"APLICAR EN PRODUCCION\"" : null]);
        if ($r['archivo']) {
            $this->line("- Deshacer: php artisan mapared:disposicion-reconfigurar --deshacer={$r['archivo']}");
        }

        return self::SUCCESS;
    }
}
