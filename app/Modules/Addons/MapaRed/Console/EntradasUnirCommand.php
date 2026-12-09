<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Support\Red\SoloLectura;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #1991 (tramo D de #1988) — une las entradas de un lado de un site en una sola (la de menor id) y le
 * mueve los cables (tabla puente #1976), las asignaciones de hilo y las rutas. Solo DEV.
 * Simula por defecto; --aplicar respalda (JSON + SQL) y escribe en una transacción; --deshacer revierte.
 */
class EntradasUnirCommand extends Command
{
    protected $signature = 'mapared:entradas-unir {--site= : id del site (obligatorio)} {--lado= : izquierda|derecha}
        {--aplicar : Escribe (sin esto solo simula)} {--deshacer : Revierte desde el último respaldo de ese site y lado}';

    protected $description = 'Une las entradas de un lado de un site en una sola (solo dev; simula por defecto).';

    public function handle(): int
    {
        if (app()->environment('production') || SoloLectura::esProduccion()) {
            $this->error('Este comando solo corre en dev. No se tocó nada.');

            return self::FAILURE;
        }
        $site = (int) $this->option('site');
        $lado = (string) $this->option('lado');
        if ($site <= 0 || ! in_array($lado, MapaRedSiteEntrada::LADOS, true)) {
            $this->error('Uso: --site=<id> --lado=<'.implode('|', MapaRedSiteEntrada::LADOS).'>');

            return self::FAILURE;
        }
        if ($this->option('aplicar') && $this->option('deshacer')) {
            $this->error('Usa --aplicar o --deshacer, no los dos.');

            return self::FAILURE;
        }

        return $this->option('deshacer') ? $this->deshacer($site, $lado) : $this->unir($site, $lado, (bool) $this->option('aplicar'));
    }

    private function unir(int $site, string $lado, bool $aplicar): int
    {
        $entradas = DB::table('mapared_site_entradas')->where('layer_id', $site)->where('lado', $lado)->orderBy('id')->get();
        if ($entradas->count() < 2) {
            $this->line("Nada que unir: el lado «{$lado}» tiene {$entradas->count()} entrada(s).");

            return self::SUCCESS;
        }
        $destino = $entradas->first();
        $otras = $entradas->slice(1)->pluck('id')->all();
        $ids = $entradas->pluck('id')->all();

        $antes = $this->conteos($site, $lado);
        $respaldo = [
            'site' => $site, 'lado' => $lado, 'destino' => $destino->id, 'creado' => now()->toIso8601String(),
            'entradas' => $entradas->map(fn ($e) => (array) $e)->all(),
            'puente' => DB::table('mapared_site_entrada_cables')->where('layer_id', $site)->whereIn('entrada_id', $ids)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'asignaciones' => DB::table('mapared_asignaciones_hilo')->where('layer_id', $site)->whereIn('entrada_id', $otras)->pluck('entrada_id', 'id')->all(),
            'rutas' => DB::table('mapared_rutas_rejilla')->where('layer_id', $site)->whereIn('entrada_id', $otras)->pluck('entrada_id', 'id')->all(),
        ];

        $this->line(($aplicar ? 'APLICANDO' : 'SIMULACIÓN (usa --aplicar para escribir)')." — site $site, lado $lado: "
            .count($ids).' entradas → 1 (queda la #'.$destino->id.'); se eliminan: '.implode(', ', $otras));
        $this->line('  mueve: '.count($respaldo['puente']).' cable(s) en la tabla puente, '.count($respaldo['asignaciones']).' asignación(es) de hilo, '.count($respaldo['rutas']).' ruta(s)');
        $this->linea('antes', $antes);

        if (! $aplicar) {
            $this->linea('después (previsto)', $this->previsto($antes, $respaldo));

            return self::SUCCESS;
        }

        $ruta = $this->guardarRespaldo($site, $lado, $respaldo);
        DB::transaction(function () use ($site, $destino, $otras, $ids) {
            $orden = 0;
            foreach (DB::table('mapared_site_entrada_cables')->where('layer_id', $site)->whereIn('entrada_id', $ids)->orderBy('entrada_id')->orderBy('orden')->orderBy('id')->get() as $p) {
                DB::table('mapared_site_entrada_cables')->where('id', $p->id)->update(['entrada_id' => $destino->id, 'orden' => ++$orden]);
            }
            DB::table('mapared_asignaciones_hilo')->where('layer_id', $site)->whereIn('entrada_id', $otras)->update(['entrada_id' => $destino->id]);
            DB::table('mapared_rutas_rejilla')->where('layer_id', $site)->whereIn('entrada_id', $otras)->update(['entrada_id' => $destino->id]);
            if (! $destino->cable_id) {
                $primero = DB::table('mapared_site_entrada_cables')->where('entrada_id', $destino->id)->orderBy('orden')->value('cable_id');
                DB::table('mapared_site_entradas')->where('id', $destino->id)->update(['cable_id' => $primero]);
            }
            DB::table('mapared_site_entradas')->whereIn('id', $otras)->delete();
            MapaRedHistorial::registrarEdicion('site_entrada', $destino->id, 'entradas_unidas', implode(',', $ids), (string) $destino->id);
        });
        $this->linea('después', $this->conteos($site, $lado));
        $this->info("Respaldo: $ruta");
        $this->line("Para revertir: php artisan mapared:entradas-unir --site=$site --lado=$lado --deshacer");

        return self::SUCCESS;
    }

    private function deshacer(int $site, string $lado): int
    {
        $archivos = glob($this->dir().DIRECTORY_SEPARATOR."entradas-unir-$site-$lado-*.json") ?: [];
        sort($archivos);
        $archivo = end($archivos);
        if (! $archivo) {
            $this->error('No hay respaldo para ese site y lado.');

            return self::FAILURE;
        }
        $r = json_decode(file_get_contents($archivo), true);
        if (! is_array($r) || ! isset($r['entradas'], $r['puente'], $r['asignaciones'])) {
            $this->error('El respaldo está dañado o incompleto: '.basename($archivo));

            return self::FAILURE;
        }
        $antes = $this->conteos($site, $lado);
        DB::transaction(function () use ($r, $site) {
            foreach ($r['entradas'] as $e) {
                if (! DB::table('mapared_site_entradas')->where('id', $e['id'])->exists()) {
                    DB::table('mapared_site_entradas')->insert($e);
                } else {
                    DB::table('mapared_site_entradas')->where('id', $e['id'])->update($e);
                }
            }
            foreach ($r['puente'] as $p) {
                DB::table('mapared_site_entrada_cables')->where('id', $p['id'])->update(['entrada_id' => $p['entrada_id'], 'orden' => $p['orden']]);
            }
            foreach ($r['asignaciones'] as $id => $entrada) {
                DB::table('mapared_asignaciones_hilo')->where('id', $id)->update(['entrada_id' => $entrada]);
            }
            foreach ($r['rutas'] as $id => $entrada) {
                DB::table('mapared_rutas_rejilla')->where('id', $id)->update(['entrada_id' => $entrada]);
            }
            MapaRedHistorial::registrarEdicion('site_entrada', $r['destino'], 'entradas_unidas', (string) $r['destino'], 'deshecho');
        });
        rename($archivo, $archivo.'.deshecho');
        $this->line("DESHECHO desde $archivo");
        $this->linea('antes', $antes);
        $this->linea('después', $this->conteos($site, $lado));

        return self::SUCCESS;
    }

    /** @return array<string,int|string> */
    private function conteos(int $site, string $lado): array
    {
        $ids = DB::table('mapared_site_entradas')->where('layer_id', $site)->where('lado', $lado)->pluck('id')->all();
        $porEntrada = DB::table('mapared_site_entrada_cables')->where('layer_id', $site)->whereIn('entrada_id', $ids)
            ->selectRaw('entrada_id, count(*) n')->groupBy('entrada_id')->orderBy('entrada_id')->pluck('n', 'entrada_id');
        $c = [
            'entradas' => count($ids),
            'cables' => (int) $porEntrada->sum(),
            'cables_por_entrada' => $porEntrada->map(fn ($n, $id) => "#$id=$n")->implode(' ') ?: '-',
            'hilos_conectados' => DB::table('mapared_asignaciones_hilo')->where('layer_id', $site)->count(),
            'rutas_con_entrada' => DB::table('mapared_rutas_rejilla')->where('layer_id', $site)->whereIn('entrada_id', $ids)->count(),
        ];

        return $c;
    }

    private function previsto(array $antes, array $r): array
    {
        $n = (int) $antes['cables'];

        return ['entradas' => 1, 'cables' => $n, 'cables_por_entrada' => "#{$r['destino']}=$n"] + $antes;
    }

    private function linea(string $titulo, array $c): void
    {
        $this->line("  $titulo: ".collect($c)->map(fn ($v, $k) => "$k=$v")->implode(', '));
    }

    private function dir(): string
    {
        return storage_path('app/mapared/respaldos');
    }

    private function guardarRespaldo(int $site, string $lado, array $r): string
    {
        if (! is_dir($this->dir())) {
            mkdir($this->dir(), 0775, true);
        }
        $base = $this->dir().DIRECTORY_SEPARATOR."entradas-unir-$site-$lado-".now()->format('Ymd-His');
        file_put_contents($base.'.json', json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $sql = ["-- respaldo entradas-unir site $site lado $lado"];
        foreach ($r['entradas'] as $e) {
            $sql[] = 'INSERT INTO mapared_site_entradas ('.implode(',', array_keys($e)).') VALUES ('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : DB::getPdo()->quote((string) $v), $e)).');';
        }
        foreach ($r['puente'] as $p) {
            $sql[] = "UPDATE mapared_site_entrada_cables SET entrada_id={$p['entrada_id']}, orden={$p['orden']} WHERE id={$p['id']};";
        }
        foreach ($r['asignaciones'] as $id => $e) {
            $sql[] = "UPDATE mapared_asignaciones_hilo SET entrada_id=$e WHERE id=$id;";
        }
        foreach ($r['rutas'] as $id => $e) {
            $sql[] = "UPDATE mapared_rutas_rejilla SET entrada_id=$e WHERE id=$id;";
        }
        file_put_contents($base.'.sql', implode("\n", $sql)."\n");

        return $base.'.json';
    }
}
