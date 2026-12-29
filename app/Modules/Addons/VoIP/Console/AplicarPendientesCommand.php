<?php

namespace App\Modules\Addons\VoIP\Console;

use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use Illuminate\Console\Command;

/**
 * Aplica en Asterisk las recargas que no aceptó en su momento (cada minuto).
 *
 * Asterisk hace una recarga a la vez y contesta «A reload is in progress» a las demás. Cuando
 * eso pasa al guardar una troncal, un grupo o el plan de marcado, AsteriskProvisioningService
 * deja una marca y este comando la reintenta hasta que entra. Sin marcas no toca la central.
 * La pantalla de Troncales también reintenta (AsteriskProvisioningService::aplicarPendientesSiToca),
 * para que nada se quede pendiente donde el programador de Laravel no corre.
 *
 * Desde el 29-dic-2026 además revisa que ninguna troncal encendida se haya quedado sin registro y
 * sin intentarlo, o con un intento que se le quedó a deber al guardarla
 * (AsteriskProvisioningService::reanimarRegistros): una consulta a la central por minuto, y solo si
 * hay troncales con registro encendidas.
 */
class AplicarPendientesCommand extends Command
{
    protected $signature = 'voip:aplicar-pendientes';

    protected $description = 'Reintenta en Asterisk las recargas que quedaron pendientes (troncales, plan de marcado, colas)';

    public function handle(AsteriskProvisioningService $prov): int
    {
        try {
            foreach ($prov->reanimarRegistros() as $id) {
                $this->warn("Troncal #{$id}: se le volvió a pedir a Asterisk su registro con el proveedor.");
            }
        } catch (\Throwable $e) {
            // Pase lo que pase aquí, no impide reintentar las recargas pendientes.
            $this->warn('No se pudo revisar el registro de las troncales: ' . $e->getMessage());
        }

        $resultados = $prov->aplicarPendientes();
        if ($resultados === []) {
            $this->line('Nada pendiente.');

            return self::SUCCESS;
        }

        foreach ($resultados as $modulo => $r) {
            $r['estado'] === 'ok'
                ? $this->info("{$modulo}: aplicado.")
                : $this->warn("{$modulo}: sigue pendiente ({$r['mensaje']}).");
        }

        // Pendiente no es error del comando: se reintenta el minuto siguiente.
        return self::SUCCESS;
    }
}
