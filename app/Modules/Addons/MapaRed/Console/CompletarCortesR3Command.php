<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\UnionesSinDatoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #2089 — escribe en `mapared_fibers_cut` los cortes de la regla R3 (una sola entrada con unión en caja de paso) y
 * guarda los ids insertados; `--revertir` borra exactamente esos. Sin opciones solo simula. SOLO dev: se niega en
 * cualquier base que no sea la de dev o una de pruebas. R2 no se aplica aquí.
 * #2618: además lleva el candado #2461 (ConCandadoProduccion) antes de escribir y al revertir.
 */
class CompletarCortesR3Command extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:completar-cortes-r3
        {--aplicar : escribe los cortes (exige --ids)}
        {--ids= : archivo nuevo donde guardar los ids insertados (relativo = storage/app)}
        {--revertir= : archivo de ids de una corrida anterior; borra exactamente esas filas}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#2089: completa en dev los cortes de la regla R3 (con archivo de ids para revertir). Sin opciones solo simula.';

    private const BASE_DEV = 'megaisp';

    public function tablasQueEscribe(): array
    {
        return ['mapared_fibers_cut'];
    }

    public function handle(UnionesSinDatoService $svc): int
    {
        $base = DB::connection()->getDatabaseName();
        $escribe = $this->option('aplicar') || $this->option('revertir') !== null;
        if ($escribe && $base !== self::BASE_DEV && ! str_ends_with($base, '_test')) {
            $this->error("No se escribe en la base «{$base}»: este comando es solo para dev.");

            return self::FAILURE;
        }
        if ($this->option('revertir') !== null) {
            return $this->revertir($this->ruta((string) $this->option('revertir')));
        }

        $ids = (string) $this->option('ids');
        if ($this->option('aplicar')) {
            if ($ids === '') {
                $this->error('--aplicar exige --ids=archivo: sin él no hay reversa.');

                return self::FAILURE;
            }
            $ids = $this->ruta($ids);
            if (file_exists($ids)) {
                $this->error('El archivo de ids ya existe y no se pisa: '.$ids);

                return self::FAILURE;
            }
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
        }

        $insertadas = 0;
        $r = DB::transaction(function () use ($svc, $base, $ids, &$insertadas) {
            $p = $svc->planR3();
            $this->info("Base: {$base} · pares hilo-caja R3: {$p['pares']} · filas de corte: ".count($p['filas']).' · pares omitidos: '.count($p['omitidos']));
            $this->line("Extremos sin dato: {$p['antes']} → {$p['despues']} (resueltos {$p['resueltos']}, pasan a sin dato {$p['rotos']})");
            if (! $this->option('aplicar')) {
                $this->line('Simulación: no se escribió nada.');

                return self::SUCCESS;
            }
            if (! $p['filas']) {
                $this->line('Nada que aplicar.');

                return self::SUCCESS;
            }
            $ahora = now()->toDateTimeString();
            $hechas = [];
            foreach ($p['filas'] as $f) {
                $id = DB::table('mapared_fibers_cut')->insertGetId($f + ['created_at' => $ahora, 'updated_at' => $ahora]);
                $hechas[] = ['id' => $id, 'fiber_id' => $f['fiber_id'], 'layer_id' => $f['layer_id'], 'current_input' => $f['current_input']];
            }
            // Dentro de la transacción: si no se puede guardar la lista, no queda nada escrito.
            if (! is_dir(dirname($ids))) {
                @mkdir(dirname($ids), 0775, true);
            }
            $json = json_encode(['item' => 2089, 'regla' => 'R3', 'base' => $base, 'creado' => $ahora, 'filas' => $hechas]);
            if (@file_put_contents($ids, $json) !== strlen($json)) {
                throw new \RuntimeException('No se pudo escribir el archivo de ids: '.$ids);
            }
            $this->info('Insertadas '.count($hechas).' filas (ids '.$hechas[0]['id'].'–'.end($hechas)['id'].'). Ids en: '.$ids);
            $insertadas = count($hechas);

            return self::SUCCESS;
        });
        if ($insertadas > 0) {
            $this->bitacoraCandado(['lote' => $ids, 'filas_tocadas' => $insertadas,
                'reversa' => 'php artisan mapared:completar-cortes-r3 --revertir='.$ids.' --confirmar-produccion="APLICAR EN PRODUCCION"']);
        }

        return $r;
    }

    private function revertir(string $archivo): int
    {
        $d = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
        $base = DB::connection()->getDatabaseName();
        if (! is_array($d) || ($d['regla'] ?? null) !== 'R3' || empty($d['filas'])) {
            $this->error('Archivo de ids ilegible: '.$archivo);

            return self::FAILURE;
        }
        if (($d['base'] ?? null) !== $base) {
            $this->error("Los ids son de la base «{$d['base']}» y la conexión es «{$base}».");

            return self::FAILURE;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $borradas = DB::transaction(function () use ($d) {
            $n = 0;
            foreach ($d['filas'] as $f) {
                // El id solo se borra si sigue siendo la misma fila (no una que otro proceso puso en ese id).
                $n += DB::table('mapared_fibers_cut')->where('id', $f['id'])->where('fiber_id', $f['fiber_id'])
                    ->where('layer_id', $f['layer_id'])->where('current_input', $f['current_input'])->where('created_at', $d['creado'])->delete();
            }

            return $n;
        });
        $this->bitacoraCandado(['lote' => $archivo, 'filas_tocadas' => $borradas, 'reversa' => 'no aplica (es la reversa)']);
        $this->info("Borradas {$borradas} de ".count($d['filas']).' filas.');
        if ($borradas !== count($d['filas'])) {
            $this->warn((count($d['filas']) - $borradas).' ya no estaban (o cambiaron) y no se tocaron.');
        }

        return self::SUCCESS;
    }

    private function ruta(string $r): string
    {
        return str_starts_with($r, '/') ? $r : storage_path('app/'.$r);
    }
}
