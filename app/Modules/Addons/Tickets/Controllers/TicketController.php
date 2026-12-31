<?php

namespace App\Modules\Addons\Tickets\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientMainInformation;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\HelpersModule\module\ticket\TicketsDatatableHelper;
use App\Http\Requests\module\ticket\TicketCreateRequest;
use App\Http\Requests\module\ticket\TicketUpdateRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Jobs\SendTicketNotificationJob;
use App\Notifications\TicketOpen;

class TicketController extends Controller
{

    private $helper;

    public function __construct(TicketsDatatableHelper $helper)
    {
        $model = 'Ticket';
        $this->data['url'] = 'meganet.module.tickets';
        $this->data['module'] = 'Ticket';
        $this->data['model'] = 'App\Models\\' . $model;
        $this->data['group'] = 'tickets';
        $this->data['fields'] = config('constants.model.' . $model . '.FIELDS');
        $this->data['columns'] = ['data' => config('constants.model.' . $model . '.DATATABLE_FIELDS')];
        $this->helper = $helper;
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function ver($id)
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        $this->data['id'] = $id;

        return view($this->data['url'] . '.ver', $this->data);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function opened($clientId = null)
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        $filters[] = ["estado" => 'Nuevo'];
        if ($clientId) {
            $filters[] = ["customer_lead" => $clientId];
        }

        $this->data['filters'] = json_encode($filters);
        return view($this->data['url'] . '.opened', $this->data);
    }

    public function closed($clientId = null)
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        $filters[] = ["estado" => 'Cerrado'];
        if ($clientId) {
            $filters[] = ["customer_lead" => $clientId];
        }

        $this->data['filters'] = json_encode($filters);
        return view($this->data['url'] . '.closed', $this->data);
    }

    public function trash()
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic($this->data['model']);
        return view($this->data['url'] . '.trash', $this->data);
    }

    public function setStatusTicketById($id, Request $request)
    {
        $ticket = $this->data['model']::findOrFail($id);
        $request->validate([
            'statusTicket' => ['required', 'string', \Illuminate\Validation\Rule::in(
                array_merge(\App\Modules\Addons\Tickets\Services\MisTicketsService::ESTADOS, ['Reciclado'])
            )],
        ]);
        $cambios = ['estado' => $request->statusTicket];
        if (config('unificacion.interruptores.tickets_fechas_g3a')) {
            // closed_at: al cerrar se fija (si no tenía); al reabrir se limpia.
            if ($request->statusTicket === 'Cerrado') {
                $cambios['closed_at'] = $ticket->closed_at ?: now();
            } else {
                $cambios['closed_at'] = null;
            }
        }
        return $ticket->update($cambios);
    }

    public function notificationsReadMarked($notificationId)
    {
        $user = User::find(Auth::user()->id);
        $found = $user->notifications->where('id', $notificationId)->first();
        abort_if(!$found, 404);
        $idTiket = $found->data[0]['id'];
        foreach ($user->unreadNotifications->where('id', $notificationId) as $notification) {
            $notification->markAsRead();
        }
        return redirect('/tickets/ver/' . $idTiket);
    }

    public function getUserDataTicketById($id)
    {
        $ticket = $this->data['model']::find($id);
        $clientId = $ticket->customer_lead;
        $clientData = ClientMainInformation::where('client_id', $clientId)->first();
        if ($clientData) return [
            'name' => $clientData->client_name_with_fathers_names,
            'email' => $clientData->email,
            'phone' => $clientData->phone,
            'id' => $clientData->client_id,
        ];

        // Fallback para tickets sin customer_lead: buscar cliente por email del reporter
        if ($ticket->reporter_id) {
            $user = User::find($ticket->reporter_id, ['id', 'name', 'email', 'phone']);
            if ($user?->email) {
                $clientData = ClientMainInformation::where('email', $user->email)->first();
                if ($clientData) return [
                    'name'  => $clientData->client_name_with_fathers_names,
                    'email' => $clientData->email,
                    'phone' => $clientData->phone,
                    'id'    => $clientData->client_id,
                ];
            }
            if ($user) return [
                'name'  => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'id'    => null,
            ];
        }

        return [];
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create($clientId = null)
    {
        $this->data['clientId'] = $clientId;
        $this->includeLibraryDinamic($this->data['model']);
        return view($this->data['url'] . '.add', $this->data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(TicketCreateRequest $request)
    {
        $this->validateFieldByRulesInTableFiledModules($this->data['module'],$request);
        $attachments = collect($request)->filter(function ($value, $key) {
            return Str::contains($key, ['attachments']);
        });
        $request = collect($request)->filter(function ($value, $key) {
            return !Str::contains($key, ['attachments']);
        });

        $input = defined($this->data['model'] . '::MULTIPLE_RELATIONS') ?
            $request->except(collect($this->data['model']::MULTIPLE_RELATIONS)->keys()->toArray()) :
            $request->all();

        if (isset($input['hidden'])) $input['hidden'] = ($input['hidden'] == 'true');

        $reporter = $this->userAutenticated();
        $rol = $this->userAutenticated()->getRoleNames()->toArray();

        $input['customer_lead'] = $input['customer_lead'] ?? 0;
        $input['reporter_id'] = $reporter->id;
        $input['reporter'] = $reporter->name;
        $input['reporter_type'] = implode(", ", $rol);
        $input['date_time'] = Carbon::parse($input['date_time'])->format('Y-m-d\TH:i');



        $imputTicketThread =
            [
                'edited_by' => $reporter->id,
                'client_id' => $input['customer_lead'],
                'message' => $input['message'] ?? NULL,
                'hidden' => false,
            ];

        unset($input['message']);


        $model = $this->data['model']::create($input)
            ->uploadManyFiles($attachments)
            ->ticketCreateTicketThread($imputTicketThread);

        $this->saveRelationMultipleIfExist($this->data['model'], $model, $request);

        SendTicketNotificationJob::dispatchAfterResponse($model, $model->ticket_thread()->first());
        return ['id' => $model->id];
    }

    public function success($id)
    {
        return redirect('/tickets/ver/' . $id);
    }

    /**
     * La vista "meganet.module.tickets.edit" no existe — nunca se creó tras
     * pasar la edición de tickets a ver() (mismo patrón que success(), arriba).
     * Nada del frontend enlaza aquí; si alguien visita la ruta a mano, mandarlo
     * a la ficha real en vez de un 500 por vista faltante.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        return redirect('/tickets/ver/' . $id);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function update(TicketUpdateRequest $request, $id)
    {
        $this->validateFieldByRulesInTableFiledModules($this->data['module'],$request);
        $attachments = collect($request)->filter(function ($value, $key) {
            return Str::contains($key, ['attachments']);
        });
        $request = collect($request)->filter(function ($value, $key) {
            return !Str::contains($key, ['attachments']);
        });

        $model = $this->data['model']::find($id);
        $input = defined($this->data['model'] . '::MULTIPLE_RELATIONS') ?
            $request->except(collect($this->data['model']::MULTIPLE_RELATIONS)->keys()->toArray()) :
            $request->all();
        $this->saveRelationMultipleIfExist($this->data['model'], $model, $request, 'sync');

        if (config('unificacion.interruptores.tickets_g1')) {
            // Aviso al responsable NUEVO, ya con el cambio guardado.
            $actualizado = $model->update($input);
            $user = User::find($model->fresh()->assigned_to);
            if ($user) $user->notify(new TicketOpen($model, $model->ticket_thread));
            return $actualizado;
        }

        $asigned = $model->assigned_to;
        $user = User::find($asigned);
        if ($user) $user->notify(new TicketOpen($model, $model->ticket_thread));

        return $model->update($input);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $this->data['model']::findOrFail($id)->delete();
        return redirect()->back()->with('message', $this->data['module'] . ' Eliminado Correctamente');
    }

    public function table(Request $request)
    {
        return $this->helper->fetch_datatable_data($request, $this->data['model']);
    }

    /**
     * #3852: datos para exportar a Excel una bandeja (abiertos / cerrados / reciclados).
     * Solo las columnas visibles de la bandeja (las del módulo Ticket), sin datos extra del cliente.
     * El permiso ticket_export_* lo exige config/route_permission.php; el Excel lo arma el cliente.
     */
    public function exportar($bandeja)
    {
        $estados = ['abiertos' => 'Nuevo', 'cerrados' => 'Cerrado', 'reciclados' => 'Reciclado'];
        abort_unless(isset($estados[$bandeja]), 404);

        $modulo = \App\Models\Module::where('name', 'Ticket')->first();
        $columnas = $modulo
            ? $modulo->columnsDatatable->filter(fn ($c) => $c->name !== 'action')->values()
            : collect();
        $nombres = $columnas->pluck('name')->all();

        $filas = Ticket::where('estado', $estados[$bandeja])->orderByDesc('id')->get()
            ->map(fn ($t) => collect($nombres)->map(fn ($n) => $t->getAttribute($n))->all())
            ->all();

        return response()->json([
            'bandeja' => $bandeja,
            'encabezados' => $columnas->map(fn ($c) => $c->label ?: $c->name)->all(),
            'filas' => $filas,
        ]);
    }

    public function getTicketById($id)
    {
        return Ticket::find($id);
    }

    public function getTimeLapsed($id)
    {
        $created = Ticket::findOrFail($id);
        $time = Carbon::parse($created->created_at)->diffForHumans();
        $respuesta = ['time' => $time];
        if (config('unificacion.interruptores.tickets_plazos_g3c')) {
            $respuesta['plazo'] = app(\App\Modules\Addons\Tickets\Services\TicketPlazoService::class)->estado($created);
        }
        return $respuesta;
    }

    public function getDataClient($clientId)
    {
        return Client::findOrFail($clientId)->load('client_main_information');
    }
}
