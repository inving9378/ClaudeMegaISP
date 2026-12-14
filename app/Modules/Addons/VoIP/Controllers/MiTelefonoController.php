<?php

namespace App\Modules\Addons\VoIP\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\IaBotConversation;
use App\Modules\Addons\VoIP\Services\IABotCustomerService;
use App\Modules\Addons\VoIP\Services\LlamadasEnVivo;
use App\Modules\Core\Clientes\Controllers\ClientInformationController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MegaVoz Fase 2 — credenciales para el mini-teléfono WebRTC del navegador.
 *
 * Sin permiso propio: cada quien pide SUS PROPIAS credenciales, nunca las de
 * otro — el user_id sale de la sesión (auth()->id()), jamás de un parámetro
 * que llegue del cliente. Es lo mismo que ya asume `ReclamadorExtensionAutomatico`:
 * un usuario tiene como mucho una extensión WebRTC propia.
 */
class MiTelefonoController extends Controller
{
    public function credenciales(): JsonResponse
    {
        $extension = Extension::where('user_id', auth()->id())
            ->where('es_webrtc', true)
            ->where('activo', true)
            ->first();

        if (! $extension) {
            return response()->json(['tiene_telefono' => false]);
        }

        return response()->json([
            'tiene_telefono' => true,
            'numero'         => $extension->numero,
            'nombre'         => $extension->nombre,
            'secret'         => $extension->secret_plain,
            'wss_url'        => 'wss://' . request()->getHttpHost() . '/ws',
            // El dominio de identidad SIP no tiene que ser real ni resolver:
            // solo identifica al endpoint, la ruta real la decide el transporte.
            'realm'          => request()->getHost(),
            // Servidor TURN (25-sep-2026, ver config/voip.php 'turn') — la
            // contraseña viaja por AQUÍ (nunca hardcodeada en el .vue) para
            // no violar la convención de secretos-solo-en-.env. Null si aún
            // no está configurado (turn_username vacío) — el frontend debe
            // tolerar no traer TURN, cae solo al STUN público.
            'turn_url'        => config('voip.turn.url'),
            'turn_username'   => config('voip.turn.username'),
            'turn_credential' => config('voip.turn.credential'),
            // Al colgar una llamada contestada con un cliente, el teléfono lleva a
            // Tickets para que la registre (y ofrece dar de alta al que no es cliente).
            'ticket_al_colgar' => $this->atiendeClientes(),
        ]);
    }

    /**
     * Quién registra un ticket al colgar: Mostrador, su supervisor y cualquiera cuya
     * extensión esté en un grupo de timbrado o cola (son los que contestan a clientes).
     */
    private function atiendeClientes(): bool
    {
        $user = auth()->user();
        if ($user->hasAnyRole(['Mostrador', 'SUPERVISOR_MOSTRADOR'])) {
            return true;
        }

        return \Illuminate\Support\Facades\DB::table('voip_grupo_extension as ge')
            ->join('voip_extensiones as e', 'e.id', '=', 'ge.extension_id')
            ->where('e.user_id', $user->id)
            ->exists();
    }

    /**
     * ¿Hay alguien registrado ahí ahora mismo? Mismo mecanismo (ARI) que ya
     * usa ExtensionController::verificar(), pero sin permiso voip.* — cualquier
     * usuario autenticado con teléfono propio puede consultar disponibilidad
     * de un destino antes de marcar (no expone nada sensible, solo en línea/no).
     */
    public function disponibilidad(string $numero): JsonResponse
    {
        // 11-dic (auditoría de llamadas): solo quien tiene teléfono, y solo números. Antes cualquier
        // cuenta podía preguntar por cualquier nombre de Asterisk (troncales incluidas) y ver si estaba
        // en línea.
        if (! self::tieneTelefono()) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        if (! preg_match('/^\d{1,20}$/', $numero)) {
            return response()->json(['disponible' => false, 'estado' => 'invalido']);
        }

        $host = config('voip.ari_host');
        $port = config('voip.ari_port', 8088);
        $user = config('voip.ari_user');
        $pass = config('voip.ari_pass');

        try {
            $resp = Http::withBasicAuth($user, $pass)
                ->timeout(3)
                ->get("http://{$host}:{$port}/ari/endpoints/PJSIP/{$numero}");

            if ($resp->status() === 404) {
                return response()->json(['disponible' => false, 'estado' => 'no_existe']);
            }

            $body   = $resp->json();
            $estado = $body['state'] ?? 'unknown';

            return response()->json([
                'disponible' => $resp->successful() && $estado === 'online',
                'estado'     => $estado,
            ]);
        } catch (\Throwable $e) {
            // Fallo del propio chequeo (ARI caído, timeout) — no bloquea marcar,
            // solo no se puede confirmar disponibilidad de antemano.
            return response()->json(['disponible' => null, 'estado' => 'sin_datos']);
        }
    }

    /**
     * MegaVoz Fase 4 — ventana emergente al contestar/marcar: identifica al
     * cliente por CallerID y trae saldo + servicio + tickets abiertos.
     *
     * Reusa `IABotCustomerService` (ya existía en el módulo, sin consumidor
     * todavía — servía de base para el bot de IA de Fase 6) para el match de
     * teléfono y el servicio activo, y `ClientInformationController` (el
     * mismo que usa la ficha del cliente) para saldo y tickets — nada de
     * queries nuevas paralelas a las que ya existen.
     *
     * Sin permiso `voip.*` propio, mismo criterio que `disponibilidad()`: solo
     * llega aquí un usuario con teléfono asignado (staff ya vetado por
     * `ReclamadorExtensionAutomatico`), y es exactamente el caso de uso
     * — "quién me está llamando ahora".
     */
    private static function tieneTelefono(): bool
    {
        return Extension::where('user_id', auth()->id())->where('activo', true)->exists();
    }

    /** Con este permiso se ve la ficha de cualquier número, como en Clientes. */
    public const PERMISO_CLIENTES = 'client_view_client';

    public function ficha(string $numero): JsonResponse
    {
        // 11-dic (auditoría): el comentario de arriba lo daba por hecho, pero no se revisaba —
        // cualquier cuenta del personal, con o sin teléfono, sacaba nombre, correo, saldo y
        // tickets de un cliente con solo su número.
        if (! self::tieneTelefono()) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        if (! preg_match('/^[+0-9 ()\-]{3,20}$/', $numero)) {
            return response()->json(['found' => false]);
        }
        // Ningún cliente tiene un número de menos de 10 dígitos (IABotCustomerService): sin preguntar nada.
        if (strlen(preg_replace('/\D/', '', $numero)) < 10) {
            return response()->json(['found' => false]);
        }

        // 12-dic (auditoría): tener teléfono no basta. Quien no ve clientes en el sistema solo recibe la
        // ficha del número con el que está en una llamada ahora mismo, en su propio teléfono. La llamada se
        // busca para todos: de ella sale si la asistente verificó al titular (verificacion()).
        $extensiones = Extension::where('user_id', auth()->id())->where('activo', true)->pluck('numero')->map(fn ($n) => (string) $n)->all();
        $vivas = app(LlamadasEnVivo::class);
        // Revisión 2: a quien ya ve clientes la central solo le da el sello de la asistente; no espera más que eso.
        $veClientes = auth()->user()->can(self::PERMISO_CLIENTES);
        $espera = $veClientes ? self::ESPERA_SOLO_SELLO : null;
        $llamada = $vivas->llamadaDe($extensiones, $numero, $espera);
        if (! $veClientes) {
            $enLlamada = $llamada === null ? null : $llamada !== false;
            if ($enLlamada !== true) {
                Log::info('VoIP Mi teléfono: ficha negada al usuario #' . auth()->id() . ($enLlamada === null ? ' (no se pudo preguntar a la central)' : ' (no está en llamada con ese número)'));

                return response()->json(['found' => false, 'message' => $enLlamada === null
                    ? 'No se pudo revisar tu llamada en la central. Para ver la ficha sin estar en llamada necesitas el permiso de ver clientes.'
                    : 'Solo puedes ver la ficha del número con el que estás en una llamada.'], 403);
            }
        }

        $identidad = app(IABotCustomerService::class)->identifyCustomer($numero);

        if (! $identidad['found']) {
            return response()->json(['found' => false]);
        }

        $clienteId = $identidad['id'];
        // Quién vio la ficha de quién (11-dic, auditoría): son datos del cliente y basta un número.
        Log::info('VoIP Mi teléfono: ficha del cliente #' . $clienteId . ' consultada por el usuario #' . auth()->id());
        $clientInfo = app(ClientInformationController::class);
        $balance = $clientInfo->getClientWithBalance($clienteId);
        $tickets = $clientInfo->getClientTicketsOpen($clienteId);

        return response()->json([
            'found'           => true,
            'id'              => $clienteId,
            'name'            => $identidad['name'],
            'email'           => $identidad['email'],
            'balance'         => $balance['balance'],
            'active_services' => $identidad['active_services'],
            'tickets_open'    => $tickets['open'],
            'verificacion'    => self::verificacion(
                is_array($llamada) ? $vivas->variable($llamada['externo'], self::VARIABLE_ASISTENTE, $espera) : null,
                (int) $clienteId
            ),
        ]);
    }

    /** La variable que el plan de marcado deja en el canal del cliente con el id de su llamada con la asistente. */
    public const VARIABLE_ASISTENTE = 'BOT_UUID';
    /** Segundos que espera a la central, por pregunta, quien ya ve clientes (solo le falta el sello). */
    public const ESPERA_SOLO_SELLO = 1.5;

    /**
     * ¿La asistente confirmó que quien llama es el titular? (12-dic, auditoría). El número se puede
     * falsificar: la ventana lo dice antes de que alguien dé datos de la cuenta.
     *  - 'verificado': en ESTA llamada habló con la asistente y dijo el nombre del titular de esta ficha.
     *  - 'no_verificado': en esta llamada habló con la asistente y no lo dijo (o ella no lo trató como esta ficha).
     *  - 'sin_asistente': esta llamada no pasó por la asistente, la hace el personal o no se pudo saber.
     * Revisión del 12-dic: antes se tomaba la última llamada de ese número con la asistente en 30 minutos;
     * una llamada nueva que no pasó por ella (piloto, horario, líneas llenas, servicio caído) mostraba el
     * «Verificado» de la anterior. Ahora se usa el id que el plan de marcado deja en el canal del cliente
     * (BOT_UUID) de la llamada que está sonando o hablando en el teléfono de esta persona.
     */
    public static function verificacion(?string $llamadaAsistente, int $clienteId): string
    {
        if ($llamadaAsistente === null || $llamadaAsistente === '') {
            return 'sin_asistente';
        }

        // Revisión 2: el plan deja el id con guiones (8-4-4-4-12) y la asistente lo guarda como llega por
        // AudioSocket, en hexadecimal sin guiones (AudioSocketServer::leerUuid). Comparados tal cual nunca
        // coincidían y el «Verificado» no salía nunca.
        $callId = strtolower(str_replace('-', '', $llamadaAsistente));
        if (! preg_match('/^[0-9a-f]{32}$/D', $callId)) {
            return 'sin_asistente';
        }

        try {
            $conversacion = IaBotConversation::where('call_id', $callId)->first(['customer_id', 'titular_verificado']);
        } catch (\Throwable $e) {
            Log::warning('VoIP Mi teléfono: no se pudo revisar la verificación de la asistente (' . get_class($e) . ').');
            return 'sin_asistente';
        }

        // Con BOT_UUID pero sin fila: la asistente la declinó (piloto, horario, líneas) y no habló con nadie.
        if (! $conversacion) {
            return 'sin_asistente';
        }

        return $conversacion->titular_verificado === true && (int) $conversacion->customer_id === $clienteId
            ? 'verificado'
            : 'no_verificado';
    }
}
