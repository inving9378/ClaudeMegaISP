<?php

namespace App\Observers;

use App\Http\Controllers\HelperController;
use App\Http\Controllers\Utils\ComunConstantsController;
use App\Http\Repository\ClientMainInformationRepository;
use App\Http\Repository\ClientRepository;
use App\Http\Repository\ColonyRepository;
use App\Http\Repository\MunicipalityRepository;
use App\Http\Repository\StateRepository;
use App\Http\Repository\UserRepository;
use App\Jobs\PupulateUserColumnsDatatableModuleDefaultsJob;
use App\Models\ClientMainInformation;
use App\Models\ClientUser;
use App\Models\TypeBilling;
use App\Models\User;
use App\Services\ClientService\BillingExpirationService;
use App\Services\ClientService\BillingPaymentDateService;
use App\Services\ClientService\SuspendService;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ClientMainInformationObserver
{
    public function creating(ClientMainInformation $clientMainInformation)
    {
        $this->setAddressClient($clientMainInformation);
        if (!$clientMainInformation->user) {
            $helper = new HelperController();
            $clientMainInformation->user = $helper->getGenerateUser($clientMainInformation->client_id, 1);
        }
    }

    /** #1548: la caché por celda del mapa depende de la geodata (y del borrado lógico) de los clientes. */
    private function invalidarZonaSiGeodata(ClientMainInformation $c, bool $siempre = false): void
    {
        if ($siempre || $c->wasChanged('geodata') || $c->wasChanged('deleted_at')) {
            // Un fallo de la caché del mapa nunca debe impedir guardar un cliente ni crear su usuario (created()).
            try {
                \App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository::invalidateNodesCache();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function deleted(ClientMainInformation $clientMainInformation)
    {
        $this->invalidarZonaSiGeodata($clientMainInformation, !empty($clientMainInformation->geodata));
    }

    public function restored(ClientMainInformation $clientMainInformation)
    {
        $this->invalidarZonaSiGeodata($clientMainInformation, !empty($clientMainInformation->geodata));
    }

    public function created(ClientMainInformation $clientMainInformation)
    {
        $this->invalidarZonaSiGeodata($clientMainInformation, !empty($clientMainInformation->geodata));
        $this->createNewUserRoleClient($clientMainInformation);
    }


    public function updating(ClientMainInformation $clientMainInformation)
    {
        $this->setAddressClient($clientMainInformation);
        $this->updateUserIfIsDifferent($clientMainInformation);
    }


    public function updated(ClientMainInformation $clientMainInformation)
    {
        $this->invalidarZonaSiGeodata($clientMainInformation);

        $previousEstado = $clientMainInformation->getOriginal('estado');
        $clientMainInformation->load('client');

        if (
            $previousEstado === ComunConstantsController::STATE_BLOCKED &&
            $clientMainInformation->estado === ComunConstantsController::STATE_ACTIVE
        ) {
            if (is_null($clientMainInformation->client->fecha_pago)) {
                // New Fecha Pago
                $service = new BillingPaymentDateService();
                $fechaPago = $service->getNewFechaPagoByClient($clientMainInformation->client);

                $repository = new ClientRepository();
                $repository->setFechaPago($clientMainInformation->client, $fechaPago);
            }

            $clientRepository = new ClientRepository();
            $clientRepository->removePeriodoGracia($clientMainInformation->client);
        }

        $previousEstado = $clientMainInformation->getOriginal('estado');
        if (
            $previousEstado === ComunConstantsController::STATE_ACTIVE &&
            $clientMainInformation->estado === ComunConstantsController::STATE_BLOCKED &&
            $clientMainInformation->type_of_billing_id != TypeBilling::TYPE_OF_BILLING_PREPAID_RECURRENT
        ) {
            $repository = new ClientRepository();
            $repository->setFechaPago($clientMainInformation->client, null);
        }

        $suspendService = new SuspendService();
        $suspendService->ifClientChangeToBlockedRemoveDateCorte($clientMainInformation);
        $suspendService = new SuspendService();
        $suspendService->ifClientChangeToInactiveRemoveDateCorteAndDatePayment($clientMainInformation);


    }

    public function deleting(ClientMainInformation $clientMainInformation)
    {
        //
    }

    protected function setAddressClient(ClientMainInformation $clientMainInformation)
    {
        $colonyRepository = new ColonyRepository();
        $stateRepository = new StateRepository();
        $muninipalityRepository = new MunicipalityRepository();

        $street = $clientMainInformation->street;
        $internalNumber = $clientMainInformation->internal_number;
        $externalNumber = $clientMainInformation->external_number;
        $colonyName = $clientMainInformation->colony_id != '' ? $colonyRepository->getColonyNameById($clientMainInformation->colony_id) : "";
        $muninipalityName = $clientMainInformation->municipality_id != '' ? $muninipalityRepository->getMunicipalityNameById($clientMainInformation->municipality_id) : "";
        $stateName = $clientMainInformation->state_id != '' ? $stateRepository->getStateNameById($clientMainInformation->state_id) : "";
        $clientMainInformation->address = $street . ' ' . $internalNumber . ' ' . $externalNumber . ' ' . $colonyName . ' ' . $muninipalityName . ' ' . $stateName;
    }

    public function createNewUserRoleClient($clientMainInformation)
    {
        // Guarda null: sin contraseña no se crea usuario de portal. PasswordService::make()
        // exige string (no acepta null tras la migración LFPDPPP). Consistente con la guarda
        // de updateUserIfIsDifferent(). El usuario de portal se crea al asignar contraseña.
        if (empty($clientMainInformation->password)) {
            return;
        }

        $user = new User();
        $user->name = $clientMainInformation->name;
        $user->email = $clientMainInformation->email;
        $user->father_last_name = $clientMainInformation->father_last_name;
        $user->mother_last_name = $clientMainInformation->mother_last_name;
        $user->phone = $clientMainInformation->phone;
        $user->location = $clientMainInformation->location;
        $user->login_user = $clientMainInformation->user;
        $user->password = \App\Services\Security\PasswordService::make($clientMainInformation->password);
        $user->client_id = $clientMainInformation->client_id;
        $user->save();

        $role = \Spatie\Permission\Models\Role::findByName('client');
        $user->assignRole($role);
    }


    public function updateUserIfIsDifferent($clientMainInformation)
    {
        $user = $this->cuentaDelCliente($clientMainInformation);
        if ($user) {
            $user->name = $clientMainInformation->name;
            $user->email = $clientMainInformation->email;
            $user->father_last_name = $clientMainInformation->father_last_name;
            $user->mother_last_name = $clientMainInformation->mother_last_name;
            $user->phone = $clientMainInformation->phone;
            $user->location = $clientMainInformation->location;
            // Un Usuario WEB que ya es de otra cuenta no se guarda (como hacía el índice único, pero
            // con aviso en el campo en vez de un 500): la cuenta y la ficha se quedarían con usuarios
            // distintos y el cliente perdería el enlace con su cuenta.
            $usuarioWeb = $clientMainInformation->user;
            if (filled($usuarioWeb) && $usuarioWeb !== $user->login_user) {
                if (User::where('login_user', $usuarioWeb)->where('id', '<>', $user->id)->exists()) {
                    throw ValidationException::withMessages([
                        'user' => 'Ese Usuario WEB ya lo usa otra cuenta; elige otro.',
                    ]);
                }
                $user->login_user = $usuarioWeb;
            }
            // Sólo re-hashea cuando la contraseña realmente cambió. Así evitamos
            // sobrescribir (y revertir) el hash bcrypt en cada edición de cliente.
            if ($clientMainInformation->isDirty('password') && ! empty($clientMainInformation->password)) {
                $user->password = \App\Services\Security\PasswordService::make($clientMainInformation->password);
            }
            $user->save();
        }
    }

    /**
     * La cuenta que se sincroniza con la ficha (2026-10-23): solo cuentas de cliente (rol client
     * o sin rol, como quedaron las importadas), nunca una de personal ni la del sistema; una de
     * personal ligada al número perdía su usuario de entrada al guardar la ficha. Si el número
     * tiene varias, la que ya tiene el Usuario WEB de la ficha.
     */
    protected function cuentaDelCliente(ClientMainInformation $clientMainInformation): ?User
    {
        $cuentas = User::with('roles')
            ->cuentasDeCliente()
            ->where('client_id', $clientMainInformation->client_id)
            ->orderBy('id')
            ->get();

        return $cuentas->firstWhere('login_user', $clientMainInformation->getOriginal('user'))
            ?? $cuentas->first(fn (User $cuenta) => $cuenta->roles->contains('name', 'client'))
            ?? $cuentas->first();
    }
}
