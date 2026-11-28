<?php

namespace App\Services\Finance\Billing;

use App\Modules\Core\Configuracion\Models\BillingConfiguration;
use App\Services\ClientService\BillingExpirationService;
use App\Services\ClientService\BillingPaymentDateService;
use App\Services\LogService;
use Illuminate\Support\Facades\DB;

/**
 * Promo «meses sin cobro» (#1357, F2 de #1346; columnas en #1361). Con el interruptor
 * BILLING_PROMO_MESES_SIN_COBRO encendido, el cobro automático de un cliente recurrente con
 * billing_configurations.promo_meses_sin_cobro > 0 NO carga el mes: resta 1 al contador, avanza
 * fecha de pago y de corte un periodo (como si hubiera pagado) y deja una línea informativa de $0
 * «Mes de promoción» en el historial interno. Sin documento fiscal, CFDI ni folio Medussa.
 *
 * Precedencia (documentada, #1357 punto 5): baja/Cancelado > promo > Bloqueado (omiteCargoPorBloqueo)
 * > tope de contrato/CapaContrato. Un Cancelado/Desinstalado nunca llega aquí (generaCargos lo corta
 * antes y, además, pierde los meses). Un Bloqueado en promo SÍ consume el mes sin cobro (corte y pago
 * avanzan): la promo es un beneficio ya pactado, no un cargo. Como la promo se evalúa antes del tope
 * de contrato, el mes de promoción no cuenta como cargo para clientHasReachedContractCap (que cuenta
 * pagos reales, y aquí no hay pago ni cargo).
 */
final class PromoSinCobro
{
    public static function activo(): bool
    {
        return (bool) config('billing.promo_meses_sin_cobro');
    }

    public static function mesesRestantes($client): int
    {
        return (int) BillingConfiguration::where('client_id', $client->id)->value('promo_meses_sin_cobro');
    }

    /** ¿Este ciclo se salta? (interruptor encendido y meses > 0). */
    public static function omiteCargo($client): bool
    {
        return self::activo() && self::mesesRestantes($client) > 0;
    }

    /**
     * Consume un mes: contador-1, fecha de pago y corte un periodo adelante, rastro $0. El llamador
     * ya verificó omiteCargo(). Corre en la transacción del llamador.
     */
    public static function consumirMes($client): void
    {
        $cfg = BillingConfiguration::where('client_id', $client->id)->lockForUpdate()->first();
        $antes = (int) ($cfg->promo_meses_sin_cobro ?? 0);
        if (! $cfg || $antes < 1) {
            return;
        }

        $cfg->promo_meses_sin_cobro = $antes - 1;
        if ($antes - 1 === 0) {
            $cfg->promo_motivo = null;
        }
        $cfg->save();

        $nuevoPago = (new BillingPaymentDateService())->getNewFechaPagoByClient($client, 1);
        $client->update(['fecha_pago' => $nuevoPago]);
        $client->refresh();
        (new BillingExpirationService($client))->setNewFechaCorteForClient(null, 1);

        (new LogService())->log($client, 'Cliente #' . $client->id . ': Mes de promoción $0.00 — no se carga el mes; meses sin cobro de '
            . $antes . ' a ' . ($antes - 1) . '; nueva fecha de pago ' . ($nuevoPago ? (string) $nuevoPago : '—'));
    }

    /** Baja o cambio de paquete: pierde los meses restantes (contador a 0) y queda rastro. */
    public static function perder(int $clientId, string $razon): void
    {
        $cfg = BillingConfiguration::where('client_id', $clientId)->first();
        $antes = (int) ($cfg->promo_meses_sin_cobro ?? 0);
        if (! $cfg || $antes < 1) {
            return;
        }
        DB::table('billing_configurations')->where('id', $cfg->id)->update(['promo_meses_sin_cobro' => 0, 'promo_motivo' => null]);

        activity('promo-sin-cobro')->tap(function ($activity) use ($clientId) {
            $activity->client_id = $clientId;
        })->withProperties(['antes' => $antes, 'despues' => 0, 'razon' => $razon])
            ->log('Cliente #' . $clientId . ': pierde ' . $antes . ' mes(es) sin cobro (' . $razon . ')');
    }
}
