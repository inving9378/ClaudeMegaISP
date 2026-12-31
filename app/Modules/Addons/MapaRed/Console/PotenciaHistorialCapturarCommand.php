<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\PotenciaHistorialTrimestralService;
use Illuminate\Console\Command;

/** #2874 (F2 de #2861) — registra la primera medición de cada caja y la del trimestre en curso. Vista previa por defecto; nunca borra. */
class PotenciaHistorialCapturarCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:potencia-historial-capturar
        {--aplicar : escribe (en producción exige el candado #2461)}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}
        {--programada : solo la usa Kernel.php: la corrida trimestral aplica sin el candado (#3307)}';

    protected $description = '#2874: guarda la primera medición de potencia de cada caja y una por trimestre (vista previa por defecto, no borra nada).';

    public function tablasQueEscribe(): array
    {
        return [PotenciaHistorialTrimestralService::TABLA];
    }

    public function handle(PotenciaHistorialTrimestralService $svc): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $filas = $svc->pendientes(now());
        $this->line('Modo: '.($aplicar ? 'APLICAR' : 'VISTA PREVIA (no escribe)').' · por registrar: '.count($filas));
        foreach ($filas as $f) {
            $this->line("  caja {$f['layer_id']} · {$f['tipo']} {$f['periodo']} · Rx mejor {$f['rx_mejor_dbm']} dBm · clientes {$f['clientes_con_lectura']}");
        }
        if (! $aplicar) {
            $this->line('Nada escrito. Para aplicar: --aplicar.');

            return self::SUCCESS;
        }
        // #3307/#3336: excepción solo para la corrida programada; este comando solo agrega filas y no las duplica.
        $programada = (bool) $this->option('programada');
        if (! $filas && ! $programada) {
            return self::SUCCESS;
        }
        if (! $programada && ! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $n = $svc->aplicar($filas);
        $this->info("Registradas: {$n}");
        $this->bitacoraCandado(['filas_tocadas' => $n, 'programada' => $programada, 'reversa' => 'solo agrega filas; no hay nada que revertir']);

        return self::SUCCESS;
    }
}
