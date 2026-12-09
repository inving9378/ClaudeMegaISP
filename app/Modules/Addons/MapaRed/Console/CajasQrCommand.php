<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Support\CodigoCaja;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** #1649 — asigna código QR a las cajas sin él. Por defecto solo vista previa. Nunca reasigna uno existente. */
class CajasQrCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:cajas-qr {--aplicar : asigna los códigos (sin esto solo vista previa)} {--site= : id del site (layer padre) a limitar} {--limite=500 : máximo de cajas por ejecución} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#1649: código QR por caja (service_box/junction_box). Vista previa por defecto; --aplicar asigna a las que no tienen.';

    public function tablasQueEscribe(): array
    {
        return ['mapared_layers'];
    }

    public function handle(): int
    {
        $q = DB::table('mapared_layers')->where('type', 'marker')
            ->whereIn('dialog', ['service_box', 'junction_box'])->whereNull('codigo_qr');
        if ($this->option('site') !== null && $this->option('site') !== '') {
            // Las cajas no cuelgan de un site por FK: se acota al proyecto del site indicado.
            $q->where('project_id', DB::table('mapared_layers')->where('id', (int) $this->option('site'))->value('project_id'));
        }
        $limite = max(1, (int) $this->option('limite'));
        $total = (clone $q)->count();
        $ids = (clone $q)->orderBy('id')->limit($limite)->pluck('id');

        $this->info("Cajas sin código: {$total} (esta ejecución: {$ids->count()}, límite {$limite}).");
        foreach ((clone $q)->selectRaw('project_id, count(*) as n')->groupBy('project_id')->get() as $g) {
            $this->line('  proyecto ' . ($g->project_id ?? 'sin proyecto') . ": {$g->n}");
        }
        if (! $this->option('aplicar')) {
            $this->line('Vista previa: no se escribió nada. Usa --aplicar para asignar.');

            return self::SUCCESS;
        }

        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $n = 0;
        foreach ($ids->chunk(100) as $lote) {
            DB::transaction(function () use ($lote, &$n) {
                foreach ($lote as $id) {
                    $n += DB::table('mapared_layers')->where('id', $id)->whereNull('codigo_qr')
                        ->update(['codigo_qr' => CodigoCaja::generarUnico()]);
                }
            });
        }
        $this->info("Códigos asignados: {$n}.");
        $this->bitacoraCandado(['lote' => 'qr-'.date('Ymd-His'), 'filas_tocadas' => $n,
            'reversa' => 'restaurar mapared_layers del respaldo de mapared:respaldar-tablas (o UPDATE mapared_layers SET codigo_qr=NULL en los ids de esta corrida: '.$ids->implode(',').')']);

        return self::SUCCESS;
    }
}
