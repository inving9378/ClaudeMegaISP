<?php

namespace App\Modules\Core\CRM\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Clientes\Controllers\ClientHelperController;
use App\Http\Requests\module\crm\ConvertToClientRequest;
use Illuminate\Support\Facades\DB;
use App\Models\Client;
use App\Models\ClientAdditionalInformation;
use App\Models\ClientMainInformation;
use App\Modules\Core\CRM\Models\CrmLeadInformation;
use App\Models\Module;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\HelpersModule\module\crm\CrmDatatableHelper;
use App\Http\Requests\module\crm\CrmCreateRequest;
use App\Modules\Core\CRM\Models\Crm;
use Illuminate\Support\Facades\Auth;
use App\Events\ProspectRegistered;
use Spatie\Activitylog\Models\Activity;

class CrmController extends Controller
{
    private $helper;

    public function __construct(CrmDatatableHelper $helper)
    {
        $model = 'Crm';
        $this->data['url'] = 'core-crm';
        $this->data['module'] = 'Crm';
        $this->data['model'] = 'App\Modules\Core\CRM\Models\\' . $model;
        $this->data['group'] = 'crm';
        $this->helper = $helper;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        return view($this->data['url'] . '::index', $this->data);
    }

    public function success($id)
    {
        return redirect('/crm/editar/' . $id);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        return view($this->data['url'] . '::add', $this->data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(CrmCreateRequest $request)
    {
        try {
            DB::beginTransaction();
            $this->validateFieldByRulesInTableFiledModules($this->data['module'], $request);
            $model = $this->data['model']::create($request->only('enable_same_name_or_rfc'))
                ->createMainInformation($request)
                ->createLeadInformation($request);

            $prospect = $model->crm_lead_information()->first();
            event(new ProspectRegistered($prospect));

            $model->log_activities()->create([
                'user_id' => Auth::user()->id,
                'type' => 'create_crm',
                'data' => json_encode([
                    'crm' => $model->toArray(),
                    'crm_main_information' => $model->crm_main_information()->first()->toArray(),
                    'crm_lead_information' => $model->crm_lead_information()->first()->toArray()
                ])
            ]);

            DB::commit();
            return $model;
        } catch (\Exception $e) {
            DB::rollBack();
            if (request()->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        $this->data['id'] = $id;
        $this->data['tabs'] = $this->getTabs();
        $this->data['moduleTabs'] = $this->getModuleTabs();
        $crmLeadInformation = CrmLeadInformation::where('crm_id', $id)->first();
        if ($crmLeadInformation) {
            // No inflar el score al abrir/refrescar la ficha: abrir el form es render, no
            // interacción real con el prospecto. El score++ aquí contaminaba el ranking del
            // lead por simple navegación (item #268). Contar "veces visto" -> evento aparte.
            return view($this->data['url'] . '::edit', $this->data);
        }
        return view('meganet.pages.404');
    }

    public function getTabs()
    {
        $tabs = [];
        if ($this->userAutenticated()->hasPermissionTo('crm_information_view_tab_crm') || $this->userAutenticated()->isAdmin()) $tabs[] = 'information';
        if ($this->userAutenticated()->hasPermissionTo('crm_document_view_tab_crm') || $this->userAutenticated()->isAdmin()) $tabs[] = 'documents';
        return json_encode($tabs);
    }

    /**
     * Pestañas de la ficha del CRM aportadas por módulos addon (`crm_tab` en
     * module.json), filtradas por permiso. Mismo patrón que
     * ClientController::getModuleTabs.
     *
     * @return string JSON: [{label, component, permission, module}]
     */
    public function getModuleTabs()
    {
        $registry = app(\App\Modules\Core\ModuleManager\Services\ModuleRegistry::class);
        $user     = $this->userAutenticated();
        $isAdmin  = $user->isAdmin();
        $out      = [];

        foreach ($registry->getCrmTabs() as $tab) {
            $component = $tab['component'] ?? null;
            if (empty($component)) {
                continue;
            }

            $perm = $tab['permission'] ?? null;
            if (! $isAdmin && ! empty($perm)) {
                try {
                    if (! $user->hasPermissionTo($perm)) {
                        continue;
                    }
                } catch (\Throwable $e) {
                    continue; // permiso aún inexistente: ocultar a no-admins
                }
            }

            $out[] = [
                'label'      => $tab['label'] ?? ($tab['_module'] ?? 'Módulo'),
                'component'  => $component,
                'permission' => $perm,
                'module'     => $tab['_module'] ?? null,
            ];
        }

        return json_encode($out);
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function ver($id)
    {
        $this->includeLibraryDinamic($this->data['model']);
        $this->data['id'] = $id;

        return view($this->data['url'] . '::ver', $this->data);
    }


    public function viewOfConvertCrmToClient($id)
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        $this->data['id'] = $id;
        return view($this->data['url'] . '::convert', $this->data);
    }

    public function convertToClient(ConvertToClientRequest $request, $crmId)
    {
        // Inicia la transacción
        return DB::transaction(function () use ($request, $crmId) {
            $crm = Crm::findOrFail($crmId); // Si no existe, lanza excepción y revierte
            $client = Client::create();

            // 1. Crear ClientMainInformation
            $mainInfoModule = Module::where('name', 'ClientMainInformation')->first();
            abort_if(!$mainInfoModule, 500, 'Catálogo de módulo ClientMainInformation ausente');
            $modules = $mainInfoModule->fields->pluck('name')->toArray();
            $input = $request->only($modules);
            $input['client_id'] = $client->id;
            // FR-03/FR-04 (#537/#538): el plazo (y el estado) con que nace queda en el historial del cliente.
            $new_client = \App\Services\Clientes\HistorialCliente::conOrigen(
                \App\Models\ClientHistorialCambio::ORIGEN_USUARIO,
                fn () => ClientMainInformation::create($input),
                'Convertido del prospecto CRM #' . $crmId
            );

            // 2. Crear ClientAdditionalInformation
            $additionalInfoModule = Module::where('name', 'ClientAdditionalInformation')->first();
            abort_if(!$additionalInfoModule, 500, 'Catálogo de módulo ClientAdditionalInformation ausente');
            $modules = $additionalInfoModule->fields->pluck('name')->toArray();
            $input = $request->only($modules);
            $input['client_id'] = $client->id;
            ClientAdditionalInformation::create($input);

            // 3. Procesar documentos y pasos adicionales
            $client->addDocumentFromOlderCrm($crm);

            $clientHelperController = new ClientHelperController($client);
            $clientHelperController->stepNeededWhenNewClientIsCreated();

            // 4. Registrar actividad y eliminar CRM
            activity()->tap(function (Activity $activity) use ($client) {
                $activity->client_id = $client->id;
            })->log('Cliente #' . $client->id . ' creado desde el convertir crm to client por ' . Auth::user()->name);

            $crm->delete();

            return $client->id;
        });
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $model = $this->data['model']::findOrFail($id);
        $model->delete();
        return redirect()->back()->with('message', $this->data['module'] . ' Eliminado Correctamente');
    }

    public function table(Request $request)
    {
        return $this->helper->fetch_datatable_data($request, $this->data['model']);
    }

    public function updateLastContacted($id)
    {
        $this->data['model']::findOrFail($id)->crm_lead_information()->update(['last_contacted' => Carbon::now()->toDateString()]);
    }

    public function getCrmMainInformationIdAndCrmLeadInformationId($crmId)
    {
        $model = $this->data['model']::findOrFail($crmId);
        return [
            'crmMainInformationId' => $model->crm_main_information->id,
            'crmLeadInformationId' => $model->crm_lead_information->id,
        ];
    }
}
