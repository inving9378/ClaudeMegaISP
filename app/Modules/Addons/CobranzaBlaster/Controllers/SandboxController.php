<?php

namespace App\Modules\Addons\CobranzaBlaster\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaEvento;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaSandboxContacto;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas;
use App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Campañas/Blaster → Sandbox (4-dic, pedido de Irving): clientes de prueba (nombre y teléfono, como
 * clientes falsos) para probar cualquier campaña sin llamar a clientes reales. Los clientes de prueba
 * NO se registran en Clientes: viven en cobranza_sandbox_contactos. Sus llamadas van marcadas como
 * prueba y no cuentan en la campaña ni en el Dashboard.
 */
class SandboxController extends Controller
{
    /** A cuántos clientes de prueba se llama de una vez. */
    public const MAX_POR_PRUEBA = 10;

    /** Una de prueba que no consiguió canal en este tiempo ya no sale. */
    private const MINUTOS_EN_FILA = 10;

    public function index()
    {
        $this->permiso();

        return view('addon-cobranza-blaster::sandbox.index', ['puedeEscuchar' => $this->puedeEscuchar()]);
    }

    // ── Clientes de prueba ──────────────────────────────────────────────────

    public function contactos(): JsonResponse
    {
        $this->permiso();

        return response()->json(['contactos' => CobranzaSandboxContacto::orderBy('nombre')->get()
            ->map(fn ($c) => $this->contacto($c))]);
    }

    public function guardar(Request $request, ?int $id = null): JsonResponse
    {
        $this->permiso();
        $contacto = $id ? CobranzaSandboxContacto::findOrFail($id) : new CobranzaSandboxContacto();

        $data = $request->validate([
            'nombre'         => 'required|string|max:120',
            'telefono'       => 'required|string|max:40',
            'numero_cliente' => ['nullable', 'regex:/^\d{1,12}$/'],
            'saldo'          => 'nullable|numeric|min:0|max:999999',
        ], [
            'nombre.required'   => 'Escribe el nombre del cliente de prueba.',
            'telefono.required' => 'Escribe el teléfono al que se llama.',
            'numero_cliente.regex' => 'El número de cliente de prueba lleva solo dígitos (así se dice en la llamada).',
        ]);

        $telefono = CobranzaLlamada::normalizarTelefono($data['telefono']);
        if ($telefono === null) {
            throw ValidationException::withMessages(['telefono' => 'Escribe un teléfono de 10 dígitos.']);
        }
        $data['telefono'] = $telefono;
        $data['saldo'] = round((float) ($data['saldo'] ?? 0), 2);
        $data['numero_cliente'] = trim((string) ($data['numero_cliente'] ?? '')) ?: null;

        $contacto->fill($data)->save();

        return response()->json(['contacto' => $this->contacto($contacto->fresh()), 'aviso' => $this->avisoCliente($telefono)], $id ? 200 : 201);
    }

    public function eliminar(int $id): JsonResponse
    {
        $this->permiso();
        $contacto = CobranzaSandboxContacto::findOrFail($id);
        // Sin AMI (12-dic): desde la pantalla no se le pregunta a la central (ver recuperarSinNoticias).
        BlastCampanaJob::recuperarSinNoticias(soloPruebas: true);
        if ($contacto->llamadas()->whereIn('estado', ['pendiente', 'marcando'])->exists()) {
            return response()->json(['error' => 'Se le está llamando: espera a que termine la llamada.'], 422);
        }
        // Sus llamadas de prueba se quedan en la lista (con su teléfono), sin el nombre.
        $contacto->delete();

        return response()->json(['ok' => true]);
    }

    // ── Probar una campaña ──────────────────────────────────────────────────

    /** Las campañas que se pueden probar (cualquiera que no se haya eliminado, también borradores). */
    public function campanas(): JsonResponse
    {
        $this->permiso();

        return response()->json(['campanas' => CobranzaCampana::orderByDesc('id')
            ->get(['id', 'nombre', 'color', 'tipo', 'clase', 'estado', 'solo_deudores', 'notas', 'audio_mensaje', 'voz', 'fecha_fin'])
            ->map(fn ($c) => [
                'id'            => $c->id,
                'nombre'        => $c->nombre,
                'color'         => (int) ($c->color ?: 1),
                'tipo'          => $c->tipo,
                'clase'         => $c->clase,
                'estado'        => $c->estado,
                'solo_deudores' => (bool) $c->solo_deudores,
                'mensaje'       => $c->hablaLaNota() ? $c->notas : $c->audio_mensaje,
                'sin_mensaje'   => self::sinMensaje($c),
            ])]);
    }

    /** Llama ya a los clientes de prueba elegidos con el mensaje y la voz de la campaña. */
    public function probar(Request $request): JsonResponse
    {
        $this->permiso();
        $data = $request->validate([
            'campana_id'  => 'required|integer',
            'contactos'   => 'required|array|min:1|max:' . self::MAX_POR_PRUEBA,
            'contactos.*' => 'integer',
        ], [
            'contactos.required' => 'Marca al menos un cliente de prueba.',
            'contactos.min'      => 'Marca al menos un cliente de prueba.',
            'contactos.max'      => 'Hasta ' . self::MAX_POR_PRUEBA . ' clientes de prueba a la vez.',
        ]);

        $campana = CobranzaCampana::find($data['campana_id']);
        if (! $campana) {
            return response()->json(['error' => 'Esa campaña ya no existe.'], 422);
        }
        if ($motivo = self::sinMensaje($campana)) {
            return response()->json(['error' => $motivo], 422);
        }
        $config = VoipConfiguracion::first();
        if ($motivo = VoipConfiguracion::motivoSinLinea($config)) {
            return response()->json(['error' => $motivo], 422);
        }
        if (\App\Modules\Core\Voice\TextoAsterisk::callerId($config->callerid_nombre, $config->callerid_numero) === null) {
            return response()->json(['error' => 'Falta el identificador de llamada en Config. VoIP.'], 422);
        }

        $contactos = CobranzaSandboxContacto::whereIn('id', $data['contactos'])->get();
        if ($contactos->isEmpty()) {
            return response()->json(['error' => 'Esos clientes de prueba ya no existen.'], 422);
        }

        $ids = DB::transaction(fn () => $contactos->map(fn ($c) => CobranzaLlamada::create([
            'campana_id'          => $campana->id,
            'prueba'              => true,
            'client_id'           => null,
            'sandbox_contacto_id' => $c->id,
            'telefono'            => $c->telefono,
            'monto_vencido'       => $campana->solo_deudores ? (float) $c->saldo : 0,
            'estado'              => 'pendiente',
        ])->id)->all());

        ProbarCampanaJob::dispatch($campana->id, $ids);

        return response()->json(['ok' => true, 'llamadas' => $ids]);
    }

    /** Las últimas llamadas de prueba con cómo les fue (y su grabación, si se contestó). */
    public function llamadas(Request $request, EstadisticasCampanas $estadisticas, RegistroLlamada $registro): JsonResponse
    {
        $this->permiso();
        $this->sinCanalATiempo();
        // Las que se quedaron «marcando» sin noticias de Asterisk: con lo que diga el CDR. Sin AMI (12-dic): esta
        // pantalla consulta cada 4 s y no se queda esperando a la central; las que lo necesitan, el blaster o el cron.
        BlastCampanaJob::recuperarSinNoticias(soloPruebas: true);
        // 21-dic: el registro de las que ya terminaron se guarda aquí (la pantalla pregunta cada 4 s mientras falta
        // alguno). En producción la cola es «sync» y no hay quien lo espere; si nadie la ve, lo guarda el cron.
        rescue(fn () => $registro->guardarPendientes(segundos: 4), report: false);

        $filas = DB::table('cobranza_llamadas as l')
            ->leftJoin('cobranza_campanas as c', 'c.id', '=', 'l.campana_id')
            ->leftJoin('cobranza_sandbox_contactos as s', 's.id', '=', 'l.sandbox_contacto_id')
            ->where('l.prueba', true)
            ->orderByDesc('l.id')
            ->limit(min(100, max(10, (int) $request->get('cuantas', 30))))
            ->get(['l.id', 'l.campana_id', 'l.telefono', 'l.estado', 'l.ami_uniqueid', 'l.monto_vencido', 'l.created_at', 'l.updated_at', 'l.ultimo_intento_at',
                   'c.nombre as campana', 'c.color', 'c.tipo', 'c.deleted_at as campana_eliminada', 's.nombre as contacto']);

        $ids = $filas->pluck('id')->all();
        $bitacora = $ids ? CobranzaLlamadaEvento::whereIn('llamada_id', $ids)->whereIn('evento', ['Originate', 'DTMF'])
            ->orderBy('id')->get(['llamada_id', 'evento', 'payload'])->groupBy('llamada_id') : collect();
        $cdr = $estadisticas->cdrDe($filas->where('estado', 'contestada')->pluck('ami_uniqueid')->filter()->all());
        $puedeEscuchar = $this->puedeEscuchar();
        // 21-dic: por qué falló, aunque la central sí haya aceptado la orden (el rechazo es del proveedor).
        $registros = RegistroLlamada::paraLista($filas);

        return response()->json([
            'central'  => $estadisticas->centralDisponible(),
            'llamadas' => $filas->map(function ($f) use ($bitacora, $cdr, $puedeEscuchar, $registros) {
                $eventos = $bitacora[$f->id] ?? collect();
                $originate = $eventos->where('evento', 'Originate')->last();
                $grabacion = $cdr[$f->ami_uniqueid]['grabacion'] ?? null;

                return [
                    'id'              => (int) $f->id,
                    'campana_id'      => (int) $f->campana_id,
                    'campana'         => $f->campana_eliminada ? "{$f->campana} (eliminada)" : $f->campana,
                    'color'           => (int) ($f->color ?: 1),
                    'contacto'        => $f->contacto,
                    'telefono'        => $f->telefono,
                    'estado'          => $f->estado,
                    'saldo'           => (float) $f->monto_vencido,
                    'creada'          => $f->created_at,
                    'marcada'         => $f->ultimo_intento_at,
                    // 14-dic: solo si la central dijo que no (success false). Sin respuesta (success null) la llamada
                    // pudo salir y se resuelve después: el aviso rojo se quedaba aunque terminara «Contestó».
                    'error'           => $originate && ($originate->payload['success'] ?? null) === false ? ($originate->payload['error'] ?? 'La central no aceptó la llamada.') : ($registros[$f->id]['motivo'] ?? null),
                    'registro_pendiente' => $registros[$f->id]['pendiente'] ?? false,
                    'marco_1'         => $eventos->contains('evento', 'DTMF'),
                    // Lo que marcó del 1 al 5 en una de «Calificación de atención» (25-dic); no cuenta para nadie.
                    'es_calificacion' => $f->tipo === CalificacionAtencion::TIPO,
                    'calificacion'    => $cdr[$f->ami_uniqueid]['calificacion'] ?? null,
                    'segundos'        => $cdr[$f->ami_uniqueid]['segundos'] ?? null,
                    'tiene_grabacion' => $grabacion !== null,
                    'grabacion'       => $puedeEscuchar ? $grabacion : null,
                ];
            })->values(),
        ]);
    }

    /** «Ver registro» (21-dic): el motivo, la conversación con el proveedor y los logs de una llamada de prueba. */
    public function registro(int $id, RegistroLlamada $registro): JsonResponse
    {
        $this->permiso();
        // Solo las de prueba: las de las campañas son de clientes.
        $llamada = CobranzaLlamada::where('prueba', true)->findOrFail($id);
        rescue(fn () => $registro->guardarPendientes(segundos: 4), report: false);

        return response()->json(['registro' => $registro->ver($llamada)]);
    }

    // ── Apoyo ───────────────────────────────────────────────────────────────

    private function permiso(): void
    {
        if (! auth()->user()->can('cobranza.manage')) {
            abort(403, 'No tienes permiso para gestionar campañas.');
        }
    }

    private function puedeEscuchar(): bool
    {
        return auth()->user()->can('voip.grabaciones.escuchar') && Route::has('voip.grabaciones.show');
    }

    private function contacto(CobranzaSandboxContacto $c): array
    {
        return [
            'id'             => $c->id,
            'nombre'         => $c->nombre,
            'telefono'       => $c->telefono,
            'numero_cliente' => $c->numero_cliente,
            'saldo'          => (float) $c->saldo,
        ];
    }

    /**
     * Si el número es también el de la ficha de un cliente real, se avisa (no se bloquea: puede ser
     * el celular de alguien del equipo que además es cliente).
     */
    private function avisoCliente(string $telefono): ?string
    {
        $cliente = DB::table('client_main_information as cmi')
            ->join('clients as c', 'c.id', '=', 'cmi.client_id')
            ->whereNull('c.deleted_at')
            ->where(fn ($w) => $w->whereRaw("REGEXP_REPLACE(COALESCE(cmi.phone, ''), '[^0-9]', '') LIKE ?", ['%' . $telefono . '%'])
                ->orWhereRaw("REGEXP_REPLACE(COALESCE(cmi.phone2, ''), '[^0-9]', '') LIKE ?", ['%' . $telefono . '%']))
            ->value('cmi.client_id');

        return $cliente ? "Ojo: ese número también está en la ficha del cliente n.º {$cliente}. Las pruebas le llamarán a ese teléfono." : null;
    }

    /** Sin mensaje que leer no se puede probar (lo mismo que pide activarla). */
    private static function sinMensaje(CobranzaCampana $c): ?string
    {
        $texto = $c->hablaLaNota() ? $c->notas : $c->audio_mensaje;
        if ($c->solo_deudores) {
            return null;   // vacío = el mensaje de cobranza de siempre, con los datos del cliente de prueba
        }
        if ($c->esCalificacion()) {
            return CalificacionAtencion::problemaDelMensaje($c->notas);
        }
        if (trim((string) $texto) === '') {
            return 'Esta campaña no tiene mensaje: edítala y escribe lo que escucha el cliente.';
        }
        if (CobranzaTtsService::tieneVariables($texto)) {
            return 'El mensaje dice el nombre o el saldo de cada cliente: solo sirve con «Solo los que deben».';
        }

        return null;
    }

    /** Las de prueba que se quedaron sin canal (la troncal ocupada todo ese rato) ya no salen. */
    private function sinCanalATiempo(): void
    {
        $viejas = CobranzaLlamada::where('prueba', true)->where('estado', 'pendiente')
            ->where('created_at', '<', now()->subMinutes(self::MINUTOS_EN_FILA))->pluck('id');
        foreach ($viejas as $id) {
            if (CobranzaLlamada::whereKey($id)->where('estado', 'pendiente')->update(['estado' => 'fallida', 'ultimo_intento_at' => now()])) {
                CobranzaLlamadaEvento::create([
                    'llamada_id'  => $id,
                    'evento'      => 'Originate',
                    'payload'     => ['success' => false, 'error' => 'No hubo un canal libre a tiempo (la troncal estaba ocupada).', 'prueba' => true],
                    'ocurrido_at' => now(),
                ]);
            }
        }
    }
}
