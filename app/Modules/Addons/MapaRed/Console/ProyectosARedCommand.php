<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\ProyectosARedService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** #2859 — pasa a Red lo que está en Proyectos del árbol del Mapa de red. Vista previa por defecto. */
class ProyectosARedCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:proyectos-a-red'
        .' {--incluir= : grupos que también pasan, separados por coma: pendientes,kmz,iguales,repetidas}'
        .' {--todo : pasa todo lo de Proyectos, sin dejar ningún grupo}'
        .' {--csv= : archivo con el detalle por elemento (relativo = storage/app/mapared/)}'
        .' {--aplicar : escribe (sin esto solo vista previa)}'
        .' {--deshacer= : ruta del respaldo JSON de una corrida anterior}'
        .' {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = 'Pasa a Red lo que está en Proyectos del árbol del Mapa de red (solo cambia la clasificación). '
        .'Vista previa por defecto; --aplicar con respaldo JSON y transacción; --deshacer=<respaldo>. En producción lo corre Irving, con entrada previa en docs/bitacora/.';

    public function tablasQueEscribe(): array
    {
        return ['mapared_layers'];
    }

    public function handle(ProyectosARedService $svc): int
    {
        if ($archivo = $this->option('deshacer')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            $r = $svc->deshacer((string) $archivo);
            if ($r['error']) {
                $this->error($r['error']);

                return self::FAILURE;
            }
            $this->info("Regresadas a Proyectos: {$r['restauradas']}. Ya estaban en Proyectos: {$r['sin_cambio']}.");
            if ($r['con_clientes'] > 0) {
                $this->warn("{$r['con_clientes']} cajas se quedan en Red porque ya tienen clientes asignados (reasígnalos y usa «Pasar a proyectos»).");
            }
            $this->registrar('deshacer', ['respaldo' => basename((string) $archivo)] + $r);
            $this->bitacoraCandado(['lote' => basename((string) $archivo), 'filas_tocadas' => $r['restauradas'], 'reversa' => 'no aplica (es la reversa)']);

            return self::SUCCESS;
        }

        $incluir = $this->option('todo') ? ProyectosARedService::GRUPOS
            : array_filter(array_map('trim', explode(',', (string) $this->option('incluir'))));
        $desconocidos = array_diff($incluir, ProyectosARedService::GRUPOS);
        if ($desconocidos) {
            $this->error('Grupo desconocido en --incluir: '.implode(', ', $desconocidos).'. Valen: '.implode(', ', ProyectosARedService::GRUPOS).'.');

            return self::FAILURE;
        }

        $p = $svc->propuesta($incluir);
        $this->mostrar($p);
        if ($csv = $this->option('csv')) {
            $this->line('Detalle: '.$this->csv((string) $csv, $p['detalle']));
        }
        if (! $this->option('aplicar')) {
            $this->line('Vista previa: no se escribió nada. Usa --aplicar para escribir.');

            return self::SUCCESS;
        }
        if (! $p['mover']) {
            $this->info('No hay nada que pasar a Red.');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $r = $svc->aplicar($p['mover']);
        $this->info("Pasaron a Red: {$r['movidas']}. Respaldo: ".($r['archivo'] ?? '(no hizo falta)'));
        $reversa = $r['archivo'] ? "php artisan mapared:proyectos-a-red --deshacer={$r['archivo']}" : null;
        if ($reversa) {
            $this->line("- Deshacer: {$reversa}");
        }
        $this->registrar('aplicar', ['incluir' => $p['incluir'], 'movidas' => $r['movidas'], 'respaldo' => $r['archivo'] ? basename($r['archivo']) : null]);
        $this->bitacoraCandado(['lote' => $r['archivo'] ? basename($r['archivo']) : null, 'filas_tocadas' => $r['movidas'],
            'reversa' => $reversa ? $reversa.' --confirmar-produccion="APLICAR EN PRODUCCION"' : null]);

        return self::SUCCESS;
    }

    private function mostrar(array $p): void
    {
        $this->line('Proyectos → Red'.($p['incluir'] ? ' (incluye: '.implode(', ', $p['incluir']).')' : ''));
        $this->line("Hoy: {$p['antes']['proyectos']} elementos en Proyectos y {$p['antes']['red']} en Red. "
            ."Las {$p['carpetas']} carpetas se ven en los dos lados y no cambian.");
        $this->info('Pasan a Red: '.count($p['mover']));
        foreach ($p['mover_por_tipo'] as $tipo => $n) {
            $this->line("  {$tipo}: {$n}");
        }
        if ($p['sin_carpeta']) {
            $this->line("  {$p['sin_carpeta']} no tienen carpeta: quedan directo bajo Red.");
        }
        if ($p['repetidos_entre_si']) {
            $this->line("  {$p['repetidos_entre_si']} comparten carpeta, tipo y nombre entre ellos (ya era así en Proyectos).");
        }
        $n = $p['nomenclaturas'];
        if ($n['nomenclaturas']) {
            $this->line("  {$n['cajas']} cajas tienen {$n['nomenclaturas']} nomenclaturas ({$n['con_cliente']} con cliente): en Red quedan asignables.");
        }
        $this->info('Se quedan en Proyectos: '.count($p['quedan']).(count($p['quedan']) ? ' (cada grupo se pasa con --incluir=<grupo>; todo con --todo)' : ''));
        $explica = [
            'pendientes' => 'marcados como pendientes (PEN/PEND/PENDIENTE en el nombre)',
            'kmz' => 'puntos de KMZ sin convertir',
            'iguales' => 'ya hay uno igual en Red (misma carpeta, tipo y nombre, o caja con la misma clave)',
            'repetidas' => 'cajas cuya clave Z#C# repite la de otra caja de Proyectos',
        ];
        foreach ($p['quedan_por_grupo'] as $g => $cuantos) {
            if ($cuantos) {
                $tipos = collect($p['quedan_por_grupo_y_tipo'][$g])->map(fn ($v, $k) => "{$k} {$v}")->implode(', ');
                $this->line("  · {$g}: {$cuantos} — {$explica[$g]} [{$tipos}]");
            }
        }
        $this->line("Después: {$p['despues']['proyectos']} en Proyectos y {$p['despues']['red']} en Red.");
    }

    private function csv(string $nombre, array $filas): string
    {
        $dir = storage_path('app/mapared');
        @mkdir($dir, 0775, true);
        $ruta = str_starts_with($nombre, '/') ? $nombre : $dir.'/'.basename($nombre);
        $fh = fopen($ruta, 'w');
        fputcsv($fh, ['id', 'tipo', 'carpeta_id', 'resultado', 'nombre']);
        foreach ($filas as $f) {
            fputcsv($fh, $f);
        }
        fclose($fh);

        return $ruta;
    }

    private function registrar(string $accion, array $datos): void
    {
        Log::info('mapared:proyectos-a-red '.$accion, $datos + ['base' => \DB::connection()->getDatabaseName()]);
    }
}
