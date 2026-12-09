<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntradaCable;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** #1976 — llena `mapared_site_entrada_cables` desde `cable_id` de cada entrada y desde las asignaciones ligadas a una entrada. Simula por defecto. */
class EntradasCablesBackfillCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:entradas-cables-backfill {--aplicar : Escribe (sin esto solo simula)} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = 'Backfill idempotente de la tabla puente entrada↔cable (simula por defecto).';

    public function tablasQueEscribe(): array
    {
        return ['mapared_site_entrada_cables'];
    }

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $antes = $this->conteos();
        $nuevos = [];
        $tomados = MapaRedSiteEntradaCable::get(['layer_id', 'cable_id'])->mapWithKeys(fn ($p) => [$p->layer_id.'|'.$p->cable_id => true])->all();

        $candidatos = DB::table('mapared_site_entradas')->whereNotNull('cable_id')->orderBy('id')->get(['id', 'layer_id', 'cable_id'])
            ->map(fn ($e) => ['layer_id' => $e->layer_id, 'entrada_id' => $e->id, 'cable_id' => $e->cable_id]);
        $deAsig = DB::table('mapared_asignaciones_hilo as a')
            ->join('mapared_site_entradas as e', fn ($j) => $j->on('e.id', '=', 'a.entrada_id')->on('e.layer_id', '=', 'a.layer_id'))
            ->select('a.layer_id', 'a.entrada_id', 'a.cable_id')->distinct()->orderBy('a.entrada_id')->get()
            ->map(fn ($a) => ['layer_id' => $a->layer_id, 'entrada_id' => $a->entrada_id, 'cable_id' => $a->cable_id]);

        foreach ($candidatos->concat($deAsig) as $c) {
            $k = $c['layer_id'].'|'.$c['cable_id'];
            if (isset($tomados[$k]) || ! DB::table('mapared_cables')->where('id', $c['cable_id'])->exists()) {
                continue; // ya está (idempotente / un cable por site) o el cable ya no existe: no se inventa
            }
            $tomados[$k] = true;
            $nuevos[] = $c;
        }

        if ($aplicar && ! $this->abrirCandado()) {
            return self::FAILURE;
        }
        if ($aplicar) {
            DB::transaction(function () use ($nuevos) {
                foreach ($nuevos as $c) {
                    $orden = (int) MapaRedSiteEntradaCable::where('entrada_id', $c['entrada_id'])->max('orden') + 1;
                    MapaRedSiteEntradaCable::create($c + ['orden' => $orden]);
                }
            });
        }
        if ($aplicar) {
            $this->bitacoraCandado(['lote' => 'entradas-cables-'.date('Ymd-His'), 'filas_tocadas' => count($nuevos),
                'reversa' => 'restaurar mapared_site_entrada_cables del respaldo (la tabla puente es derivada: también se puede vaciar y volver a correr el backfill)']);
        }
        $despues = $aplicar ? $this->conteos() : $antes;
        $this->line(($aplicar ? 'APLICADO' : 'SIMULACIÓN (usa --aplicar para escribir)').': filas nuevas en la tabla puente = '.count($nuevos));
        foreach (['antes' => $antes, 'después' => $despues] as $t => $c) {
            $this->line("  $t: ".collect($c)->map(fn ($v, $k) => "$k=$v")->implode(', '));
        }

        return self::SUCCESS;
    }

    private function conteos(): array
    {
        return [
            'entradas' => DB::table('mapared_site_entradas')->count(),
            'entradas_con_cable' => DB::table('mapared_site_entradas')->whereNotNull('cable_id')->count(),
            'puente' => DB::table('mapared_site_entrada_cables')->count(),
            'troncales' => DB::table('mapared_rutas_rejilla')->count(),
            'hilos_conectados' => DB::table('mapared_asignaciones_hilo')->count(),
            'cables_con_hilos_conectados' => DB::table('mapared_asignaciones_hilo')->distinct()->count('cable_id'),
        ];
    }
}
