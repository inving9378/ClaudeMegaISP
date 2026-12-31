<?php

namespace App\Modules\Core\Clientes\Controllers;

use App\Jobs\Mikrotik\CheckMikrotikConection;
use App\Jobs\Mikrotik\MikrotikRemoveClientServiceFromAddressList;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Addons\Payments\Services\PaymentReferenceService;
use App\Http\Controllers\Controller;
use App\Modules\Core\Clientes\Repositories\ClientMainInformationRepository;
use App\Services\Client\ClientIdMigrator;
use App\Services\LogService;
use Illuminate\Http\Request;
use App\Http\Requests\module\client\ClientInformationRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use App\Jobs\Mikrotik\MikrotikCreateAddressList;
use App\Models\Nomenclature;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

class ClientInformationController extends Controller
{
    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\ClientInformation $clientInformation
     * @return \Illuminate\Http\Response
     */
    public function update(ClientInformationRequest $request, $id)
    {
        $this->validateFieldByRulesInTableFiledModules('ClientMainInformation', $request);
        try {
            DB::beginTransaction();
            $client = \App\Models\Client::with('internet_service.router.mikrotik')->findOrFail($id);
            $input = $request->all();

            // #1127: cambiar el estado exige client_update_status también en el servidor
            // (antes solo lo revisaba la UI). Editar otros campos sin tocar el estado sigue igual.
            if (array_key_exists('estado', $input)
                && (string) $input['estado'] !== (string) optional($client->client_main_information)->estado
                && !$this->userAutenticated()->can('client_update_status')) {
                DB::rollBack();
                Log::warning('Cambio de estado de cliente denegado: sin client_update_status', [
                    'client_id' => $client->id,
                    'user_id' => auth()->id(),
                    'estado_enviado' => $input['estado'],
                ]);
                return response()->json([
                    'message' => 'No tienes permiso para cambiar el estado del cliente.',
                    'errors' => ['estado' => ['No tienes permiso para cambiar el estado del cliente.']],
                ], 403);
            }
            // Eliminando la fecha de alta del request para que en el actualizar no cambie el campo
            unset($input['discharge_date']);

            if ($this->ifEstadoChangeToLocked($request)) {
                foreach ($client->internet_service as $clientService) {
                    try {
                        Bus::chain([
                            new CheckMikrotikConection($clientService),
                            new MikrotikCreateAddressList($clientService)
                        ])->dispatch();
                        $logService = new LogService();
                        $logService->log($client, 'Su servicio ' . $clientService->service_name . ' fue colocado en address_list desde el ClientInformationController::update porque fue bloqueado');
                    } catch (\Exception $exception) {
                        Log::info($exception);
                    }
                }
            }

            if ($this->ifEstadoChangeToActive($request)) {
                foreach ($client->internet_service as $clientService) {
                    try {
                        Bus::chain([
                            new CheckMikrotikConection($clientService),
                            new MikrotikRemoveClientServiceFromAddressList($clientService)
                        ])->dispatch();
                        $logService = new LogService();
                        $logService->log($client, 'Su servicio ' . $clientService->service_name . ' fue removido de address_list desde el ClientInformationController::update porque fue Activado');
                    } catch (\Exception $exception) {
                        Log::info($exception);
                    }
                }
            }

            $client->billing_configuration->type_billing_id = $input['type_of_billing_id'];

            $client->billing_configuration->save();
            // #1956: la ficha usa el mismo buscador de cajas que el modal de servicio (#1931) y la misma
            // validación/asignación (`BuscadorNomenclaturaService::ocupar`, UPDATE condicional `client_id is null`).
            // Si el cliente ya tiene puerto en esa caja no se toma otro. Sin caja elegida sigue el flujo de siempre.
            // #2331: con puerto elegido se asigna ese; si ya no se puede dar, la ficha se guarda igual (conserva
            // su nomenclatura) y la respuesta lleva el aviso.
            $cajaId = $input['nomenclatura_caja_id'] ?? null;
            $puertoId = (int) ($input['nomenclatura_puerto_id'] ?? 0) ?: null;
            unset($input['nomenclatura_caja_id'], $input['nomenclatura_puerto_id']);
            $avisoNomenclatura = null;
            $asignada = null;
            $nueva = false;
            if ($cajaId) {
                $buscador = app(\App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService::class);
                try {
                    $fila = (! $puertoId ? Nomenclature::where('client_id', $client->id)->where('mapared_layer_id', (int) $cajaId)->first() : null)
                        ?: $buscador->ocupar((int) $cajaId, (int) $client->id, $puertoId);
                    $asignada = $fila;
                    $nueva = $buscador->nueva;
                    $input['box_nomenclator'] = (string) $fila->id;
                    $avisoNomenclatura = $buscador->aviso;
                } catch (\App\Modules\Core\Clientes\Services\PuertoNoDisponible $e) {
                    unset($input['box_nomenclator']);
                    $avisoNomenclatura = 'La ficha se guardó sin cambiar la nomenclatura: ' . $e->getMessage();
                }
            } elseif (!empty($input['box_nomenclator'])) {
                $nomenclature = Nomenclature::find($input['box_nomenclator']);
                // #3281: con el interruptor encendido también cuenta la ficha de otro cliente.
                if (($nomenclature->client_id != null && $nomenclature->client_id != $client->id)
                    || app(\App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService::class)
                        ->filasEnFichasDeOtros([(int) $nomenclature->id], (int) $client->id)) {
                    // Preparamos el mensaje de error con los duplicados
                    $errors = [
                        'box_nomenclator' => ["Esta Nomenclatura esta siendo Usada"]
                    ];
                    return response()->json([
                        'errors' => $errors
                    ], 422);
                }

                if ($nomenclature->client_id != $client->id && $nomenclature->estaReservada()) {
                    return response()->json([
                        'errors' => ['box_nomenclator' => ["Esta Nomenclatura pertenece a una caja que aún está en Proyectos"]]
                    ], 422);
                }

                $logService = new LogService();
                $oldNomenclature = Nomenclature::where('client_id', $client->id)->first();
                if ($oldNomenclature) {
                    Nomenclature::where('client_id', $client->id)->update(['client_id' => null]);
                    if ($oldNomenclature->id !== $nomenclature->id) {
                        $avisoNomenclatura = app(\App\Modules\Addons\MapaRed\Services\PuertoClienteService::class)
                            ->alQuitarNomenclatura($oldNomenclature, (int) $client->id);
                    }
                    $logService->log($client, 'Nomenclatura cambiada de ' . $oldNomenclature->name . ' a ' . $nomenclature->name . ' por ' . auth()->user()->name . ' desde el ClientInformationController::update');
                } else {
                    $logService->log($client, 'Nomenclatura Asignada ' . $nomenclature->name . ' por ' . auth()->user()->name . ' desde el NomenclatureController::assignClient');
                }

                $nomenclature->update([
                    'client_id' => $id,
                ]);
            }
            // No sobrescribir password si viene vacío del form
            $newPassword = $input['password'] ?? null;
            if (empty($newPassword)) {
                unset($input['password']);
            }

            // FR-02 (#536): el guardado manual de la ficha es lo ÚNICO que puede sacar a un cliente
            // de Cancelado; los procesos automáticos lo dejan como está (EstadoClienteObserver).
            \App\Services\Finance\Billing\ReglasFacturacion::cambioManual(
                fn () => $this->saveSingleRelationIfExist('App\Models\Client', $client, collect($input))
            );

            // Sincronizar users.password al cambiar la password del cliente. Solo la cuenta de este
            // cliente: el Usuario WEB de la ficha puede coincidir con el usuario de una cuenta de
            // personal u otro cliente, y esto le cambiaba la contraseña (2026-10-23).
            if (! empty($newPassword)) {
                $cuentas = User::where('login_user', optional($client->client_main_information)->user)->get()
                    ->filter(fn (User $cuenta) => $cuenta->esCuentaDelCliente((int) $client->id))
                    ->modelKeys();
                if ($cuentas) {
                    User::whereKey($cuentas)
                        ->update(['password' => \App\Services\Security\PasswordService::make($newPassword)]);
                }
            }

            DB::commit();
            // #2345: con la ficha ya guardada, ligar al cliente en el mapa (interruptor apagado = nada).
            if ($asignada && ($ligado = app(\App\Modules\Addons\MapaRed\Services\LigadoAutomaticoService::class)
                ->alAsignar($asignada, (int) $client->id, $nueva))) {
                $avisoNomenclatura = trim($avisoNomenclatura . ' ' . $ligado);
            }
            if ($avisoNomenclatura) {
                return response()->json(['message' => 'Datos guardados', 'aviso_nomenclatura' => $avisoNomenclatura]);
            }

            return redirect()->back()->with('message', 'Información Actualizada Correctamente');
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Un 422 deja el aviso en su campo del formulario (p. ej. Usuario WEB ocupado).
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            Log::info($e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function getClientWithBalance($id)
    {
        $client = Client::where('id', $id)->with('balance')->first();

        // Referencia MEG de pago del cliente. ensureFor es idempotente y la crea si por
        // algún motivo no existiera → la ficha nunca la muestra vacía (auto-repara).
        $paymentReference = PaymentReferenceService::ensureFor((int) $id)->reference;

        if ($client->balance == null) {
            return [
                'name' => $client->clientFullName(),
                'balance' => 0,
                'payment_reference' => $paymentReference
            ];
        }
        return [
            'name' => $client->clientFullName(),
            'balance' => $client->balance->amount,
            'payment_reference' => $paymentReference
        ];
    }

    public function getClientTicketsOpen($id)
    {
        $client = Client::where('id', $id)->withCount('tickets_open', 'tickets_closed')->first();
        return [
            'open' => $client->tickets_open_count,
            'closed' => $client->tickets_closed_count
        ];
    }

    public function ifEstadoChangeToLocked($request)
    {
        $input = $request->all();
        // FR-02 (#536): Cancelado (baja definitiva) también deja el servicio cortado.
        return in_array($input['estado'] ?? null, ['Bloqueado', 'Cancelado', 'Desinstalado'], true);
    }

    public function ifEstadoChangeToActive($request)
    {
        $input = $request->all();
        return ($input['estado'] == 'Activo');
    }

    public function getClientStatus($id)
    {
        $client = \App\Models\Client::findOrFail($id);
        return $client->client_main_information->estado;
    }

    public function editId(Request $request)
    {
        if (!$this->userAutenticated()->can('client_edit_id')) {
            throw new Exception('No tiene permisos para realizar esta acción');
        }

        $request->validate([
            'id_actual' => 'required|numeric|exists:clients,id',
            'id_new'    => 'required|numeric|unique:clients,id',
        ]);

        // La reasignación de TODAS las referencias del cliente (directas y
        // polimórficas, descubiertas desde el esquema) + el reajuste del
        // AUTO_INCREMENT viven en ClientIdMigrator. Así no hay que mantener a
        // mano una lista de tablas que siempre se queda corta cuando se agregan
        // módulos. Auditar cobertura sin tocar datos: `php artisan client:references {id}`.
        $idActual = (int) $request->id_actual;
        $idNew = (int) $request->id_new;

        $summary = app(ClientIdMigrator::class)->migrate($idActual, $idNew);

        activity()->tap(function (Activity $activity) use ($idNew) {
            $activity->client_id = $idNew;
        })->log(
            'Cliente #' . $idActual . ' actualizado a ' . $idNew
            . ' desde el edit_id por el usuario ' . Auth::user()->id
            . '. Tablas afectadas: '
            . collect($summary)->map(fn ($n, $t) => "$t=$n")->implode(', ')
        );

        return response()->json(['success' => true, 'affected' => $summary]);
    }

    public function getDataClientToSelectComponent($id)
    {
        $clientMainInformationRepository = new ClientMainInformationRepository();
        $clientMainInformation = $clientMainInformationRepository->getModelById($id);
        if ($clientMainInformation) {
            return response()->json([
                'address' => $clientMainInformation->address,
                'geo_data' => $clientMainInformation->coordenadas,
                'location_id' => $clientMainInformation->location_id,
            ]);
        }
        return response()->json([
            'address' => '',
            'geo_data' => '',
            'location_id' => '',
        ]);
    }
}
