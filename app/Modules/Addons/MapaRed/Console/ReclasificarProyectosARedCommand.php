<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\ReclasificarProyectosARedService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;

/** #1936 — cajas de Proyectos a Red por estado. Dry-run por defecto; escribe solo con --aplicar. */
class ReclasificarProyectosARedCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:reclasificar-proyectos-a-red {--aplicar : escribe (respaldo + transacción)} {--revertir= : tabla de respaldo a restaurar} {--csv= : ruta bajo storage/app/reclasificacion-mapared/} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#1936: pasa a Red las cajas de Proyectos no marcadas como pendientes (dry-run por defecto).';

    public function tablasQueEscribe(): array
    {
        return ['mapared_layers'];
    }

    public function handle(ReclasificarProyectosARedService $svc): int
    {
        if ($t = $this->option('revertir')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            $n = $svc->revertir($t);
            $this->info('Restauradas: '.$n);
            $this->bitacoraCandado(['lote' => $t, 'filas_tocadas' => $n, 'reversa' => 'no aplica (es la reversa)']);

            return self::SUCCESS;
        }
        $r = $svc->analizar();
        $this->line('Modo: '.($this->option('aplicar') ? 'APLICAR' : 'DRY-RUN (no escribe)'));
        $this->line('Cajas por tipo y clasificación ANTES: '.json_encode($r['antes']));
        $this->line('Cajas por tipo y clasificación DESPUÉS: '.json_encode($r['despues']));
        $this->line('Pasan a Red: '.count($r['mover']).' · quedan en Proyectos por pendiente: '.count($r['quedan_pendiente']));
        $this->line('Ambiguos (no se tocan): '.json_encode(array_map('count', $r['ambiguos'])));
        $this->line('Fuera de alcance en Proyectos (solo conteo) por tipo: '.json_encode($r['fuera_de_alcance_en_proyectos']).' · carpetas: '.$r['carpetas_en_proyectos']);
        $c = $r['clientes'];
        $detalle = $c['_detalle'];
        $porCaja = $c['_por_caja'];
        unset($c['_detalle'], $c['_por_caja']);
        $this->line('Clientes (nomenclatura → caja, clave Z#C# sin distrito): '.json_encode($c));

        $this->line('Cajas que pasan a Red con clientes/servicios ligados (solo lectura, no se tocan): '.count($porCaja)
            .' · clientes (con repetición entre cajas): '.array_sum(array_column($porCaja, 'clientes'))
            .' · servicios: '.array_sum(array_column($porCaja, 'servicios')));
        foreach (array_slice($porCaja, 0, 20, true) as $caja => $v) {
            $this->line("  caja #{$caja}: {$v['clientes']} clientes, {$v['servicios']} servicios");
        }

        if ($csv = $this->option('csv')) {
            $dir = storage_path('app/reclasificacion-mapared');
            @mkdir($dir, 0775, true);
            $ruta = $dir.'/'.basename($csv);
            $fh = fopen($ruta, 'w');
            fputcsv($fh, ['seccion', 'a', 'b', 'c', 'd']);
            foreach (['mover', 'quedan_pendiente'] as $k) {
                foreach ($r[$k] as $id) {
                    fputcsv($fh, [$k, $id]);
                }
            }
            foreach ($r['ambiguos'] as $k => $ids) {
                foreach ($ids as $id) {
                    fputcsv($fh, ["ambiguo_{$k}", $id]);
                }
            }
            foreach ($detalle as $d) {
                fputcsv($fh, array_merge(['cliente'], $d));
            }
            foreach ($porCaja as $caja => $v) {
                fputcsv($fh, ['caja_clientes', $caja, $v['clientes'], $v['servicios']]);
            }
            fclose($fh);
            $this->line("CSV: {$ruta}");
        }

        if ($this->option('aplicar')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            [$tabla, $n] = $svc->aplicar($r['mover']);
            $this->info("Movidas: {$n} · respaldo: ".($tabla ?? '(nada que mover)'));
            $this->bitacoraCandado(['lote' => $tabla, 'filas_tocadas' => $n, 'reversa' => $tabla ? "php artisan mapared:reclasificar-proyectos-a-red --revertir={$tabla} --confirmar-produccion=\"APLICAR EN PRODUCCION\"" : null]);
        } else {
            $this->comment('Dry-run: sin escrituras. Usa --aplicar para escribir.');
        }

        return self::SUCCESS;
    }
}
