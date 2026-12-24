<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\PotenciaAutoService;
use Illuminate\Console\Command;

/** #3072 — lectura automática de potencia por caja. Sin opciones respeta bandera, intervalo y ventana; con --caja/--limite corre manual. */
class PotenciaAutoCapturarCommand extends Command
{
    protected $signature = 'mapared:potencia-auto-capturar
        {--caja=* : id de caja (corrida manual, ignora bandera/intervalo/ventana)}
        {--limite= : corrida manual con solo las primeras N cajas (zona de prueba)}';

    protected $description = '#3072: guarda la lectura periódica automática de potencia de cada caja como captura «automatica». Solo inserta; sin alertas.';

    public function handle(PotenciaAutoService $svc): int
    {
        $cajas = array_map('intval', (array) $this->option('caja'));
        $manual = $cajas || $this->option('limite');
        if (! $manual && ! $svc->habilitado()) {
            $this->line('Apagado (mapared.potencia_auto.habilitado=false). Nada que hacer.');

            return self::SUCCESS;
        }
        if (! $cajas && $this->option('limite')) {
            $cajas = array_slice($svc->cajas(), 0, max(1, (int) $this->option('limite')));
        }
        $r = $svc->correr($cajas ?: null, (bool) $manual, null, fn ($m) => $this->line($m));
        $this->info(sprintf('Corrida #%d: cajas %d · leídas %d · sin dato %d · con error %d · omitidas %d · %ds%s',
            $r['id'], $r['cajas_total'], $r['leidas'], $r['sin_dato'], $r['con_error'], $r['omitidas'], $r['segundos'],
            $r['nota'] ? " · {$r['nota']}" : ''));

        return self::SUCCESS;
    }
}
