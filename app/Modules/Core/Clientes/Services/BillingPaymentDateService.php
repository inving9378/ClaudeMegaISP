<?php

namespace App\Modules\Core\Clientes\Services;

use App\Http\Controllers\Utils\UtilController;
use App\Modules\Core\Clientes\Repositories\ClientRepository;
use App\Http\Repository\TransactionRepository;
use App\Models\TypeBilling;
use App\Services\LogService;
use Carbon\Carbon;

class BillingPaymentDateService
{
    public function getNewFechaPagoByClient($client, $cuantasVecesSeLePuedeCobrar = 1, $includeLogs = true)
    {
        $fechaPago = $client->fecha_pago;
        $log = new LogService();

        $restarDia = false;
        if (!$fechaPago) {
            $restarDia = true;
            $fechaPago = Carbon::now();
        }

        $clientRepository = new ClientRepository();
        $typeOfBilling = $clientRepository->getTypeOfBilling($client);
        if ($includeLogs) {
            $log->log($client, 'Cliente #' . $client->id . ' se le puede cobrar ' . $cuantasVecesSeLePuedeCobrar . ' y tiene fecha de pago ' . $fechaPago);
        }

        if ($typeOfBilling == TypeBilling::TYPE_OF_BILLING_PREPAID_RECURRENT) {
            $billingConfiguration = $client->billing_configuration;
            $billingDate = $billingConfiguration->billing_date;

            $month = Carbon::parse($fechaPago)->addMonthsWithoutOverflow($cuantasVecesSeLePuedeCobrar)->startOfMonth();
            if ($billingDate > $month->daysInMonth) {
                $billingDate = $month->daysInMonth;
            }

            $newFechaPago = $month->addDays($billingDate - 1)->endOfDay()->toDateTimeString();
            if ($includeLogs) {
                $log->log($client, 'Cliente #' . $client->id . ' nueva fecha de pago ' . $newFechaPago);
            }
            return $newFechaPago;
        }

        if ($typeOfBilling == TypeBilling::TYPE_OF_BILLING_PREPAID_CUSTOM) {
            // #1348/#1359: si el corte guardado ya venció (o es null), el nuevo corte parte de hoy
            // (BillingExpirationService), así que fecha_pago también: hoy + N meses − 1 día (= corte − 1).
            if (!$client->fecha_corte || Carbon::parse($client->fecha_corte)->lessThan(Carbon::now())) {
                $restarDia = true;
                $fechaPago = Carbon::now();
            }
            if ($restarDia) {
                return Carbon::parse($fechaPago)->addMonthsWithoutOverflow($cuantasVecesSeLePuedeCobrar)->subDay()->endOfDay()->toDateTimeString();
            }
            return Carbon::parse($fechaPago)->addMonthsWithoutOverflow($cuantasVecesSeLePuedeCobrar)->endOfDay()->toDateTimeString();
        }

        if ($typeOfBilling == TypeBilling::TYPE_OF_BILLING_PREPAID_DAILY) {
            return Carbon::parse($fechaPago)->addDays($cuantasVecesSeLePuedeCobrar)->endOfDay()->toDateTimeString();
        }

        throw new \Exception('El cliente ' . $client->id . ' no tiene typeOfBilling seleccionado.');
    }


    /**
     * #1345 (B): fechas que quedarían al cambiar el día de cobro. fecha_pago ya trae los meses
     * pagados por adelantado: se conserva su mes, se pone el día nuevo (sin desbordar a otro mes) y,
     * si esa fecha ya pasó, se pasa al mes siguiente para no cobrar al día siguiente lo ya pagado.
     * fecha_corte = fecha_pago + 1 día. Null si el cliente no tiene fecha_pago.
     */
    public function calcularFechasAlCambiarDia($client, $newBillingDate, ?Carbon $ahora = null): ?array
    {
        if (!$client->fecha_pago) {
            return null;
        }
        $ahora = $ahora ?: Carbon::now();
        $actual = Carbon::parse($client->fecha_pago);
        $poner = function (Carbon $mes) use ($newBillingDate) {
            $m = $mes->copy()->startOfMonth();
            return $m->day(min((int) $newBillingDate, $m->daysInMonth))->setTimeFrom(Carbon::parse($mes));
        };
        $nueva = $poner($actual);
        if ($nueva->lessThan($ahora->copy()->startOfDay())) {
            $nueva = $poner($nueva->copy()->addMonthNoOverflow());
        }
        return [
            'fecha_pago' => $nueva->toDateTimeString(),
            'fecha_corte' => $nueva->copy()->addDay()->toDateTimeString(),
        ];
    }

    public function setNewPaymentDateWhenBillingDateChange($client, $newBillingDate)
    {
        if ($client->fecha_pago) {
            $logService = new LogService();
            $quien = auth()->user()->name ?? 'sistema';
            if (config('billing.ajustar_fechas_cambio_dia_cobro')) {
                $f = $this->calcularFechasAlCambiarDia($client, $newBillingDate);
                $logService->log($client, 'Cliente #' . $client->id . ' cambio de día de cobro (#1345) => fecha_pago: ' . $client->fecha_pago . ' -> ' . $f['fecha_pago'] . ', fecha_corte: ' . $client->fecha_corte . ' -> ' . $f['fecha_corte'] . ' por ' . $quien);
                $client->fecha_pago = $f['fecha_pago'];
                $client->fecha_corte = $f['fecha_corte'];
                $client->save();
                return;
            }
            $fecha_pago = Carbon::parse($client->fecha_pago)->day($newBillingDate)->toDateTimeString();
            $logService->log($client, 'Cliente #' . $client->id . ' se establece nueva fecha de pago => Anterior: ' . $client->fecha_pago . ' Actual: ' . $fecha_pago . ' por ' . $quien);

            $client->fecha_pago = $fecha_pago;
            $client->save();
        }
    }
}
