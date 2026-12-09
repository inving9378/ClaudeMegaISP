<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Services\PuertoClienteService as P;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #2402 (opción A, paso 1 de #2348) — anota el dueño (`nomenclatures.client_id`) en las filas del catálogo a las
 * que apunta la ficha de un cliente (`box_nomenclator`) y que YA están ligadas correctamente en el mapa
 * (clasificación «ya_ligado_correcto», población «ficha_sin_dueno» de #2346). Solo fija client_id donde hoy es NULL;
 * el mapa no se toca. Simulación por defecto; `--aplicar` respalda y escribe; `--revertir=<registro>` deshace
 * solo lo registrado.
 */
class AnotarDuenoNomenclaturaCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:anotar-dueno-nomenclatura {--aplicar : escribe (por defecto solo simula)} {--revertir= : ruta del registro JSON a deshacer} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#2402: anota el dueño en el catálogo de nomenclatura para las asignaciones ya ligadas correctamente (con respaldo y reversa).';

    private const DIR = 'mapared-anotar-dueno';

    public function tablasQueEscribe(): array
    {
        return ['nomenclatures'];
    }

    public function handle(): int
    {
        if ($this->option('revertir')) {
            return $this->revertir((string) $this->option('revertir'));
        }
        $filas = $this->candidatas();
        $this->info('Candidatas «ya ligado correcto» con ficha sin dueño: '.count($filas));
        if (! $this->option('aplicar')) {
            $this->line('Simulación: no se escribió nada. Use --aplicar (con bitácora previa en docs/bitacora).');

            return 0;
        }

        if (! $this->abrirCandado()) {
            return 1;
        }
        $dir = storage_path('app/'.self::DIR);
        @mkdir($dir, 0775, true);
        $sello = date('Ymd-His');
        $dump = "$dir/respaldo-$sello.sql.gz";
        $c = config('database.connections.mysql');
        $cmd = sprintf('MYSQL_PWD=%s mysqldump --single-transaction -h %s -u %s %s nomenclatures client_additional_information | gzip > %s',
            escapeshellarg((string) $c['password']), escapeshellarg((string) $c['host']), escapeshellarg((string) $c['username']),
            escapeshellarg((string) $c['database']), escapeshellarg($dump));
        exec($cmd, $o, $rc);
        if ($rc !== 0 || ! is_file($dump) || filesize($dump) < 100) {
            $this->error('El respaldo falló: no se escribió nada.');

            return 1;
        }
        $this->info("Respaldo: $dump");

        $registro = [];
        DB::transaction(function () use ($filas, &$registro) {
            foreach ($filas as $id => $cid) {
                $n = DB::table('nomenclatures')->where('id', $id)->whereNull('client_id')->update(['client_id' => $cid]);
                if ($n) {
                    $registro[] = ['nomenclature_id' => $id, 'client_id_previo' => null, 'client_id_nuevo' => $cid];
                }
            }
        });
        $archivo = "$dir/registro-$sello.json";
        file_put_contents($archivo, json_encode(['generado' => date('c'), 'respaldo' => $dump, 'filas' => $registro], JSON_PRETTY_PRINT));
        $this->info(count($registro)." filas anotadas. Registro: $archivo (revertir: --revertir=$archivo)");
        $this->bitacoraCandado(['lote' => basename($archivo), 'filas_tocadas' => count($registro), 'reversa' => "php artisan mapared:anotar-dueno-nomenclatura --revertir=$archivo --confirmar-produccion=\"APLICAR EN PRODUCCION\""]);

        return 0;
    }

    private function revertir(string $archivo): int
    {
        $j = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
        if (! is_array($j) || ! isset($j['filas'])) {
            $this->error('Registro inválido.');

            return 1;
        }
        if (! $this->abrirCandado()) {
            return 1;
        }
        $n = 0;
        DB::transaction(function () use ($j, &$n) {
            foreach ($j['filas'] as $f) {
                // Solo si sigue valiendo lo que escribimos: no pisa un cambio posterior.
                $n += DB::table('nomenclatures')->where('id', $f['nomenclature_id'])->where('client_id', $f['client_id_nuevo'])
                    ->update(['client_id' => $f['client_id_previo']]);
            }
        });
        $this->info("Revertidas $n de ".count($j['filas']).' filas.');
        $this->bitacoraCandado(['lote' => basename($archivo), 'filas_tocadas' => $n, 'reversa' => 'no aplica (es la reversa)']);

        return 0;
    }

    /** @return array<int,int> fila del catálogo => clients.id */
    private function candidatas(): array
    {
        $capas = DB::table('mapared_layers')->where('dialog', 'service_box')->where('classification', 'network')->pluck('id')->flip();
        $filas = DB::table('nomenclatures')->get(['id', 'name', 'client_id', 'mapared_layer_id'])->keyBy('id');
        $clientes = DB::table('clients')->whereNull('deleted_at')->pluck('id')->flip();
        $cmi = [];
        foreach (DB::table('client_main_information')->whereNull('deleted_at')->get(['id', 'client_id']) as $c) {
            $cmi[(int) $c->client_id][] = (int) $c->id;
        }
        $cand = [];
        foreach (DB::table('client_additional_information')->whereNull('deleted_at')->get(['client_id', 'box_nomenclator']) as $a) {
            $v = trim((string) $a->box_nomenclator);
            $f = ctype_digit($v) ? ($filas[(int) $v] ?? null) : null;
            if ($f && $f->client_id === null && $f->mapared_layer_id && isset($capas[$f->mapared_layer_id])) {
                $cand[] = [(int) $a->client_id, $f];
            }
        }
        $layers = collect($cand)->pluck(1)->pluck('mapared_layer_id')->unique()->map(fn ($i) => (int) $i)->values();
        $puertos = [];
        foreach ($layers->chunk(100) as $lote) {
            $puertos += app(P::class)->puertosDeCajas($lote->all());
        }
        $enSalida = [];
        foreach ($puertos as $l => $ps) {
            foreach ($ps as $n => $ocs) {
                foreach ($ocs as $o) {
                    if ($o > 0) {
                        $enSalida[$o]["$l:$n"] = 1;
                    }
                }
            }
        }
        $out = [];
        foreach ($cand as [$cid, $f]) {
            $id = (int) $f->id;
            $l = (int) $f->mapared_layer_id;
            $n = P::puertoDeNombre($f->name);
            if (! isset($clientes[$cid]) || count($cmi[$cid] ?? []) !== 1 || $n === null) {
                continue;
            }
            $yo = $cmi[$cid][0];
            $ocs = $puertos[$l][$n] ?? null;
            if (! $ocs || in_array(0, $ocs, true) || array_filter($ocs, fn ($o) => $o !== $yo) || array_diff(array_keys($enSalida[$yo] ?? []), ["$l:$n"])) {
                continue;
            }
            $out[$id] = $cid;
        }

        return $out;
    }
}
