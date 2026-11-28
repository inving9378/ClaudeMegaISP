<?php

namespace App\Modules\Core\Clientes\Services;

use App\Http\Controllers\Utils\ComunConstantsController;
use App\Modules\Core\Clientes\Repositories\ClientRepository;
use App\Jobs\Client\BillingService\RectifyBalanceAndCreateTransaction;
use App\Jobs\ProcessCreateServiceJob;
use App\Modules\Core\Clientes\Models\Client;
use App\Models\TypeBilling;
use App\Repositories\BalanceRepository;
use App\Services\Finance\Billing\CapaContrato;
use App\Services\Finance\Billing\PromoSinCobro;
use App\Services\Finance\Billing\ReglasFacturacion;
use App\Services\Finance\Invoice\ProformaAnticipada;
use Carbon\Carbon;
use App\Services\LogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Activitylog\Models\Activity;

class ClientBillingService
{
    const TYPE_BILLING_EXECUTED_PROCESS = 'process_command';

    protected $logService;
    public function __construct()
    {
        $this->logService = new LogService();
    }

    public function billing($client, $newBalance, $transaction = null)
    {
        // FR-02 (#536), capa previa: un cliente Cancelado (baja definitiva) no se cobra ni se
        // reactiva con un pago; el pago ya abonó al saldo antes de llegar aquí (PaymentClientJob).
        if (! ReglasFacturacion::generaCargos($client)) {
            $this->logService->log($client, 'Cliente #' . $client->id . ' está Cancelado: el pago abonó al saldo, no se cobra ni se reactiva');
            return;
        }

        // FIX (1-oct-2026, hallazgo al verificar a fondo los 4 fixes de pagos recurrentes de
        // hoy — no causado por ninguno de ellos, ya pasaba antes): las dos ramas de abajo
        // corrían SIEMPRE las dos, en secuencia, sin ser mutuamente excluyentes. Para un
        // cliente recurrente con periodo de gracia activo que paga lo que debe,
        // processPaymentForClientRecurrentWithGracePeriodActive() cobra y limpia el periodo
        // de gracia; como processPaymentForRestOfClient() usa el MISMO $newBalance (el saldo
        // de ANTES del pago, no el ya actualizado) y el periodo de gracia ya quedó limpio, su
        // propio guard también se cumplía — y volvía a reconectar/facturar el MISMO pago una
        // segunda vez. Verificado con reproducción real (cliente #17, transacción revertida,
        // cola forzada a sync para ver el resultado final): UN pago generaba DOS facturas
        // idénticas en client_invoices (mismo monto, mismo segundo) — el saldo del cliente NO
        // se duplicaba (eso sí estaba bien), solo el documento de factura.
        // Fix: las dos ramas pasan a ser mutuamente excluyentes para UN mismo pago — si el
        // camino de periodo de gracia aplicó (el cliente calificaba para esa rama), no se
        // intenta también el camino normal para el mismo evento de pago.
        $procesadoPorGracia = $this->processPaymentForClientRecurrentWithGracePeriodActive($client, $newBalance, $transaction);
        if (!$procesadoPorGracia) {
            $this->processPaymentForRestOfClient($client, $newBalance, $transaction);
        }
    }

    public function processPaymentForClientRecurrentWithGracePeriodActive(Client $client, $newBalance, $transaction = null): bool
    {
        // check if is a recurrent user and it has grade period active
        if ($this->iSClientRecurrent($client) && $this->clientHasGracePeriodActive($client)) {
            if ($newBalance >= 0) {
                // FIX (1-oct-2026): eliminaLosServiciosDelAddressList() corría en cuanto
                // $newBalance >= 0, ANTES de saber si el pago dejó al cliente sin deuda. Esa
                // llamada encola ProcessCreateServiceJob (DeployService::deployService() —
                // reconexión real a nivel red/MikroTik), así que un pago que NO alcanzaba a
                // saldar la deuda le devolvía el servicio al cliente aunque su `estado` quedara
                // Bloqueado: el campo decía una cosa, la red hacía otra. Ahora corre DESPUÉS de
                // cobrarYActivarCliente() y SOLO si de verdad quedó sin deuda — mismo booleano
                // que ya gatea activarCliente() (criterio: balance >= 0 tras el pago, no si se
                // cobró un ciclo nuevo — ver el comentario detallado en cobrarYActivarCliente()),
                // para que estado y conectividad queden consistentes.
                $quedoSinDeuda = $this->cobrarYActivarCliente($client, true, $transaction);
                if ($quedoSinDeuda) {
                    $this->eliminaLosServiciosDelAddressList($client);
                }
                // Este evento de pago ya fue atendido por esta rama (haya cobrado un ciclo
                // completo o no) — billing() no debe caer también a processPaymentForRestOfClient().
                return true;
            }
        }
        return false;
    }

    public function processPaymentForRestOfClient(Client $client, $newBalance, $transaction = null)
    {
        if (!$this->clientHasGracePeriodActive($client)) {
            $clientRepository = new ClientRepository();
            $costAllServices = $clientRepository->getCostAllService($client->id);
            if ($newBalance >= $costAllServices) {
                $this->eliminaLosServiciosDelAddressList($client);
                $this->cobrarYActivarCliente($client, false, $transaction);
            }
        }
    }

    private function cobrarYActivarCliente($client, $forceCobrar = false, $transaction = null): bool
    {
        $this->billingServicesByClient($client, null, $forceCobrar, $transaction);

        // FIX (1-oct-2026, primera vuelta, a petición de David tras verificar el cobro de
        // deudas): activarCliente() corría SIEMPRE, incluso con un pago que no cubría ni un
        // ciclo completo — un cliente Bloqueado se reactivaba con solo abonar algo, sin haber
        // cubierto su deuda. El primer intento de fix gateó la reactivación con "¿se cobró al
        // menos un ciclo completo en ESTA llamada?" (el booleano de billingServicesByClient()).
        //
        // BUG REAL ENCONTRADO (1-oct-2026, segunda vuelta — reportado por otra terminal con el
        // caso real del cliente #6722): ese criterio estaba mal. El cron ya había cargado el
        // ciclo adeudado en una corrida ANTERIOR (dejando el balance en negativo y asignando el
        // periodo de gracia vía ClientBalanceObserver). Cuando el cliente paga esa deuda ya
        // cargada — balance pasa de negativo a 0 o un poco positivo (+19 en el caso real) — NO
        // se cobra un ciclo NUEVO en esta llamada (el costo de un ciclo completo ya no cabe en
        // ese saldo pequeño), así que $seCobroAlMenosUnCiclo daba false y el cliente se quedaba
        // Bloqueado PARA SIEMPRE — pagó su deuda y el servicio nunca volvió solo. Verificado con
        // reproducción real (cliente #17 y #7716, dos costos de ciclo distintos, transacción
        // revertida): pagar exactamente la deuda, o un poco de más (como el #6722), dejaba al
        // cliente Bloqueado y encima sin periodo de gracia (removePeriodoGracia() sí corrió).
        //
        // Fix correcto: el criterio de reactivación es el BALANCE tras el pago, no si hubo un
        // cargo nuevo. Saldo >= 0 (deuda saldada o de más, haya o no ciclo nuevo cobrado) →
        // reactiva. Saldo sigue negativo (pago parcial real, deuda sin cubrir) → se mantiene
        // Bloqueado. Esto es consistente con que el sistema es prepago: balance negativo ES la
        // deuda; balance >= 0 significa que no hay deuda pendiente.
        $client->load('balance');
        $sinDeuda = $client->balance->amount >= 0;

        if ($sinDeuda) {
            $client->activarCliente();
        }

        // El valor de retorno lo reusa el llamador para gatear también
        // eliminaLosServiciosDelAddressList() — ver processPaymentForClientRecurrentWithGracePeriodActive.
        // Antes de hoy (código preexistente) esa reconexión corría siempre que $newBalance >= 0,
        // sin gate — este criterio restaura exactamente ese comportamiento para el caso de deuda
        // saldada, y sigue bloqueando la reconexión solo cuando el pago no alcanza a cubrir la deuda.
        return $sinDeuda;
    }

    public function billingServicesByClient(mixed $client, $typeBillingExecute = null, $forceCobrar = false, $transaction = null): bool
    {
        // FR-02 (#536), capa previa: Cancelado no genera cargos (cron, pagos ni recurrentes).
        if (! ReglasFacturacion::generaCargos($client)) {
            return false;
        }

        $clientRepository = new ClientRepository();
        $typeOfBilling = $clientRepository->getTypeOfBilling($client);

        // Reviso si el balance del cliente es suficiente para pagar todos los servicios activos del cliente
        $cuantasVecesSeLePuedeCobrar = $clientRepository->getCuantasVecesSeLePuedenCobrarLosServiciosActivos($client);

        if ($forceCobrar) {
            $this->logService->log($client, 'Cliente #' . $client->id . ' se le va a cobrar de manera forzada ' . $cuantasVecesSeLePuedeCobrar . ' veces y se elimna el periodo de gracia.');
            return $this->billingForce($client, $cuantasVecesSeLePuedeCobrar, $transaction);
        }

        if ($cuantasVecesSeLePuedeCobrar) {
            // Cobro y agrego nueva fecha de pago
            $this->actionBilling($clientRepository, $client, $cuantasVecesSeLePuedeCobrar, $transaction);

            // Actualizo fecha de corte
            $service = new BillingExpirationService($client);
            $client->refresh();
            $service->setNewFechaCorteForClient(null, $cuantasVecesSeLePuedeCobrar);

            $this->logService->log($client, 'Cliente #' . $client->id . ' se le va a cobrar ' . $cuantasVecesSeLePuedeCobrar . ' veces y se elimna el periodo de gracia.');
            return true;
        }

        if ($typeOfBilling == TypeBilling::TYPE_OF_BILLING_PREPAID_RECURRENT && $typeBillingExecute == self::TYPE_BILLING_EXECUTED_PROCESS) {
            // FIX (2026-09-18, decisión de Irving): un cliente RECURRENT sin saldo
            // suficiente solo debe seguir acumulando adeudo automático mientras siga
            // DENTRO de la duración de su contrato (ej. contrató 12 meses, pagó 2 → los
            // 10 restantes SÍ se acumulan; el mes 13 en adelante NO — prepago nunca
            // acumula, eso ya era así). Antes esta rama cobraba indefinidamente sin
            // tope: 93 clientes reales en prod llevaban hasta 26 meses de sobre-cobro
            // automático estando ya Bloqueados. Reusa clientHasReachedContractCap(),
            // que a su vez reusa el cálculo YA EXISTENTE y usado en el documento de
            // contrato (ClientService::getDataPendingPayments()) — cuenta PAGOS REALES
            // hechos vs. duración contratada, no cuántas veces el cron ya cobró de más.
            //
            // FR-07 (#541, decisión de Irving 2026-10-17): con BILLING_CAPA_CONTRATO encendido y para
            // ciclos desde la fecha de las reglas, la capa de contrato decide (vigente / cumplido con
            // tope de facturas sin pago / renovado). Apagada o ciclo anterior → la regla de siempre.
            // #1357: promo de meses sin cobro (interruptor apagado por defecto). Gana sobre Bloqueado y
            // sobre el tope de contrato: el mes se salta, el contador baja y corte/pago avanzan.
            if (PromoSinCobro::omiteCargo($client)) {
                PromoSinCobro::consumirMes($client);
                return true;
            }

            // #1090: con el interruptor encendido, un cliente Bloqueado no acumula el mes de servicio.
            if (ReglasFacturacion::omiteCargoPorBloqueo($client)) {
                $this->logService->log($client, 'Cliente #' . $client->id . ' está Bloqueado — no se le carga el mes de servicio (BILLING_NO_CARGAR_MES_BLOQUEADO).');
                return false;
            }

            $ciclo = ProformaAnticipada::corte($client->fecha_pago) ?? Carbon::today();
            $decision = CapaContrato::decidirCargoSinSaldo($client, $ciclo);
            if ($decision === null) {
                if ($this->clientHasReachedContractCap($client)) {
                    $this->logService->log($client, 'Cliente #' . $client->id . ' ya cubrió (con pagos reales) la duración completa de su contrato — no se le cobra más automáticamente sin saldo.');
                    return false;
                }
            } elseif (! $decision['cobrar']) {
                $this->logService->log($client, 'Cliente #' . $client->id . ': ' . $decision['motivo']);
                if (! empty($decision['inactivar'])) {
                    CapaContrato::inactivarPorImpagos((int) $client->id, (int) $decision['impagos']);
                }
                return false;
            }

            $this->actionBilling($clientRepository, $client, 1, $transaction);
            if ($decision !== null) {
                CapaContrato::registrarCargo((int) $client->id, $ciclo, $decision);
            }

            // REVERTIDO (2026-10-15, decisión del equipo): el cálculo de fechas vuelve a como estaba en
            // V1.34 (9-sep) — este cobro sin saldo mueve fecha_pago pero NO fecha_corte. Se quitó el
            // setNewFechaCorteForClient(null, 1) que había agregado 9559074e (2026-09-18).

            $this->logService->log($client, 'Cliente #' . $client->id . ' no tiene suficiente balance pero le cobro el servicio');
            return true;
        }

        $this->logService->log($client, 'Cliente #' . $client->id . ' no tiene suficiente balance para cobrar los servicios');
        return false;
    }

    private function billingForce($client, $cuantasVecesSeLePuedeCobrar, $transaction = null): bool
    {
        $cuantasVecesSeLePuedeCobrar = $cuantasVecesSeLePuedeCobrar ?: 0;
        $clientRepository = new ClientRepository();

        // REVERTIDO (2026-10-15, decisión del equipo): el cálculo de fechas vuelve a como estaba en
        // V1.34 (9-sep) — removePeriodoGracia() recalcula fecha_corte (true, N+1) como antes de
        // 23cf6beb (2026-10-01). Ojo: con un pago que no cubre un ciclo (N=0) esto vuelve a avanzar
        // el corte (caso #6722); el cliente sigue sin reactivarse porque eso se decide por saldo.
        $clientRepository->removePeriodoGracia($client, true, $cuantasVecesSeLePuedeCobrar + 1);

        $this->logService->log($client, 'Cliente #' . $client->id . ' se elimina el periodo de gracia desde billingForce');

        if ($cuantasVecesSeLePuedeCobrar > 0) {
            $this->actionBilling($clientRepository, $client, $cuantasVecesSeLePuedeCobrar, $transaction);

            // Actualizo fecha de corte
            $service = new BillingExpirationService($client);
            $service->setNewFechaCorteForClient(null, $cuantasVecesSeLePuedeCobrar);

            $this->logService->log($client, 'Cliente #' . $client->id . ' se establece nueva fecha de corte');

            return true;
        }

        // N=0: pago que no alcanzó a cubrir ni un ciclo completo — no se cobró nada,
        // cobrarYActivarCliente() NO debe reactivar al cliente con esto.
        return false;
    }

    public function getClientToBillingServices($date = null)
    {
        return (new ClientRepository())->getClientsToBillingServices($date);
    }


    public function billingClientServices()
    {
        // Obtener clientes desde el repo
        $clientsToBilling = $this->getClientToBillingServices();
        // Procesar de a 200 para evitar saturar la memoria
        foreach ($clientsToBilling->chunk(200) as $chunk) {
            foreach ($chunk as $client) {
                DB::beginTransaction();
                try {
                    // Todo el billing completo del cliente
                    $this->billingServicesByClient(
                        $client,
                        self::TYPE_BILLING_EXECUTED_PROCESS
                    );
                    DB::commit();
                } catch (\Throwable $e) {
                    DB::rollBack();
                    // Es MUY importante loguearlo para revisar qué pasó
                    Log::error("Billing failed for client {$client->id}", [
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                    $logService = new LogService();
                    $logService->log($client, 'Fallo el cobro de servicios desde el comando  para el cliente  ' . $client->id);
                }
            }
            gc_collect_cycles();
        }
    }

    protected function actionBilling($clientRepository, $client, $cuantasVecesSeLePuedeCobrar = 1, $transaction = null)
    {
        // BUG REAL (hallazgo relacionado al #6722, 1-oct-2026): esta línea hacía
        // RectifyBalanceAndCreateTransaction::dispatch(...) — SOLO encola el job
        // (QUEUE_CONNECTION=database), no espera a que corra. Justo abajo,
        // setFechaPago() se ejecutaba de inmediato, en el mismo request, sin
        // esperar al worker. Verificado con reproducción real (transacción
        // revertida, cola real sin correr queue:work): fecha_pago YA avanzaba
        // mientras el cargo seguía pendiente en la tabla `jobs`, sin crear
        // ninguna fila nueva en `transactions`. Si el worker tarda, se cae o el
        // job falla, fecha_pago queda adelantado para siempre sin el cargo
        // correspondiente — el cliente "pagó" una fecha que nunca se le cobró.
        // Fix: dispatchSync() en vez de dispatch() — corre el job EN ESTE MISMO
        // proceso (mismo patrón oficial de Laravel para forzar un job en cola a
        // ejecutarse inline), así setFechaPago() de abajo solo se alcanza
        // después de que el cargo de CADA servicio ya se creó de verdad. Si
        // algún servicio falla, la excepción interrumpe el método aquí mismo y
        // fecha_pago NUNCA se mueve — correcto: mejor reintentar la cobranza
        // completa que avanzar fechas con cargos a medias. El job en sí no hace
        // nada pesado (2 escrituras a BD, sin llamadas externas) y ya corre
        // dentro de contextos de background (PaymentClientJob / cron), nunca
        // directo en un request HTTP — no hay riesgo de bloquear al usuario.
        $clientWithServices = $clientRepository->getServicesForClient($client->id);
        $services = ComunConstantsController::ALL_CLIENT_SERVICE;
        foreach ($services as $service) {
            foreach ($clientWithServices->$service as $clientService) {
                RectifyBalanceAndCreateTransaction::dispatchSync($clientService, $cuantasVecesSeLePuedeCobrar, $transaction);
            }
        }

        // Actualizo fecha de pago nueva — solo se llega aquí si el bucle de
        // arriba ya terminó de verdad (ver comentario arriba).
        $billingPaymentDateService = new BillingPaymentDateService();
        $newPaymentDate = $billingPaymentDateService->getNewFechaPagoByClient($client, $cuantasVecesSeLePuedeCobrar);
        $clientRepository->setFechaPago($client, $newPaymentDate);
    }

    public function iSClientRecurrent(Client $client)
    {
        $clientRepository = new ClientRepository();
        $typeOfBilling = $clientRepository->getTypeOfBilling($client);
        return $typeOfBilling === TypeBilling::TYPE_OF_BILLING_PREPAID_RECURRENT;
    }

    private function clientHasGracePeriodActive(Client $client)
    {
        return $client->fecha_fin_periodo_gracia != null;
    }

    /**
     * ¿Ya cubrió (con pagos REALES) la duración completa de su contrato? Reusa
     * ClientService::getDataPendingPayments() — el mismo cálculo ya usado para el
     * documento de contrato (contract_months de duration_contracts vs. pagos reales
     * en `transactions` tipo Pago) — en vez de duplicar la fórmula. `mesesRestantes`
     * ya viene topado en 0 por ese método si el cliente pagó igual o más meses de los
     * que contrató. Sin `duration_contract` asignado (0 meses) → conservador: se trata
     * como ya cubierto (no se le acumula nada más sin ese dato).
     */
    private function clientHasReachedContractCap(Client $client): bool
    {
        $clientService = new ClientService($client);
        $data = $clientService->getDataPendingPayments();

        return ($data['mesesRestantes'] ?? 0) <= 0;
    }

    private function eliminaGracePeriod(Client $client)
    {
        $clientRepository = new ClientRepository();
        $clientRepository->removePeriodoGracia($client);
        activity()->tap(function (Activity $activity) use ($client) {
            $activity->client_id = $client->id;
        })->log('Cliente #' . $client->id . ' pago su deuda del periodo de gracia');
    }

    private function eliminaLosServiciosDelAddressList(Client $client)
    {
        $repository = new ClientRepository();
        $clientServices = $repository->getServicesForClient($client->id);
        $services = ComunConstantsController::ALL_CLIENT_SERVICE;
        foreach ($services as $service) {
            foreach ($clientServices->$service as $clientService) {
                ProcessCreateServiceJob::dispatch($clientService);
            }
        }
    }
}
