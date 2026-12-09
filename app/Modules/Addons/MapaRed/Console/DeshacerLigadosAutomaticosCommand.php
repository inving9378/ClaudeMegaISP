<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\LigadoAutomaticoService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;

/** #2345 — Deshacer de los ligados automáticos cliente → puerto de splitter. Los hechos a mano no se tocan. */
class DeshacerLigadosAutomaticosCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:deshacer-ligados-automaticos
        {--id=* : renglones del registro a revertir}
        {--cliente= : solo los de este cliente (clients.id)}
        {--todos : todos los vigentes}
        {--aplicar : escribe; sin esto solo muestra qué haría}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = 'Revierte los ligados automáticos registrados en mapared_ligados_automaticos';

    public function tablasQueEscribe(): array
    {
        return ['mapared_devices', 'mapared_devices_ports', 'mapared_caja_salidas', 'mapared_layers', 'client_main_information', 'mapared_ligados_automaticos'];
    }

    public function handle(LigadoAutomaticoService $ligados): int
    {
        $filtro = array_filter([
            'ids' => array_map('intval', (array) $this->option('id')),
            'client_id' => (int) $this->option('cliente'),
        ]);
        if (! $filtro && ! $this->option('todos')) {
            $this->error('Indica --id, --cliente o --todos.');

            return self::FAILURE;
        }
        $aplicar = (bool) $this->option('aplicar');
        if ($aplicar && ! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $filas = $ligados->deshacer($filtro, $aplicar);
        if (! $filas) {
            $this->info('No hay ligados automáticos vigentes con ese filtro.');

            return self::SUCCESS;
        }
        $this->table(['id', 'cliente', 'caja', 'puerto', 'acción'], array_map('array_values', $filas));
        if (! $aplicar) {
            $this->warn('Simulación: nada cambió. Repite con --aplicar.');
        } else {
            $this->bitacoraCandado(['lote' => 'deshacer-'.date('Ymd-His'), 'filas_tocadas' => count($filas),
                'reversa' => 'restaurar las tablas del respaldo de mapared:respaldar-tablas --para=mapared:deshacer-ligados-automaticos']);
        }

        return self::SUCCESS;
    }
}
