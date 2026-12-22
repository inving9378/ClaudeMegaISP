<?php

namespace App\Modules\Addons\Tickets\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{

    public function __construct()
    {
        $this->data['url'] = 'meganet.module.tickets';
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $this->data['notifications'] = $this->userNotification();
        return view($this->data['url'] . '.dashboard', $this->data);
    }

    public function getTicketAssignedToMe(Request $request)
    {
        $estado = $request->value;
        $campo = config('unificacion.interruptores.tickets_g1') ? 'assigned_to' : 'customer_lead';
        if ($estado != 'Todo') {
            $ticketAsignedToMe = Ticket::where($campo, $this->userAutenticated()
                ->id)
                ->where('estado', $estado)
                ->orderBy('priority')->get();
            return $ticketAsignedToMe;
        }
        $ticketAsignedToMe = Ticket::where($campo, $this->userAutenticated()
            ->id)
            ->orderBy('priority')->get();
        return $ticketAsignedToMe;
    }

    public function getTicketAssignedTo(Request $request)
    {
        $array = [];
        $estado = $request->value;
        if ($estado != 'Todo') {
            $ticketAsigneds = Ticket::select(DB::raw('count(*), assigned_to'))
                ->with('assign')
                ->where('estado', $estado)
                ->groupBy('assigned_to')
                ->get();
            $ticketCount = DB::table('tickets')->count();
            foreach ($ticketAsigneds as $key => $ticketAsigned) {
                $array[$key]['asignado'] = $ticketAsigned['assign']['name'];
                $array[$key]['cantidad'] = $ticketAsigned['count(*)'];
                $array[$key]['porcentaje'] = $ticketAsigned['count(*)'] * 100 / $ticketCount;
            }
            return $array;
        }
        $ticketAsigneds = Ticket::select(DB::raw('count(*), assigned_to'))
            ->with('assign')
            ->whereHas('assign')
            ->groupBy('assigned_to')
            ->get();
        $ticketCount = DB::table('tickets')->count();
        foreach ($ticketAsigneds as $key => $ticketAsigned) {
            $array[$key]['asignado'] = $ticketAsigned['assign']['name'];
            $array[$key]['cantidad'] = $ticketAsigned['count(*)'];
            $array[$key]['porcentaje'] = $ticketAsigned['count(*)'] * 100 / $ticketCount;
        }
        return $array;
    }

    public function getStatisticsForTarjetsByStatus()
    {
        $array = [
            "Nuevo" => [
                "estado" => "Nuevo",
                "total" => 0,
                "time_human" => "hace unos segundos",
                "icon" => "bx bx-id-card",
                "link" => "/tickets/abiertos",
                "porcent" => "0.0",
            ],
            "Trabajo en curso" => [
                "estado" => "Trabajo en curso",
                "total" => 0,
                "time_human" => "hace unos segundos",
                "icon" => "bx bx-menu-alt-left",
                "link" => "/tickets/abiertos",
                "porcent" => "0.0",
            ],
            "Resueltos" => [
                "estado" => "Resueltos",
                "total" => 0,
                "time_human" => "hace unos segundos",
                "icon" => "bx bx-list-check",
                "link" => "/tickets/cerrados",
                "porcent" => "0.0",
            ],
            "Esperando al agente" => [
                "estado" => "Esperando al agente",
                "total" => 0,
                "time_human" => "hace unos segundos",
                "icon" => "bx bx-user",
                "link" => "/tickets/abiertos",
                "porcent" => "0.0",
            ],
            "Cerrado" => [
                "estado" => "Cerrados",
                "total" => 0,
                "time_human" => "hace unos segundos",
                "icon" => "bx bx-user",
                "link" => "/tickets/cerrados",
                "porcent" => "0.0",
            ],
            "Reciclado" => [
                "estado" => "Reciclados",
                "total" => 0,
                "time_human" => "hace unos segundos",
                "icon" => "bx bx-user",
                "link" => "/tickets/reciclados",
                "porcent" => "0.0",
            ]
        ];

        $ticket_infos = Ticket::groupBy('estado')->select('estado', DB::raw('count(*) as total'))->get();
        $ticketCount = DB::table('tickets')->count();

        foreach ($ticket_infos as $ticket_info) {
            $array[$ticket_info['estado']]['total'] = $ticket_info['total'];
            $array[$ticket_info['estado']]['time_human'] = $ticket_info['time_human'];
            $array[$ticket_info['estado']]['porcent'] = $ticket_info['total'] * 100 / $ticketCount;
        }

        return $array;
    }


    public function getTicketsByDateAndStatus($startDate, $endDate, $estado)
    {
        $startDate = date('Y-m-d 00:00:00', strtotime($startDate));
        $endDate = date('Y-m-d 23:59:59', strtotime($endDate));

        // Tickets del rango por responsable, para la gráfica del panel. Se agrupa SOLO por responsable:
        // antes también por created_at y cada ticket salía como su propia rebanada. Un ticket sin
        // responsable, o cuyo usuario ya no existe, cuenta como «Sin asignar» (antes tiraba un 500 al
        // leer el nombre de nadie). El porcentaje es sobre los tickets del mismo rango, con un decimal.
        $filas = Ticket::query()
            ->select('assigned_to', DB::raw('count(*) as count'))
            ->with('assign:id,name')
            ->when($estado != 'Todo', fn ($q) => $q->where('estado', $estado))
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('assigned_to')
            ->get();

        $total = (int) $filas->sum('count');
        $porResponsable = [];
        foreach ($filas as $fila) {
            $clave = $fila->assign ? 'u' . $fila->assign->id : 'sin';
            $porResponsable[$clave] ??= ['asignado' => $fila->assign->name ?? 'Sin asignar', 'cantidad' => 0];
            $porResponsable[$clave]['cantidad'] += (int) $fila->count;
        }

        return array_values(array_map(fn ($r) => $r + [
            'porcentaje' => $total ? round($r['cantidad'] * 100 / $total, 1) : 0,
        ], $porResponsable));
    }
}
