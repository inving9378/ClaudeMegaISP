<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Services\EncuestaAtencionService;
use App\Modules\Addons\Talento\Support\PayWeek;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Talento › Encuestas de atención (23-nov-2026): la lista «Por llamar» donde quien hace las llamadas captura
 * las respuestas, lo contestado y el promedio de la semana de cada quien de Mostrador.
 */
class TalentoEncuestaAtencionController extends Controller
{
    private const PERMISO = 'talento.encuestas.manage';

    public function __construct(private EncuestaAtencionService $encuestas) {}

    public function index()
    {
        $this->authorize(self::PERMISO);

        return view('addon-talento::talento.encuestas');
    }

    public function data(Request $request)
    {
        $this->authorize(self::PERMISO);
        $semana = PayWeek::current();

        $porLlamar = $this->encuestas->porLlamar();
        $contestadas = TalentoEncuestaAtencion::where('estado', '!=', TalentoEncuestaAtencion::PENDIENTE)
            ->where('updated_at', '>=', now()->subDays(30))
            ->orderByDesc('updated_at')
            ->limit(300)
            ->get();
        $tickets = DB::table('tickets')->whereIn('id', $porLlamar->pluck('ticket_id')->merge($contestadas->pluck('ticket_id')))
            ->get(['id', 'topic', 'created_at'])->keyBy('id');
        $clientes = DB::table('client_main_information')
            ->whereIn('client_id', $porLlamar->pluck('client_id')->merge($contestadas->pluck('client_id'))->filter())
            ->get(['client_id', 'name', 'father_last_name', 'mother_last_name'])
            ->mapWithKeys(fn ($c) => [$c->client_id => trim("{$c->name} {$c->father_last_name} {$c->mother_last_name}")]);
        $semanales = TalentoEncuestaAtencion::where('estado', TalentoEncuestaAtencion::RESPONDIDA)
            ->whereBetween('respondida_at', [$semana['start_instant'], $semana['end_instant']])
            ->get();
        $personas = DB::table('talento_colaboradores as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.id', $porLlamar->pluck('colaborador_id')->merge($contestadas->pluck('colaborador_id'))->merge($semanales->pluck('colaborador_id')))
            ->selectRaw("c.id, TRIM(CONCAT(u.name, ' ', COALESCE(u.father_last_name, ''))) as nombre")
            ->pluck('nombre', 'id');

        $fila = fn (TalentoEncuestaAtencion $e) => [
            'id'           => $e->id,
            'ticket_id'    => $e->ticket_id,
            'tema'         => $tickets[$e->ticket_id]->topic ?? null,
            'cliente_id'   => $e->client_id,
            'cliente'      => $clientes[$e->client_id] ?? null,
            'telefono'     => $e->telefono,
            'canal'        => $e->canal,
            'atendio'      => $personas[$e->colaborador_id] ?? null,
            // El día en que se atendió: el del ticket (la encuesta sale al día siguiente) o el de la llamada a Mostrador.
            'fecha'        => $tickets[$e->ticket_id]->created_at ?? ($e->atendida_at ?? $e->created_at)?->toDateTimeString(),
            'intentos'     => $e->intentos_llamada,
            'estado'       => $e->estado,
            'calificacion' => $e->calificacion,
            'resuelto'     => $e->resuelto ? TalentoEncuestaAtencion::RESUELTO[$e->resuelto] : null,
            'comentario'   => $e->comentario,
            'por_llamada'  => $e->capturada_por !== null,
            // 25-dic: la preguntó la campaña «Calificación de atención» y el cliente marcó en su teléfono.
            'automatica'   => $e->canal === TalentoEncuestaAtencion::AUTOMATICA,
        ];

        $resumen = $semanales
            ->groupBy('colaborador_id')
            ->map(fn ($grupo, $colaboradorId) => [
                'persona'       => $personas[$colaboradorId] ?? null,
                'contestadas'   => $grupo->count(),
                'promedio'      => round($grupo->avg('calificacion'), 2),
                'por_telefono'  => $grupo->where('canal', TalentoEncuestaAtencion::AUTOMATICA)->count(),
                // En las automáticas no se pregunta si se resolvió: vacío no es «no».
                'sin_resolver'  => $grupo->whereNotNull('resuelto')->where('resuelto', '!=', 'si')->count(),
            ])->sortByDesc('promedio')->values();

        return response()->json([
            'por_llamar'  => $porLlamar->map($fila)->values(),
            'contestadas' => $contestadas->map($fila)->values(),
            'semana'      => ['desde' => $semana['period_start'], 'hasta' => $semana['period_end'], 'resumen' => $resumen],
            'opciones'    => TalentoEncuestaAtencion::RESUELTO,
        ]);
    }

    /** Respuestas que dio el cliente por teléfono. */
    public function responder(Request $request, int $id)
    {
        $this->authorize(self::PERMISO);
        $data = $request->validate([
            'calificacion' => 'required|integer|between:1,5',
            'resuelto'     => 'required|in:' . implode(',', array_keys(TalentoEncuestaAtencion::RESUELTO)),
            'comentario'   => 'nullable|string|max:1000',
        ]);
        $this->encuestas->responder(TalentoEncuestaAtencion::findOrFail($id), (int) $data['calificacion'], $data['resuelto'], $data['comentario'] ?? null, auth()->id());

        return response()->json(['ok' => true]);
    }

    public function noContesto(int $id)
    {
        $this->authorize(self::PERMISO);
        $encuesta = TalentoEncuestaAtencion::findOrFail($id);
        $this->encuestas->noContesto($encuesta);

        return response()->json(['ok' => true, 'estado' => $encuesta->estado, 'intentos' => $encuesta->intentos_llamada]);
    }
}
