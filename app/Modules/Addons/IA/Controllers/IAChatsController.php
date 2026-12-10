<?php

namespace App\Modules\Addons\IA\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\IA\Models\IAChat;
use App\Modules\Addons\IA\Models\IAChatMensaje;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IASugerencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Asistente IA → Chats de las IAs: el historial central de todo lo que hablaron JARVIS, WhatsApp,
 * María, Marketing y el chat de Asistente IA. Solo lectura. Por omisión lo ven super-administrador
 * y DESARROLLADOR (permiso ia_view_chats_ias).
 */
class IAChatsController extends Controller
{
    public function index()
    {
        $this->data['url'] = 'meganet.module.ia';
        $this->data['module'] = 'IA';
        $this->data['notifications'] = $this->userNotification();

        return view('addon-ia::chats', $this->data);
    }

    public function lista(Request $request): JsonResponse
    {
        $q = IAChat::query()->with('hija:id,nombre')
            ->when($request->filled('canal'), fn ($q) => $q->where('canal', $request->input('canal')))
            ->when($request->filled('hija'), fn ($q) => $q->where('ia_hija_id', (int) $request->input('hija')))
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->input('estado')))
            ->when($request->filled('desde'), fn ($q) => $q->where('ultimo_at', '>=', $request->date('desde')->startOfDay()))
            ->when($request->filled('hasta'), fn ($q) => $q->where('ultimo_at', '<=', $request->date('hasta')->endOfDay()));

        $buscar = trim((string) $request->input('q', ''));
        if ($buscar !== '') {
            $q->where(function ($w) use ($buscar) {
                $w->where('titulo', 'like', "%{$buscar}%")
                    ->orWhere('contacto_nombre', 'like', "%{$buscar}%")
                    ->orWhere('contacto_telefono', 'like', '%' . preg_replace('/\D+/', '', $buscar ?: 'x') . '%')
                    ->orWhere('resumen', 'like', "%{$buscar}%")
                    ->orWhereIn('id', $this->chatsQueDicen($buscar));
            });
        }

        $pagina = $q->orderByDesc('ultimo_at')->orderByDesc('id')->paginate(30);
        $pagina->getCollection()->transform(fn (IAChat $c) => $this->fila($c));

        return response()->json($pagina);
    }

    public function filtros(): JsonResponse
    {
        $porCanal = IAChat::query()->select('canal', DB::raw('COUNT(*) AS total'))->groupBy('canal')->pluck('total', 'canal');
        $hoy = IAChat::query()->where('ultimo_at', '>=', now()->startOfDay())->count();

        return response()->json(['data' => [
            'canales' => collect(IAChat::CANALES)->map(fn ($etiqueta, $clave) => [
                'clave' => $clave, 'etiqueta' => $etiqueta, 'total' => (int) ($porCanal[$clave] ?? 0),
            ])->values(),
            'hijas' => IAHija::query()->whereIn('id', IAChat::query()->select('ia_hija_id')->whereNotNull('ia_hija_id'))
                ->orderBy('nombre')->get(['id', 'nombre']),
            'total' => (int) $porCanal->sum(),
            'hoy' => $hoy,
        ]]);
    }

    public function detalle(int $id): JsonResponse
    {
        $chat = IAChat::with('hija:id,nombre')->findOrFail($id);
        $mensajes = IAChatMensaje::where('ia_chat_id', $chat->id)->orderBy('id')->limit(1000)->get()
            ->map(fn (IAChatMensaje $m) => [
                'id' => $m->id,
                'rol' => $m->rol,
                'contenido' => $m->contenido,
                'meta' => $m->meta ?: null,
                'fecha' => $m->created_at?->toIso8601String(),
            ]);
        $aprendido = IASugerencia::where('ia_chat_id', $chat->id)->orderBy('id')
            ->get(['id', 'tipo', 'titulo', 'estado', 'automatica'])
            ->map(fn ($s) => $s->toArray() + ['tipo_etiqueta' => IASugerencia::TIPOS[$s->tipo] ?? $s->tipo]);

        return response()->json(['data' => $this->fila($chat) + [
            'lista' => $mensajes,
            'aprendido' => $aprendido,
            'enlaces' => $this->enlaces($chat),
        ]]);
    }

    /** Pláticas en las que alguien dijo eso (texto completo de MySQL; si no, LIKE con tope). */
    private function chatsQueDicen(string $buscar)
    {
        if (DB::getDriverName() === 'mysql' && mb_strlen($buscar) >= 3) {
            return IAChatMensaje::query()->select('ia_chat_id')
                ->whereRaw('MATCH(contenido) AGAINST (? IN BOOLEAN MODE)', [self::booleano($buscar)])->limit(2000);
        }

        return IAChatMensaje::query()->select('ia_chat_id')->where('contenido', 'like', "%{$buscar}%")->limit(2000);
    }

    /** «pago tarde» → «+pago* +tarde*»: todas las palabras, aunque sea el principio. */
    private static function booleano(string $texto): string
    {
        $palabras = array_filter(preg_split('/[^\pL\pN]+/u', $texto), fn ($p) => mb_strlen($p) >= 2);

        return implode(' ', array_map(fn ($p) => '+' . $p . '*', array_slice($palabras, 0, 8))) ?: $texto;
    }

    private function fila(IAChat $c): array
    {
        return [
            'id' => $c->id,
            'canal' => $c->canal,
            'canal_etiqueta' => IAChat::CANALES[$c->canal] ?? $c->canal,
            'hija' => $c->hija?->nombre,
            'contacto_tipo' => $c->contacto_tipo,
            'contacto_nombre' => $c->contacto_nombre,
            'contacto_telefono' => $c->contacto_telefono,
            'titulo' => $c->titulo,
            'resumen' => $c->resumen,
            'estado' => $c->estado,
            'mensajes' => (int) $c->mensajes_count,
            'inicio' => $c->inicio_at?->toIso8601String(),
            'ultimo' => $c->ultimo_at?->toIso8601String(),
            'aprendido' => $c->aprendizaje_at !== null,
        ];
    }

    private function enlaces(IAChat $c): array
    {
        $enlaces = [];
        if ($c->contacto_tipo === 'cliente' && $c->contacto_id) {
            $enlaces[] = ['etiqueta' => 'Ficha del cliente', 'url' => "/cliente/editar/{$c->contacto_id}"];
        }
        if ($c->contacto_tipo === 'prospecto' && $c->contacto_id) {
            $enlaces[] = $c->origen_tipo === 'marketing'
                ? ['etiqueta' => 'Lead en Marketing', 'url' => "/marketing/leads/{$c->contacto_id}"]
                : ['etiqueta' => 'Prospecto en CRM', 'url' => "/crm/editar/{$c->contacto_id}"];
        }
        $origen = match ($c->origen_tipo) {
            // El panel de WhatsApp abre esa conversación (la busca por teléfono y la selecciona).
            'whatsapp' => ['etiqueta' => 'Abrir la conversación en WhatsApp', 'url' => '/whatsapp?' . http_build_query(array_filter([
                'conversacion' => $c->origen_id,
                'telefono' => $c->contacto_telefono,
            ]))],
            'voip' => ['etiqueta' => 'Llamadas de María', 'url' => '/voip/ia-bot'],
            'ia_chat' => ['etiqueta' => 'Historial de Asistente IA', 'url' => '/ia/historial'],
            default => null,
        };
        if ($origen) {
            $enlaces[] = $origen;
        }
        if ($c->origen_tipo === 'voip' && ($grabacion = $this->grabacionDeMaria($c))) {
            $enlaces[] = ['etiqueta' => 'Grabación de la llamada', 'url' => "/voip/grabaciones/{$grabacion}", 'audio' => true];
        }

        return $enlaces;
    }

    /**
     * La grabación de una llamada que atendió María. Su plática no guarda el uniqueid de Asterisk
     * (lo identifica el AudioSocket), así que se busca en el registro de llamadas por el número
     * que llamó y la hora en que María contestó. Solo para quien puede escuchar grabaciones.
     */
    private function grabacionDeMaria(IAChat $c): ?string
    {
        $digitos = substr(preg_replace('/\D+/', '', (string) $c->contacto_telefono), -10);
        if (strlen($digitos) < 7 || !auth()->user()?->can('voip.grabaciones.escuchar')
            || !class_exists(\App\Modules\Addons\VoIP\Models\Llamada::class)) {
            return null;
        }
        try {
            $inicio = \App\Modules\Addons\VoIP\Models\IaBotConversation::whereKey($c->origen_id)->value('started_at') ?? $c->inicio_at;
            if (!$inicio) {
                return null;
            }
            $inicio = \Illuminate\Support\Carbon::parse($inicio);

            return \App\Modules\Addons\VoIP\Models\Llamada::query()
                ->whereNotNull('grabacion')
                ->where('src', 'like', "%{$digitos}")
                ->whereBetween('start', [$inicio->copy()->subMinutes(5), $inicio->copy()->addMinute()])
                ->orderByDesc('start')
                ->value('uniqueid');
        } catch (\Throwable $e) {
            return null; // sin la base de llamadas (Asterisk) no hay grabación que mostrar
        }
    }
}
