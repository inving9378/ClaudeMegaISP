<?php

namespace App\Modules\Core\Clientes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Configuracion\Models\BillingConfiguration;
use Illuminate\Http\Request;
use App\Modules\Core\Clientes\Repositories\ClientRepository;
use Illuminate\Support\Facades\Log;

class ClientBillingConfigurationController extends Controller
{
    private $clientRepository;

    public function __construct(ClientRepository $clientRepository)
    {
        $this->clientRepository = $clientRepository;
    }

    public function update(Request $request, $id)
    {
        // #1361: los meses sin cobro solo se capturan por su endpoint con permiso propio; este
        // guardado masivo (guarded=[]) no debe dejar pasarlos.
        $request->request->remove('promo_meses_sin_cobro');
        $request->request->remove('promo_motivo');
        if ($request->isJson()) {
            $request->json()->remove('promo_meses_sin_cobro');
            $request->json()->remove('promo_motivo');
        }
        // FR-05 (#539): «Envío prefactura» del cliente: vacío = usa el valor general; si no, 0-60 días.
        if ($request->has('envio_prefactura_dias')) {
            $dias = trim((string) $request->input('envio_prefactura_dias'));
            $request->merge(['envio_prefactura_dias' => $dias === '' ? null : $dias]);
            $request->validate(
                ['envio_prefactura_dias' => 'nullable|integer|min:0|max:' . \App\Services\Finance\Invoice\ProformaAnticipada::MAX_DIAS],
                [],
                ['envio_prefactura_dias' => 'Envío prefactura']
            );
        }
        // FR-07 (#541): «Facturas máximas sin pago» de 1 a 12 (vacío = 3).
        if ($request->has('facturas_max_sin_pago')) {
            $n = trim((string) $request->input('facturas_max_sin_pago'));
            $request->merge(['facturas_max_sin_pago' => $n === '' ? \App\Services\Finance\Billing\CapaContrato::FACTURAS_MAX_POR_DEFECTO : $n]);
            $request->validate(['facturas_max_sin_pago' => 'integer|min:1|max:12'], [], ['facturas_max_sin_pago' => 'Facturas máximas sin pago']);
        }
        $client = Client::find($id);
        return $this->saveSingleRelationWithoutModel('App\Modules\Core\Configuracion\Models\BillingConfiguration', 'billing_configuration','client_id','id', $client, $request);
    }

    /**
     * #1345 (D): solo lectura. Para el aviso al cambiar el día de cobro: fechas de pago y de corte
     * que quedarían y si el cliente tiene saldo a favor o meses adelantados (fecha_pago futura).
     */
    public function vistaPreviaDiaCobro(Request $request, $id)
    {
        $request->validate(['billing_date' => 'required|integer|min:1|max:31']);
        $client = Client::findOrFail($id);
        $cfg = BillingConfiguration::where('client_id', $id)->first();
        $dia = (int) $request->input('billing_date');
        if (!$cfg || (int) $cfg->billing_date === $dia || !$client->fecha_pago) {
            return response()->json(['avisar' => false]);
        }
        $f = (new \App\Modules\Core\Clientes\Services\BillingPaymentDateService())->calcularFechasAlCambiarDia($client, $dia);
        $adelantado = \Carbon\Carbon::parse($client->fecha_pago)->gt(\Carbon\Carbon::now()->endOfMonth());
        return response()->json([
            'avisar' => $adelantado || (float) ($client->balance->amount ?? 0) != 0,
            'se_aplica' => (bool) config('billing.ajustar_fechas_cambio_dia_cobro'),
            'fecha_pago_actual' => $client->fecha_pago,
            'fecha_pago' => $f['fecha_pago'],
            'fecha_corte' => $f['fecha_corte'],
        ]);
    }

    /** #1361: meses sin cobro que le quedan al cliente y su motivo (solo lectura). */
    public function promoSinCobro($id)
    {
        $cfg = BillingConfiguration::where('client_id', $id)->first();
        return response()->json([
            'meses' => (int) ($cfg->promo_meses_sin_cobro ?? 0),
            'motivo' => $cfg->promo_motivo ?? null,
            'puede_editar' => (bool) auth()->user()?->can('client_edit_promo_meses_sin_cobro'),
        ]);
    }

    /**
     * #1361: captura de los meses sin cobro (0-6); motivo obligatorio si es mayor que 0. Deja rastro
     * en el historial del cliente (quién, de cuánto a cuánto, motivo). NO toca el cobro (#1357).
     */
    public function guardarPromoSinCobro(Request $request, $id)
    {
        abort_unless(auth()->user()?->can('client_edit_promo_meses_sin_cobro'), 403);
        $request->validate([
            'meses' => 'required|integer|min:0|max:6',
            'motivo' => 'nullable|string|max:255|required_if:meses,1,2,3,4,5,6',
        ], [
            'motivo.required_if' => 'El motivo es obligatorio cuando hay meses sin cobro.',
        ], ['meses' => 'Meses sin cobro', 'motivo' => 'Motivo']);

        $client = Client::findOrFail($id);
        $meses = (int) $request->input('meses');
        $motivo = $meses > 0 ? trim((string) $request->input('motivo')) : null;

        $cfg = BillingConfiguration::firstOrNew(['client_id' => $client->id]);
        $antes = (int) ($cfg->promo_meses_sin_cobro ?? 0);
        $motivoAntes = $cfg->promo_motivo;
        if ($antes === $meses && $motivoAntes === $motivo) {
            return response()->json(['meses' => $meses, 'motivo' => $motivo, 'cambio' => false]);
        }
        $cfg->promo_meses_sin_cobro = $meses;
        $cfg->promo_motivo = $motivo;
        $cfg->save();

        activity('promo-sin-cobro')->causedBy(auth()->user())->performedOn($client)
            ->tap(function ($activity) use ($client) {
                $activity->client_id = $client->id;
            })
            ->withProperties(['antes' => $antes, 'despues' => $meses, 'motivo' => $motivo, 'motivo_antes' => $motivoAntes])
            ->log('Cliente #' . $client->id . ': meses sin cobro de ' . $antes . ' a ' . $meses
                . ($motivo ? ' (motivo: ' . $motivo . ')' : ''));

        return response()->json(['meses' => $meses, 'motivo' => $motivo, 'cambio' => true]);
    }

    public function getBillingInformationBlock($clientId)
    {
        return $this->clientRepository->getBillingInformationBlock($clientId);
    }

    public function getClientDebitRectificationAgreement(Request $request, $clientId)
    {
        return $this->clientRepository->getClientDebitRectificationAgreement($request, $clientId );
    }

    public function getPaymentMethod($paymentMethod_id)
    {
        return $this->clientRepository->getPaymentMethod( $paymentMethod_id );
    }

    public function getTypeOfBillingByClientId($clientId)
    {
        return $this->clientRepository->getTypeOfBillingByClientId($clientId);
    }



}
