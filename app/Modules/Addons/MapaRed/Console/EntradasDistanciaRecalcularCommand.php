<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\RecalcularDistanciaEntradasService;
use Illuminate\Console\Command;

/** #2791 — llena «Calculada» (calculate_distance) de las entradas que quedaron en 0.00. Vista previa por defecto. */
class EntradasDistanciaRecalcularCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:entradas-distancia-recalcular {--ruta= : id de una ruta} {--todas : también pisa las que ya tienen Calculada} {--tolerancia=0 : metros; 0 = igual que el botón (la caja debe ser vértice del trazo); >0 proyecta al punto más cercano} {--aplicar : escribe (sin esto solo vista previa)} {--deshacer= : ruta de un respaldo a restaurar} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION"}';

    protected $description = '#2791: recalcula calculate_distance de las entradas de caja (largo sobre el trazo desde su primer punto). Nunca toca real_distance ni el Total. '
        .'Producción: lo corre Irving, con respaldo de BD y entrada previa en docs/bitacora/.';

    public function tablasQueEscribe(): array
    {
        return ['mapared_layers_routes'];
    }

    public function handle(RecalcularDistanciaEntradasService $svc): int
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
            $this->info("Restauradas {$r['restauradas']} entradas.");
            $this->bitacoraCandado(['lote' => basename((string) $ruta), 'filas_tocadas' => $r['restauradas'], 'reversa' => 'no aplica (es la reversa)']);

            return self::SUCCESS;
        }

        $p = $svc->propuesta((bool) $this->option('todas'), $this->option('ruta') ? (int) $this->option('ruta') : null, (float) $this->option('tolerancia'));
        foreach (array_slice($p['filas'], 0, 20) as $f) {
            $this->line("  entrada {$f['id']} (ruta {$f['route_id']}, caja {$f['layer_id']}): {$f['antes']} → {$f['despues']}");
        }
        if ($p['llenaria'] > 20) {
            $this->line('  … y '.($p['llenaria'] - 20).' más');
        }
        $this->info("Resumen: {$p['llenaria']} se llenarían, {$p['sin_cambio']} ya correctas, ".array_sum($p['no_pudo']).' no se pudieron calcular.');
        foreach ($p['no_pudo'] as $motivo => $n) {
            $this->line("  · {$n}: {$motivo}");
        }
        if (! $this->option('aplicar')) {
            $this->line('Vista previa: no se escribió nada. Usa --aplicar para escribir.');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $r = $svc->aplicar($p['filas']);
        $this->info("Escritas {$r['escritas']} entradas. Respaldo: ".($r['archivo'] ?? '(no hizo falta)'));
        if ($r['archivo']) {
            $this->line("- Deshacer: php artisan mapared:entradas-distancia-recalcular --deshacer={$r['archivo']}");
        }
        $this->bitacoraCandado(['lote' => $r['archivo'] ? basename($r['archivo']) : null, 'filas_tocadas' => $r['escritas'],
            'reversa' => $r['archivo'] ? "php artisan mapared:entradas-distancia-recalcular --deshacer={$r['archivo']} --confirmar-produccion=\"APLICAR EN PRODUCCION\"" : null]);

        return self::SUCCESS;
    }
}
