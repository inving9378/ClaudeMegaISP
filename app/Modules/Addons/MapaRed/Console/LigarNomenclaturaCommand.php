<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\LigadoNomenclaturaService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * #2403 — liga en el mapa a los clientes Activos con nomenclatura limpia. Simula por defecto; con --aplicar
 * toma respaldo, liga el lote y registra cada fila creada. Solo dev. Reversa: --revertir=<lote>.
 */
class LigarNomenclaturaCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:ligar-nomenclatura {--aplicar : Escribe (sin esto solo simula)} {--lote= : Cuántos ligar (obligatorio con --aplicar)} {--estado=Activo} {--revertir= : Id de lote a revertir (archivo en storage/app/mapared-ligado)} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#2403 Liga clientes con nomenclatura limpia en el mapa (simulación por defecto; en producción exige el candado #2461).';

    private const TABLAS = ['nomenclatures', 'client_additional_information', 'mapared_devices', 'mapared_devices_ports', 'mapared_devices_ports_connections'];

    public function tablasQueEscribe(): array
    {
        return self::TABLAS;
    }

    public function handle(LigadoNomenclaturaService $svc): int
    {
        $db = (string) config('database.connections.mysql.database');
        $dir = storage_path('app/mapared-ligado');

        if ($lote = $this->option('revertir')) {
            $f = "{$dir}/lote-{$lote}.json";
            if (! is_file($f)) {
                $this->error("No existe {$f}");

                return 1;
            }
            if (! $this->abrirCandado()) {
                return 1;
            }
            $reg = json_decode(file_get_contents($f), true);
            $n = 0;
            foreach (array_reverse($reg['filas']) as $r) {
                $n += $svc->revertir($r);
            }
            rename($f, "{$dir}/lote-{$lote}.revertido.json");
            $this->info("Revertido el lote {$lote}: {$n} filas borradas.");
            $this->bitacoraCandado(['lote' => $lote, 'filas_tocadas' => $n, 'reversa' => 'no aplica (es la reversa)']);

            return 0;
        }

        $cands = $svc->candidatos((string) $this->option('estado'));
        $this->info('Candidatos limpios ('.$this->option('estado').'): '.count($cands));
        $n = $this->option('lote') !== null ? max(0, (int) $this->option('lote')) : null;
        $tanda = $n === null ? $cands : array_slice($cands, 0, $n);
        $nuevos = count(array_filter($tanda, fn ($c) => ! $c['puerto_cliente']));
        $this->line('Este lote: '.count($tanda)." (equipos de cliente nuevos: {$nuevos}, ya en la caja sin unir: ".(count($tanda) - $nuevos).')');
        foreach (array_slice($tanda, 0, 20) as $c) {
            $this->line("  fila {$c['fila']} · cmi {$c['cmi']} · caja {$c['layer']} · salida {$c['n']}");
        }
        if (! $this->option('aplicar')) {
            $this->warn('SIMULACIÓN: no se escribió nada. Usa --aplicar --lote=N.');

            return 0;
        }
        if ($n === null || $n < 1) {
            $this->error('--aplicar exige --lote=N (empieza chico).');

            return 1;
        }

        if (! $this->abrirCandado()) {
            return 1;
        }
        File::ensureDirectoryExists($dir);
        $id = now()->format('Ymd-His');
        $respaldo = "{$dir}/respaldo-{$id}.sql.gz";
        $c = config('database.connections.mysql');
        $p = Process::fromShellCommandline('mysqldump --single-transaction --host=localhost -u"$U" "$D" '.implode(' ', self::TABLAS).' | gzip > "$F" && gzip -t "$F"', null,
            ['U' => $c['username'], 'D' => $db, 'F' => $respaldo, 'MYSQL_PWD' => $c['password']], null, 600);
        $p->run();
        if (! $p->isSuccessful() || ! is_file($respaldo) || filesize($respaldo) < 100) {
            $this->error('Respaldo falló; no se escribió nada. '.$p->getErrorOutput());

            return 1;
        }
        $this->info("Respaldo: {$respaldo}");

        $reg = ['lote' => $id, 'base' => $db, 'respaldo' => $respaldo, 'filas' => []];
        foreach ($tanda as $cand) {
            if ($r = $svc->ligar($cand)) {
                $reg['filas'][] = $r;
            } else {
                $this->warn("  fila {$cand['fila']}: ya no estaba limpia, se omite.");
            }
            file_put_contents("{$dir}/lote-{$id}.json", json_encode($reg, JSON_PRETTY_PRINT));
        }
        $this->info('Ligados: '.count($reg['filas'])." · registro: {$dir}/lote-{$id}.json · revertir: --revertir={$id}");
        $this->bitacoraCandado(['lote' => $id, 'filas_tocadas' => count($reg['filas']), 'reversa' => "php artisan mapared:ligar-nomenclatura --revertir={$id} --confirmar-produccion=\"APLICAR EN PRODUCCION\""]);

        return 0;
    }
}
