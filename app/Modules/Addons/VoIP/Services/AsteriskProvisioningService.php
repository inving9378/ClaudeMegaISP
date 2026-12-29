<?php

namespace App\Modules\Addons\VoIP\Services;

use App\Modules\Core\Voice\FallaBaseAsterisk;
use App\Modules\Core\Voice\TextoAsterisk;
use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;

/**
 * Gestiona la provisión de troncales y extensiones PJSIP.
 *
 * Endpoints / auths / aors → ps_* en DB realtime (sin reload).
 * Registraciones salientes → archivo estático incluido en pjsip.conf + recarga SOLO del
 * módulo de registraciones (res_pjsip_outbound_registration.so).
 *
 * 2026-12-03: antes se recargaba res_pjsip.so completo. Con la central bajo un ataque SIP
 * esa recarga tardó 9 minutos en dev y, mientras, Asterisk rechazó todas las demás («A
 * reload is in progress»); el código lo daba por hecho y la troncal nueva nunca se
 * cargaba. La de registraciones solo toca eso: quitar una tardó 0.03 s con el ataque encima;
 * dar de alta una, ~2 min (Asterisk espera su primer envío al proveedor). Si Asterisk está
 * ocupado o no contesta a tiempo, la recarga queda pendiente y `voip:aplicar-pendientes` la
 * reintenta cada minuto; la pantalla muestra «Cargando en Asterisk…» mientras tanto.
 */
class AsteriskProvisioningService
{
    /**
     * Cómo reconoce Asterisk una llamada que entra por una troncal (11-dic, auditoría de llamadas):
     * solo por la IP del proveedor (ps_endpoint_id_ips). Antes también por el usuario del From, y
     * las troncales no piden contraseña de entrada: bastaba «From: trunk_2» desde cualquier IP.
     */
    public const IDENTIFICAR_POR = 'ip';

    /** Transporte para teléfonos de fuera de la oficina (pjsip.conf.tpl, config voip.asterisk.bind_externo). */
    public const TRANSPORTE_EXTERNO = 'transport-externo';

    private string $regFile;

    public function __construct()
    {
        // #9990718 §6 — ver DialplanGeneratorService: fuera del árbol web.
        $this->regFile = rtrim(config('requisitos-voip.asterisk.generados_dir', '/etc/asterisk/megaisp.d'), '/')
            . '/megaisp_registrations.conf';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // TRONCALES
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Recargas que Asterisk no aceptó (ocupado) y que se reintentan: `voip:aplicar-pendientes`
     * cada minuto y la pantalla de Troncales al revisar el estado. El valor es cuándo quedó
     * pendiente por primera vez (los reintentos no lo mueven).
     */
    public const PENDIENTE_REGISTRACIONES = 'voip.recarga_pendiente.registraciones';
    public const PENDIENTE_PLAN           = 'voip.recarga_pendiente.plan';
    public const PENDIENTE_COLAS          = 'voip.recarga_pendiente.colas';

    /** Cuánto se muestra «Cargando en Asterisk…» mientras se reintenta; después, cuánto lleva. */
    public const MINUTOS_CARGANDO = 10;

    /** Un reintento por minuto entre todos (la pantalla pregunta cada 5 s). */
    private const ULTIMO_REINTENTO = 'voip.recarga_pendiente.ultimo_reintento';

    /** Módulo de Asterisk que se recarga por cada marca de pendiente. */
    public const MODULOS_PENDIENTES = [
        self::PENDIENTE_REGISTRACIONES => 'res_pjsip_outbound_registration.so',
        self::PENDIENTE_PLAN           => 'pbx_config.so',
        self::PENDIENTE_COLAS          => 'app_queue.so',
    ];

    /**
     * Da de alta (o actualiza) la troncal en Asterisk y dice si ya quedó cargada.
     *
     * @return array{estado: string, mensaje: string, registracion_igual?: bool}  estado: 'ok' |
     *         'pendiente' (Asterisk ocupado: se reintenta solo) | 'error'. `registracion_igual`: el
     *         bloque de su registro ya estaba escrito así (Asterisk no se vuelve a registrar solo).
     */
    public function provisionar(Troncal $troncal): array
    {
        $id     = $troncal->endpointId();
        $authId = "{$id}_auth";

        // ── ps_aors ──────────────────────────────────────────────────────────
        $aorData = ['id' => $id, 'max_contacts' => 1];
        if ($troncal->tipo === 'ip') {
            $aorData['contact'] = "sip:{$troncal->host}:{$troncal->puerto}";
        }
        $this->upsert('ps_aors', $aorData);

        // ── ps_endpoints ──────────────────────────────────────────────────────
        $endpointData = [
            'id'           => $id,
            'transport'    => $troncal->transporte,
            'aors'         => $id,
            'context'      => $troncal->contextoEntrante(),
            'allow'        => $troncal->codecs,
            'direct_media' => 'no',
            'from_user'    => $troncal->usuario,
        ];
        if ($troncal->tipo === 'registro') {
            $endpointData['outbound_auth'] = $authId;
        }
        $this->upsert('ps_endpoints', $endpointData);

        if ($troncal->tipo === 'registro') {
            // Auth en realtime, registración en archivo estático. Una contraseña
            // ilegible (otra APP_KEY) no pisa la que ya tiene Asterisk.
            $auth = ['id' => $authId, 'auth_type' => 'userpass', 'username' => $troncal->usuario];
            if (($secreto = $troncal->secret_plain) !== null && $secreto !== '') {
                $auth['password'] = $secreto;
            } else {
                Log::warning("VoIP: la contraseña de la troncal {$troncal->nombre} no se pudo leer; se conserva la que ya tiene Asterisk.");
            }
            $this->upsert('ps_auths', $auth);
            $this->db()->table('ps_registrations')->where('id', $id)->delete();
            $recarga = $this->provisionarRegistracion($troncal);
        } else {
            // tipo=ip: limpiar restos de registro previo. Sin registración no hay nada que
            // recargar si el archivo no la tenía (endpoint, aor e identify son realtime).
            $this->db()->table('ps_auths')->where('id', $authId)->delete();
            $this->db()->table('ps_registrations')->where('id', $id)->delete();
            $recarga = $this->desprovisionarRegistracion($troncal, reload: true);
        }

        // ── ps_endpoint_id_ips + identify_by ─────────────────────────────────
        // Tanto tipo=ip como tipo=registro necesitan identificación inbound por IP.
        // Para registro: el proveedor envía INVITEs desde su IP aunque nosotros
        // seamos quienes registramos hacia ellos.
        $matchIps = $this->resolveProviderIps($troncal->host);
        $this->upsert('ps_endpoint_id_ips', [
            'id'       => $id,
            'endpoint' => $id,
            'match'    => $matchIps,
        ]);
        // identify_by: solo por IP de origen (11-dic, auditoría). Con «username» de respaldo, cualquiera en
        // internet entraba poniendo «trunk_N» en el From: la troncal no pide contraseña de entrada.
        $this->db()->table('ps_endpoints')->where('id', $id)->update(['identify_by' => self::IDENTIFICAR_POR]);

        $troncal->update(['provisionado_at' => now()->toDateTimeString()]);
        Log::info("VoIP: troncal {$troncal->nombre} ({$id}) provisionada; recarga de registraciones: {$recarga['estado']}.");

        return $recarga;
    }

    /**
     * Hace que Asterisk pruebe ya el registro de una troncal cuyo bloque quedó igual al guardarla.
     *
     * Por qué (29-dic, «al cambiar la troncal tarda demasiado en actualizarse»; medido en Asterisk 22.11):
     * recargar las registraciones no hace que Asterisk se registre de nuevo si el bloque de la troncal
     * quedó igual. La contraseña vive en ps_auths, así que con solo la contraseña nueva no enviaba nada:
     * la usaba en su siguiente intento, que es al minuto si venía de un rechazo, a la hora si estaba
     * registrada y nunca si ya se había rendido (un 403, o reintentos agotados). «Aplicar en Asterisk»
     * sobre una troncal rechazada tampoco reintentaba.
     *
     * Qué hace, según cómo la tenga Asterisk (ver empujarRegistro):
     *  - Registrada: nada, salvo que cambió su contraseña ($credencialNueva). Guardar otro dato
     *    (códecs, grupo) no la deja sin registro ni un segundo.
     *  - Registrada y con contraseña nueva: PJSIPRegister (baja y alta por la misma sesión de registro,
     *    así no se cruzan en el camino). Las llamadas en curso no se cortan.
     *  - Con su siguiente intento ya programado para enseguida (menos de 10 s): nada, sale solo.
     *  - Rechazada con el reintento todavía lejos, o sin ningún intento desde hace más de un minuto
     *    (se rindió, o se quedó atorada): se vuelve a cargar su bloque (recrearRegistracion), que no
     *    manda ninguna baja y registra un segundo después.
     *  - Con un envío que puede seguir en camino (le tocaba hace menos de 70 s): PJSIPRegister, nunca
     *    recargar el bloque.
     *  - La central no contesta cómo está: no se toca a ciegas; queda anotada y lo reintenta
     *    reanimarRegistros() (cada minuto, y al consultar el estado desde la pantalla).
     *
     * @return bool  si se le pidió algo a Asterisk
     */
    public function registrarYa(Troncal $troncal, bool $credencialNueva = false): bool
    {
        if ($troncal->tipo !== 'registro' || ! $troncal->activo) {
            return false;
        }

        try {
            // Si se le había quedado a deber el intento de una contraseña nueva, este también lo es.
            $credencialNueva = $credencialNueva || Cache::get(self::clavePorPedir($troncal->id)) === 'clave';

            $cargadas = $this->registracionesCargadas();
            if ($cargadas === null) {
                $this->dejarPorPedir($troncal, $credencialNueva);

                return false;
            }

            return $this->empujarRegistro($troncal, $cargadas["trunk_reg_{$troncal->id}"] ?? null, $credencialNueva);
        } catch (\Throwable $e) {
            // Es un empujón después de guardar: lo guardado ya quedó, esto no lo tumba.
            Log::warning("VoIP: no se pudo pedir el registro de la troncal #{$troncal->id}: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Cómo tiene Asterisk cada registración (EstadoTroncales::leerRegistraciones); null si no contestó.
     * Con tope propio: una central saturada no alarga el guardado más de un par de segundos.
     *
     * @return array<string, array{estado: string, servidor: string, vence_en: ?int, vencio_hace: ?int}>|null
     */
    private function registracionesCargadas(): ?array
    {
        try {
            $salida = (string) app(\App\Modules\Core\Voice\AmiClient::class)->conEspera(
                2,
                fn (\App\Modules\Core\Voice\AmiClient $a) => $a->comando('pjsip show registrations')
            );
        } catch (\Throwable) {
            return null;
        }

        // Sin texto no hubo respuesta (se acabó el tiempo): «no hay ninguna» también trae texto.
        return trim($salida) === '' ? null : EstadoTroncales::leerRegistraciones($salida);
    }

    /**
     * Un reintento que sale en menos de estos segundos se deja salir solo: recargar su bloque no debe
     * coincidir con el envío (la consulta y la primera recarga tardan milisegundos, pero no tienen por
     * qué). La pantalla revisa el estado hasta 12 s después de guardar, así que lo alcanza a ver.
     */
    private const MARGEN_REINTENTO = 10;

    /**
     * Un «hace» de la consola mayor que esto no es un tiempo: Asterisk acaba de crear el registro y
     * todavía no programa su primer intento (su hora vale 0 y la consola imprime «exp. 17…s ago»).
     */
    private const AGO_SIN_PROGRAMAR = 1000000000;

    /**
     * Lo que toca hacer con el registro de una troncal cuyo bloque no cambió, sabiendo cómo la tiene
     * Asterisk.
     *
     * La regla de fondo (medida el 29-dic con un proveedor que tarda 3 s en cada respuesta): el bloque
     * solo se recarga cuando es seguro que la troncal no tiene ningún envío en camino. Si lo tiene y
     * el proveedor termina aceptándolo, el estado viejo manda su baja al destruirse, esa baja puede
     * llegar después del alta del estado nuevo, y Asterisk dice «Registered» mientras el proveedor ya
     * no tiene el contacto. PJSIPRegister en esa misma situación no hace daño: va por la misma sesión
     * de registro, que está ocupada, y se descarta.
     *
     * @param  array{estado: string, vence_en: ?int, vencio_hace: ?int}|null  $reg  cómo la tiene Asterisk
     */
    private function empujarRegistro(Troncal $troncal, ?array $reg, bool $credencialNueva): bool
    {
        Cache::forget(self::clavePorPedir($troncal->id));   // ya se sabe cómo está

        if ($reg === null) {
            // Asterisk todavía no la tiene (su recarga sigue pendiente): al cargarla la registra él solo.
            return false;
        }
        if ($reg['estado'] === 'Registered') {
            return $credencialNueva && $this->pedirRegistro($troncal, 'clave');
        }

        $falta = $reg['vence_en'];      // segundos para su siguiente intento; null si no tiene ninguno programado
        $hace  = $reg['vencio_hace'];   // segundos desde que le tocaba el último; null si tiene uno programado
        if ($falta !== null) {
            // Con un intento programado no hay ningún envío en camino. «Unregistered»: recién cargada,
            // sale en un segundo. «Rejected»: es su reintento del minuto; si está por salir, o la central
            // está ocupada (volver a cargar un registro ahí tarda más que esperarlo), se deja salir solo:
            // ya va con la contraseña nueva.
            if ($reg['estado'] === 'Unregistered' || $falta < self::MARGEN_REINTENTO || Cache::has(self::PENDIENTE_REGISTRACIONES)) {
                return false;
            }

            return $this->recrearRegistracion($troncal);
        }
        if ($hace === null || $hace >= self::AGO_SIN_PROGRAMAR) {
            return false;   // recién creada y aún sin programar: su primer intento sale solo
        }
        if ($hace < self::SEGUNDOS_REGISTRO_ATORADO) {
            // Le tocaba hace poco: o ya se rindió (un 403) o el envío sigue esperando respuesta.
            return $this->pedirRegistro($troncal, 'estado');
        }

        // Más de un minuto sin intento: no hay nada en camino. Se rindió, o se quedó atorada.
        return $this->recrearRegistracion($troncal);
    }

    /**
     * PJSIPRegister: Asterisk da de baja el registro y lo vuelve a pedir un segundo después, todo por
     * la misma sesión de registro. Si el proveedor tarda más de ese segundo en contestar la baja,
     * Asterisk pierde el registro nuevo y no lo reintenta: de eso se ocupa reanimarRegistros().
     *
     * @param  string  $siNoSePuede  qué queda anotado si no se pudo hablar con la central
     */
    private function pedirRegistro(Troncal $troncal, string $siNoSePuede): bool
    {
        $registro = "trunk_reg_{$troncal->id}";
        // Si esto la deja sin intento (proveedor lento), la red la recarga a los 70 s aunque la haya
        // reanimado hace menos de 10 minutos: lo que la dejó así fue este cambio, no un ciclo.
        Cache::forget(self::claveReanimada($troncal->id));
        try {
            $crudo = (string) app(\App\Modules\Core\Voice\AmiClient::class)->conEspera(
                2,
                fn (\App\Modules\Core\Voice\AmiClient $a) => $a->send('PJSIPRegister', ['Registration' => $registro])
            );
        } catch (\Throwable $e) {
            // No se llegó a mandar: queda a deber.
            Log::warning("VoIP: no se pudo pedir el registro inmediato de {$registro}: {$e->getMessage()}");
            $this->dejarPorPedir($troncal, $siNoSePuede === 'clave');

            return false;
        }

        // Asterisk contesta «Success» también cuando no pudo encolar la orden: lo que cuenta es el mensaje.
        // Sin respuesta a tiempo no se anota para después: la orden ya salió y repetirla sería otra baja.
        if (! str_contains($crudo, 'Reregistration sent')) {
            $mensaje = preg_match('/Message: (.*)/', $crudo, $m) ? trim($m[1]) : 'sin respuesta';
            Log::warning("VoIP: Asterisk no aceptó el registro inmediato de {$registro}: {$mensaje}");

            return false;
        }

        return true;
    }

    /**
     * Quita el bloque de la troncal, recarga, lo vuelve a poner y recarga: Asterisk tira el estado
     * viejo y crea uno nuevo, que registra un segundo después (max_random_initial_delay=1).
     *
     * Solo para una troncal que no está registrada ni tiene un envío en camino (lo decide
     * empujarRegistro): ahí Asterisk destruye el estado sin mandarle nada al proveedor. Por eso no
     * puede pasar lo de PJSIPRegister con un proveedor lento. Medido el 29-dic con uno que contestaba
     * la baja 3 s tarde: pedirlo otra vez no lo recuperó nunca; recargar el bloque lo registró en
     * 1.0 s, sin ninguna baja.
     *
     * La troncal se relee de la base antes de quitar el bloque y otra vez antes de ponerlo: la red de
     * seguridad la leyó hace un momento y alguien pudo guardarla, apagarla o eliminarla entretanto.
     */
    private function recrearRegistracion(Troncal $troncal): bool
    {
        $actual = $this->vigente($troncal);
        if ($actual === null) {
            return false;
        }

        $regId = "trunk_reg_{$actual->id}";
        try {
            $bloque = static::bloqueRegistracion($actual);
        } catch (\InvalidArgumentException) {
            return false;   // con datos que no dan un bloque válido no se quita el que hay
        }

        $escrito = is_file($this->regFile) ? self::lineasDeSeccion((string) file_get_contents($this->regFile), $regId) : null;
        if ($escrito !== self::lineasDeSeccion($bloque, $regId)) {
            // El archivo no tiene su bloque de hoy: lo escribió una versión anterior del sistema, le
            // acaban de cambiar el servidor, o se quedó a medias. Escribirlo ya es cargarla de nuevo:
            // Asterisk ve un bloque distinto y la registra él solo.
            return $this->provisionarRegistracion($actual)['estado'] !== 'error';
        }
        if (Cache::has(self::PENDIENTE_REGISTRACIONES)) {
            // La central está ocupada con otra recarga: no soltaría el estado viejo. Se deja para después.
            $this->dejarPorPedir($actual, false);

            return false;
        }

        $poner = null;
        try {
            $quitar = $this->desprovisionarRegistracion($actual, reload: true);
        } finally {
            // El bloque vuelve SIEMPRE al archivo, pase lo que pase con la primera recarga; salvo que
            // entretanto la hayan apagado o eliminado: de esa se encarga quien lo hizo. Si la base no
            // deja releerla, vuelve con lo que se tenía: un bloque de más se corrige al guardar; uno de
            // menos deja a la troncal sin registro.
            try {
                $actual = $this->vigente($actual);
            } catch (\Throwable $e) {
                Log::warning("VoIP: no se pudo releer la troncal #{$actual->id} al reponer su registro: {$e->getMessage()}");
            }
            if ($actual !== null) {
                $poner = $this->provisionarRegistracion($actual);
            }
        }
        if ($actual === null || $poner === null) {
            return false;
        }

        if ($quitar['estado'] !== 'ok') {
            // Asterisk no soltó el estado viejo (ocupado, o todavía aplicando): se reintenta después.
            $this->dejarPorPedir($actual, false);

            return false;
        }

        return $poner['estado'] !== 'error';
    }

    /** La troncal como está ahora en la base; null si ya no existe, está apagada o dejó de ser de registro. */
    private function vigente(Troncal $troncal): ?Troncal
    {
        $actual = $troncal->exists ? $troncal->fresh() : $troncal;

        return $actual !== null && $actual->activo && $actual->tipo === 'registro' ? $actual : null;
    }

    private static function claveReanimada(int $id): string
    {
        return "voip.registros.reanimada.{$id}";
    }

    private static function clavePorPedir(int $id): string
    {
        return "voip.registros.por_pedir.{$id}";
    }

    /** Anota que a esta troncal se le quedó a deber el intento de registro (15 minutos como mucho). */
    private function dejarPorPedir(Troncal $troncal, bool $credencialNueva): void
    {
        $clave = self::clavePorPedir($troncal->id);
        Cache::put($clave, ($credencialNueva || Cache::get($clave) === 'clave') ? 'clave' : 'estado', 900);
    }

    /**
     * Segundos sin intento programado a partir de los cuales se da por hecho que la troncal no tiene
     * ningún envío en camino. Un intento sin respuesta dura 32 s por cada dirección del proveedor
     * (o por cada mitad de un registro con contraseña): 70 s cubre dos.
     */
    public const SEGUNDOS_REGISTRO_ATORADO = 70;

    /** Minutos que se deja en paz a una troncal después de reanimarla (que no se vuelva un ciclo). */
    public const MINUTOS_ENTRE_REANIMACIONES = 10;

    private const ULTIMA_REANIMACION = 'voip.registros.ultima_reanimacion';

    /**
     * Red de seguridad de los registros de las troncales encendidas. Dos casos:
     *
     *  1. Asterisk la dejó «Unregistered» y sin ningún intento programado (la muestra «exp. Ns ago»).
     *     Pasa cuando llega la hora de un registro y el envío anterior de esa troncal sigue esperando
     *     respuesta: descarta el nuevo y no lo reprograma (medido el 29-dic: 75 s después seguía sin
     *     registro y sin intentarlo). Se vuelve a cargar su bloque, una vez cada 10 minutos como mucho.
     *  2. Al guardarla se le quedó a deber el intento porque la central no contestó (registrarYa).
     *
     * A una troncal «Rechazada» no la toca por su cuenta (esa tiene su propio reintento, o la decisión
     * de no reintentar): solo si al guardarla se le quedó a deber el intento.
     * Si la central no contesta no hace nada: no hay forma de saber cómo están.
     *
     * @return list<int>  ids de las troncales a las que se les hizo algo
     */
    public function reanimarRegistros(): array
    {
        $troncales = Troncal::where('activo', true)->where('tipo', 'registro')->get();
        if ($troncales->isEmpty()) {
            return [];   // sin troncales con registro no se le pregunta nada a la central
        }

        $cargadas = $this->registracionesCargadas();
        if ($cargadas === null) {
            return [];
        }

        $hechas = [];
        foreach ($troncales as $troncal) {
            $reg      = $cargadas["trunk_reg_{$troncal->id}"] ?? null;
            $porPedir = Cache::get(self::clavePorPedir($troncal->id));

            if ($porPedir !== null) {
                if ($this->empujarRegistro($troncal, $reg, $porPedir === 'clave')) {
                    $hechas[] = $troncal->id;
                }
                continue;
            }

            $atorada = $reg !== null && $reg['estado'] === 'Unregistered'
                && ($reg['vencio_hace'] ?? 0) >= self::SEGUNDOS_REGISTRO_ATORADO
                && $reg['vencio_hace'] < self::AGO_SIN_PROGRAMAR;
            if (! $atorada || ! Cache::add(self::claveReanimada($troncal->id), now()->toDateTimeString(), self::MINUTOS_ENTRE_REANIMACIONES * 60)) {
                continue;
            }

            Log::warning("VoIP: el registro de la troncal #{$troncal->id} llevaba {$reg['vencio_hace']} s sin intento programado; se vuelve a cargar en Asterisk.");
            if ($this->recrearRegistracion($troncal)) {
                $hechas[] = $troncal->id;
            }
        }

        return $hechas;
    }

    /**
     * Lo llama la pantalla de Troncales cada vez que revisa el estado (como aplicarPendientesSiToca):
     * así la red de seguridad funciona aunque el servidor no corra el programador de Laravel. Una vez
     * cada medio minuto como mucho. Nunca truena: es un extra de la consulta.
     */
    public function reanimarRegistrosSiToca(): void
    {
        if (! Cache::add(self::ULTIMA_REANIMACION, now()->toDateTimeString(), 30)) {
            return;
        }

        try {
            $this->reanimarRegistros();
        } catch (\Throwable $e) {
            Log::warning('VoIP: no se pudo revisar si algún registro quedó atorado: ' . $e->getMessage());
        }
    }

    /** @return array{estado: string, mensaje: string} */
    public function desprovisionar(Troncal $troncal): array
    {
        $id     = $troncal->endpointId();
        $authId = "{$id}_auth";

        foreach (['ps_registrations', 'ps_endpoint_id_ips', 'ps_endpoints', 'ps_aors'] as $table) {
            $this->db()->table($table)->where('id', $id)->delete();
        }
        $this->db()->table('ps_auths')->where('id', $authId)->delete();
        $recarga = $this->desprovisionarRegistracion($troncal, reload: true);

        $troncal->update(['provisionado_at' => null]);
        Log::info("VoIP: troncal {$troncal->nombre} ({$id}) desprovisionada.");

        return $recarga;
    }

    /**
     * Endpoints con un teléfono registrado ahora mismo (contacto vigente en ps_contacts),
     * y qué equipo es. Lo usan Extensiones, Grupos y el Diagnóstico para decir quién está conectado.
     *
     * La lista va en texto, igual que el número de la extensión: PHP vuelve entero una llave como
     * «1001», y Grupos y el Diagnóstico comparan estricto (18-dic: los pintaba sin teléfono).
     *
     * @return array{0: list<string>, 1: array<string, ?string>}  [endpoints, user_agent por endpoint]
     */
    public function conexiones(): array
    {
        $contactos = $this->db()->table('ps_contacts')
            ->where('expiration_time', '>', time())
            ->get(['id', 'endpoint', 'user_agent']);

        // 24-dic: un registro vigente no es un teléfono que contesta. Si a un teléfono se le cae la red en
        // silencio (equipo suspendido, cambio de wifi), su registro sigue «vigente» hasta que vence —10
        // minutos en el teléfono web— y aquí salía «Conectada» mientras a la persona no le sonaba nada.
        // Asterisk le pregunta a cada teléfono cada minuto y sabe cuáles no responden: esos no cuentan.
        // Se descarta el contacto, no la extensión: el teléfono que se vuelve a conectar trae un contacto
        // nuevo y sale «Conectada» al momento, aunque el anterior siga anotado como mudo.
        if ($contactos->isNotEmpty() && ($mudos = $this->sinRespuesta()) !== []) {
            $contactos = $contactos->reject(fn ($c) => isset($mudos[self::huellaContacto((string) $c->endpoint, (string) $c->id)]));
        }

        $porEndpoint = $contactos->keyBy(fn ($c) => explode('/', (string) $c->endpoint)[0]);

        return [array_map('strval', $porEndpoint->keys()->all()), $porEndpoint->map(fn ($c) => $c->user_agent)->all()];
    }

    /** Lo que se guarda de sinRespuesta() entre consultas (ver ahí). */
    public const CACHE_SIN_RESPUESTA = 'voip:contactos-sin-respuesta';

    /**
     * «extensión/huella» de un contacto, como lo nombra la consola de Asterisk: la huella son los 10 primeros
     * caracteres de lo que sigue a la arroba en su id (`2001^3B@1fe5625200…`).
     */
    private static function huellaContacto(string $endpoint, string $id): string
    {
        $arroba = strrpos($id, '@');

        return explode('/', $endpoint)[0] . '/' . ($arroba === false ? '' : substr($id, $arroba + 1, 10));
    }

    /**
     * Contactos registrados que no le responden a Asterisk («Unavail» en «pjsip show contacts»): a esos ni
     * siquiera les manda la llamada. Solo cuenta el «no responde» dicho por Asterisk: un contacto recién
     * creado, sin revisar o que Asterisk no lista se queda como conectado, y si la consola no contesta no se
     * descarta a nadie (se queda la lista por registro, como antes).
     *
     * Extensiones y Grupos de timbrado consultan cada 10 s desde cada pantalla abierta: la respuesta se guarda
     * 5 s para que todas compartan una sola pregunta a la consola. Si la consola no contesta, medio minuto sin
     * insistir: cada intento puede tardar segundos (dejaría lentas esas pantallas) y anotaría un aviso por
     * consulta en el registro.
     *
     * @return array<string, true> «extensión/huella» de cada contacto que no responde
     */
    private function sinRespuesta(): array
    {
        $guardado = Cache::get(self::CACHE_SIN_RESPUESTA);
        if (is_array($guardado)) {
            return $guardado;
        }

        try {
            $salida = app(\App\Modules\Core\Voice\AmiClient::class)->comando('pjsip show contacts');
        } catch (\Throwable $e) {
            Log::warning("VoIP: no se pudo preguntar a Asterisk qué teléfonos responden — {$e->getMessage()}");
            Cache::put(self::CACHE_SIN_RESPUESTA, [], 30);

            return [];
        }

        $mudos = [];
        foreach (preg_split('/\r?\n/', $salida) as $linea) {
            // «  Contact:  2001/sip:abc@192.0.2.10:5060;transport=ws   1fe5625200 Unavail   nan»
            if (preg_match('/^\s*Contact:\s+([^\/\s<]+)\/\S+\s+(\S+)\s+(\S+)/', $linea, $m) && $m[3] === 'Unavail') {
                $mudos["{$m[1]}/{$m[2]}"] = true;
            }
        }
        Cache::put(self::CACHE_SIN_RESPUESTA, $mudos, 5);

        return $mudos;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ARCHIVO DE REGISTRACIONES ESTÁTICAS
    // ─────────────────────────────────────────────────────────────────────────

    /** @return array{estado: string, mensaje: string} */
    public function provisionarRegistracion(Troncal $troncal): array
    {
        try {
            $block = static::bloqueRegistracion($troncal);
        } catch (\InvalidArgumentException $e) {
            Log::warning("VoIP: no se escribe la registración de la troncal {$troncal->id}: {$e->getMessage()}");

            return ['estado' => 'error', 'mensaje' => $e->getMessage()];
        }

        // Si el archivo ya tenía este bloque tal cual, la recarga no le cambia nada a Asterisk y no se
        // vuelve a registrar por su cuenta (ver registrarYa). Si es nuevo o cambió, sí: lo hace él solo.
        $regId = "trunk_reg_{$troncal->id}";
        $igual = is_file($this->regFile)
            && self::lineasDeSeccion((string) file_get_contents($this->regFile), $regId) === self::lineasDeSeccion($block, $regId);
        $this->mergeBlock($regId, $block);
        if (! $igual) {
            Cache::forget(self::clavePorPedir($troncal->id));   // Asterisk la registra él solo: ya no se le debe nada
        }

        return $this->recargarRegistraciones() + ['registracion_igual' => $igual];
    }

    /**
     * Las líneas de una sección que Asterisk lee (sin comentarios ni renglones en blanco); null si no está.
     * El comentario de arriba del bloque lleva el nombre de la troncal: cambiarlo no cambia la registración.
     *
     * @return list<string>|null
     */
    public static function lineasDeSeccion(string $contenido, string $sectionId): ?array
    {
        $lineas = null;
        foreach (explode("\n", $contenido) as $linea) {
            $linea = trim($linea);
            if ($lineas === null) {
                if ($linea === "[{$sectionId}]") {
                    $lineas = [];
                }
                continue;
            }
            if (str_starts_with($linea, '[')) {
                break;   // empieza otra sección
            }
            if ($linea !== '' && ! str_starts_with($linea, ';')) {
                $lineas[] = $linea;
            }
        }

        return $lineas;
    }

    /**
     * Bloque de la troncal en megaisp_registrations.conf. Ese archivo lo lee PJSIP tal cual: un
     * salto de línea en el nombre, el servidor o el usuario agregaba secciones propias (p. ej. un
     * endpoint sin contraseña). Servidor y usuario se validan; nombre y proveedor van limpios.
     *
     * @throws \InvalidArgumentException  servidor o usuario que no se pueden escribir
     */
    public static function bloqueRegistracion(Troncal $troncal): string
    {
        if (! TextoAsterisk::hostValido($troncal->host)) {
            throw new \InvalidArgumentException('El servidor de la troncal no es un nombre ni una IP válidos.');
        }
        if (! TextoAsterisk::usuarioValido($troncal->usuario)) {
            throw new \InvalidArgumentException('El usuario de la troncal tiene caracteres que no se pueden usar.');
        }

        $regId     = "trunk_reg_{$troncal->id}";
        $authId    = $troncal->endpointId() . '_auth';
        $nombre    = TextoAsterisk::dato($troncal->nombre);
        $proveedor = TextoAsterisk::dato($troncal->proveedor);

        return implode("\n", [
            "; ── {$nombre}" . ($proveedor !== '' ? " ({$proveedor})" : '') . " ──",
            "[{$regId}]",
            "type=registration",
            "transport=transport-udp",
            "outbound_auth={$authId}",
            "server_uri=sip:{$troncal->host}",
            "client_uri=sip:{$troncal->usuario}@{$troncal->host}",
            "retry_interval=60",
            "expiration=3600",
            "auth_rejection_permanent=no",
            // Asterisk espera al azar hasta 10 s antes del primer registro de una troncal nueva o
            // cambiada (para no mandar cientos a la vez al arrancar). Con un puñado de troncales no
            // hace falta: con 1 se registra un segundo después de guardar (medido el 29-dic).
            "max_random_initial_delay=1",
        ]);
    }

    /** @return array{estado: string, mensaje: string} */
    public function desprovisionarRegistracion(Troncal $troncal, bool $reload = false): array
    {
        $regId = "trunk_reg_{$troncal->id}";
        $habia = $this->blockExists($regId);
        $this->removeBlock($regId);
        Cache::forget(self::clavePorPedir($troncal->id));   // sin registro no hay intento que deberle

        // Si el archivo no la tenía, Asterisk tampoco: no hay nada que recargar.
        return ($reload && $habia)
            ? $this->recargarRegistraciones()
            : ['estado' => 'ok', 'mensaje' => 'sin cambios en las registraciones'];
    }

    /**
     * Hace que Asterisk relea las registraciones del archivo. Si está ocupado con otra
     * recarga, lo deja anotado para `voip:aplicar-pendientes` (cada minuto).
     *
     * @return array{estado: string, mensaje: string}  'ok' | 'pendiente' | 'error'
     */
    public function recargarRegistraciones(): array
    {
        return $this->recargarModulo('res_pjsip_outbound_registration.so', self::PENDIENTE_REGISTRACIONES);
    }

    /** @return array{estado: string, mensaje: string}  'ok' | 'pendiente' | 'error' */
    public function recargarModulo(string $modulo, string $clavePendiente): array
    {
        $r = app(\App\Modules\Core\Voice\AmiClient::class)->recargar($modulo);

        if ($r['estado'] === 'ok') {
            Cache::forget($clavePendiente);

            return $r;
        }

        // Ocupado o sin respuesta: se reintenta solo. Sin la marca la troncal se quedaba
        // escrita pero sin cargar hasta que algo más recargara la central.
        if (! Cache::has($clavePendiente)) {
            Cache::forever($clavePendiente, now()->toDateTimeString());
            Log::warning("VoIP: Asterisk no recargó {$modulo} ({$r['estado']}: {$r['mensaje']}); queda pendiente.");
        }

        return match ($r['estado']) {
            'aplicando' => ['estado' => 'pendiente', 'mensaje' => 'Asterisk está aplicando el cambio; con la central saturada puede tardar un par de minutos. Se revisa solo.'],
            'ocupado'   => ['estado' => 'pendiente', 'mensaje' => 'Asterisk está ocupado con otra recarga; se aplica sola en cuanto termine (se reintenta cada minuto).'],
            default     => ['estado' => 'error', 'mensaje' => "Asterisk no aceptó la recarga: {$r['mensaje']}. Se reintenta cada minuto."],
        };
    }

    /**
     * Reintenta las recargas pendientes.
     *
     * @return array<string, array{estado: string, mensaje: string}>  por módulo; [] si no había nada
     */
    public function aplicarPendientes(): array
    {
        $resultados = [];
        foreach (self::MODULOS_PENDIENTES as $clave => $modulo) {
            if (Cache::has($clave)) {
                $resultados[$modulo] = $this->recargarModulo($modulo, $clave);
            }
        }

        return $resultados;
    }

    /**
     * Lo llama la pantalla de Troncales cada vez que revisa el estado: reintenta lo pendiente
     * desde hace un minuto o más, una vez por minuto como mucho. Así nada se queda «cargando»
     * aunque el servidor no corra el programador de Laravel (en dev no corre; en prod se
     * verifica aparte). Nunca truena: es un extra de la consulta.
     */
    public function aplicarPendientesSiToca(): void
    {
        $viejas = array_filter(
            array_keys(self::MODULOS_PENDIENTES),
            fn ($clave) => ($desde = self::pendienteDesde($clave)) !== null && $desde->diffInSeconds(now()) >= 60
        );
        if ($viejas === [] || ! Cache::add(self::ULTIMO_REINTENTO, now()->toDateTimeString(), 60)) {
            return;
        }

        try {
            $this->aplicarPendientes();
        } catch (\Throwable $e) {
            Log::warning('VoIP: no se pudieron reintentar las recargas pendientes: ' . $e->getMessage());
        }
    }

    /** Desde cuándo está pendiente una recarga (null si no lo está). Una marca ilegible cuenta como de ahora. */
    public static function pendienteDesde(string $clave): ?Carbon
    {
        $valor = Cache::get($clave);
        if ($valor === null) {
            return null;
        }
        try {
            return Carbon::parse((string) $valor);
        } catch (\Throwable) {
            return now();
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // VERIFICAR ESTADO DE REGISTRO (AMI)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Estado del registro de una troncal con el proveedor (forma vieja, la usa el Diagnóstico).
     * Lo calcula EstadoTroncales con la consola de Asterisk; antes era la acción AMI
     * PJSIPShowRegistrationsOutbound, que con la central saturada no contestaba en 12 s.
     */
    public function verificarRegistro(Troncal $troncal): array
    {
        $e = app(EstadoTroncales::class)->de([$troncal])[$troncal->id];
        $status = [
            'registrada' => 'Registered', 'registrando' => 'Registering', 'rechazada' => 'Rejected',
            'sin_cargar' => 'Not provisioned', 'cargando' => 'Loading', 'por_ip' => 'n/a', 'inactiva' => 'Stopped', 'sin_central' => 'Error AMI',
        ][$e['estado']] ?? 'Unknown';

        return [
            'ok'         => $e['estado'] === 'registrada' ? true : ($e['estado'] === 'por_ip' ? null : false),
            'status'     => $status,
            'server'     => $troncal->host,
            'expires'    => $e['vence_en'],
            'last_error' => $e['estado'] === 'registrada' ? null : $e['detalle'],
            'estado'     => $e,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AMI
    // ─────────────────────────────────────────────────────────────────────────

    // ─────────────────────────────────────────────────────────────────────────
    // COLAS (MegaVoz Fase 3)
    // ─────────────────────────────────────────────────────────────────────────

    private const ESTRATEGIA_A_ASTERISK = [
        'ringall'    => 'ringall',
        'hunt'       => 'linear',
        'memoryhunt' => 'rrmemory',
    ];

    /**
     * Provisiona un grupo de timbrado con `es_cola=true` como cola real de
     * Asterisk (app_queue) — miembros en queue_members, config en queues.
     *
     * `joinempty=no` es la "regla de oro" reforzada A NIVEL DE ASTERISK: si
     * nadie está logueado en la cola, Asterisk mismo rechaza que alguien
     * entre — no depende solo del chequeo QUEUE_MEMBER() en el dialplan.
     */
    public function provisionarCola(GrupoTimbrado $grupo): void
    {
        $nombreCola = $grupo->nombreCola();

        $this->upsertBy('queues', 'name', [
            'name'           => $nombreCola,
            'strategy'       => self::ESTRATEGIA_A_ASTERISK[$grupo->estrategia] ?? 'ringall',
            'timeout'        => $grupo->ring_time ?: 20,
            'wrapuptime'     => 0,
            'ringinuse'      => 'yes',
            'joinempty'      => 'no',
            'leavewhenempty' => 'no',
        ]);

        $interfaces = $grupo->extensiones->map(fn (Extension $e) => "PJSIP/{$e->numero}")->all();

        // Quita del realtime cualquier miembro que ya no esté en el pivote.
        $this->db()->table('queue_members')
            ->where('queue_name', $nombreCola)
            ->when(! empty($interfaces), fn ($q) => $q->whereNotIn('interface', $interfaces))
            ->delete();

        foreach ($grupo->extensiones as $ext) {
            $interface = "PJSIP/{$ext->numero}";
            $this->db()->table('queue_members')
                ->updateOrInsert(
                    ['queue_name' => $nombreCola, 'interface' => $interface],
                    ['membername' => self::nombreMiembro($ext), 'state_interface' => $interface, 'penalty' => 0, 'paused' => 0]
                );
        }

        $this->reloadQueues();
        Log::info("VoIP: cola {$nombreCola} provisionada — " . count($interfaces) . ' miembro(s).');
    }

    /**
     * ¿La cola de Asterisk tiene los mismos miembros (y con su nombre) que el grupo en MegaISP? Pura.
     * Es la misma comparación que hace «Sincronizar con Asterisk».
     *
     * @param iterable<object{interface: string, membername: ?string}> $filas queue_members de esa cola
     */
    public static function colaAlDia(GrupoTimbrado $grupo, iterable $filas): bool
    {
        $filas    = collect($filas);
        $esperado = $grupo->extensiones->map(fn (Extension $e) => "PJSIP/{$e->numero}")->sort()->values()->all();
        $actual   = $filas->pluck('interface')->map(fn ($i) => (string) $i)->sort()->values()->all();
        $nombres  = $filas->pluck('membername', 'interface');

        return $esperado === $actual
            && ! $grupo->extensiones->contains(fn (Extension $e) => ($nombres["PJSIP/{$e->numero}"] ?? null) !== self::nombreMiembro($e));
    }

    /** Largo de queue_members.membername en Asterisk (VARCHAR(80)); el nombre de la extensión llega a 100. */
    public const LARGO_NOMBRE_MIEMBRO = 80;

    /**
     * El nombre de la extensión como lo guarda Asterisk en la cola (revisión del 12-dic): cortado a 80 caracteres.
     * Su base no es estricta y cortaba sola un nombre más largo; colaAlDia() comparaba con el completo, nunca
     * daba «al día» y cada hora se volvía a poner la cola y se recargaba app_queue. Se escribe y se compara así.
     */
    public static function nombreMiembro(Extension $ext): string
    {
        // Revisión 4 (14-dic): limpio (TextoAsterisk::dato). Asterisk lo escribe como el agente del queue_log
        // (campos separados por «|»): «Ventas | Turno A» partía la línea y los KPIs de las colas contaban mal, y
        // un salto de línea agregaba líneas falsas al queue_log y a los eventos de AMI.
        return mb_substr(TextoAsterisk::dato($ext->nombre), 0, self::LARGO_NOMBRE_MIEMBRO, 'UTF-8');
    }

    /**
     * Cada grupo activo que es cola, con los miembros de MegaISP en Asterisk (12-dic, decisión de Irving:
     * MegaISP manda). Antes solo se ponían al guardar el grupo, al borrar una extensión o al sincronizar
     * a mano, y en dev la cola llegó a tener miembros que ya no existían y le faltaban los de ahora. Lo
     * corre `voip:reconciliar-estados` cada hora. Solo toca (y recarga) las colas que no están al día.
     *
     * @return array{revisadas: int, corregidas: list<string>, fallas: list<string>}
     */
    public function reconciliarColas(bool $aplicar = true): array
    {
        $grupos = GrupoTimbrado::with('extensiones')->where('activo', true)->where('es_cola', true)->orderBy('id')->get();
        $r = ['revisadas' => $grupos->count(), 'corregidas' => [], 'fallas' => []];
        if ($grupos->isEmpty()) {
            return $r;
        }

        $miembros = $this->db()->table('queue_members')
            ->whereIn('queue_name', $grupos->map(fn (GrupoTimbrado $g) => $g->nombreCola())->all())
            ->get(['queue_name', 'interface', 'membername'])
            ->groupBy('queue_name');

        foreach ($grupos as $g) {
            if (self::colaAlDia($g, $miembros[$g->nombreCola()] ?? [])) {
                continue;
            }
            if (! $aplicar) {
                $r['corregidas'][] = $g->nombre;
                continue;
            }
            try {
                $this->provisionarCola($g);
                $r['corregidas'][] = $g->nombre;
            } catch (\Throwable $e) {
                $r['fallas'][] = "{$g->nombre}: {$e->getMessage()}";
            }
        }

        return $r;
    }

    public function desprovisionarCola(GrupoTimbrado $grupo): void
    {
        $nombreCola = $grupo->nombreCola();
        $this->db()->table('queue_members')->where('queue_name', $nombreCola)->delete();
        $this->db()->table('queues')->where('name', $nombreCola)->delete();
        $this->reloadQueues();
        Log::info("VoIP: cola {$nombreCola} desprovisionada.");
    }

    public function reloadQueues(): bool
    {
        return $this->recargarModulo('app_queue.so', self::PENDIENTE_COLAS)['estado'] === 'ok';
    }

    // No hay reloadPjsip(): recargar res_pjsip.so completo con la central saturada tardó 9
    // minutos (3-dic) y bloqueó toda otra recarga. Endpoints, auths, AORs e identify son
    // realtime (no necesitan recarga); las registraciones usan recargarRegistraciones().

    public function reloadDialplan(): bool
    {
        // Solo la respuesta (2026-11-14: esperar un EventList hacía tardar 13 s cada recarga).
        // 2026-12-03: si Asterisk está ocupado con otra recarga se reintenta y, si sigue
        // ocupado, queda pendiente para `voip:aplicar-pendientes`.
        return $this->recargarModulo('pbx_config.so', self::PENDIENTE_PLAN)['estado'] === 'ok';
    }

    private function amiSend(string $action, bool $readAll = false): string
    {
        // Delegado al cliente AMI único (Core\Voice\AmiClient) — no duplicar socket/login.
        return app(\App\Modules\Core\Voice\AmiClient::class)->action($action, $readAll);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GESTIÓN DEL ARCHIVO DE REGISTRACIONES
    // ─────────────────────────────────────────────────────────────────────────

    private function mergeBlock(string $sectionId, string $block): void
    {
        $this->ensureRegFile();
        $content = file_get_contents($this->regFile);
        $content = $this->removeSection($content, $sectionId);
        $content = rtrim($content) . "\n\n" . $block . "\n";
        $this->escribirRegFile($content);
    }

    private function removeBlock(string $sectionId): void
    {
        if (!file_exists($this->regFile)) return;
        $content = file_get_contents($this->regFile);
        $content = $this->removeSection($content, $sectionId);
        $this->escribirRegFile($content);
    }

    /** Antes un error de permisos aquí pasaba callado y la troncal «quedaba provisionada». */
    private function escribirRegFile(string $content): void
    {
        if (@file_put_contents($this->regFile, $content, LOCK_EX) === false) {
            throw new \RuntimeException("No se pudo escribir {$this->regFile}: el usuario web no tiene permiso en la carpeta de Asterisk. Corre «Instalar dependencias» de VoIP.");
        }
    }

    private function removeSection(string $content, string $sectionId): string
    {
        $lines     = explode("\n", $content);
        $result    = [];
        $inSection = false;

        foreach ($lines as $line) {
            if ($line === "[{$sectionId}]") {
                $inSection = true;
                // Quitar el comentario "; ── ..." de la línea anterior si lo pusimos nosotros
                if (!empty($result) && str_starts_with(end($result), '; ── ')) {
                    array_pop($result);
                }
                continue;
            }
            if ($inSection) {
                // Salir de la sección al encontrar el inicio de otra
                if (str_starts_with($line, '[') && $line !== '') {
                    $inSection = false;
                    $result[]  = $line;
                }
                // Ignorar las líneas de la sección (incluidas las en blanco)
                continue;
            }
            $result[] = $line;
        }

        return implode("\n", $result);
    }

    private function blockExists(string $sectionId): bool
    {
        if (!file_exists($this->regFile)) return false;
        return str_contains(file_get_contents($this->regFile), "[{$sectionId}]");
    }

    private function ensureRegFile(): void
    {
        $dir = dirname($this->regFile);
        if (!is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException("No existe {$dir} y el usuario web no la puede crear. Corre «Instalar dependencias» de VoIP.");
        }
        if (!file_exists($this->regFile)) {
            $this->escribirRegFile("; MegaISP PJSIP Registrations — generado automáticamente. No editar manualmente.\n");
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXTENSIONES
    // ─────────────────────────────────────────────────────────────────────────

    public function provisionarExtension(Extension $ext): void
    {
        $id     = $ext->endpointId();
        $authId = "{$id}_auth";

        $this->upsert('ps_aors', [
            'id'                => $id,
            'max_contacts'      => 1,
            'remove_existing'   => 'yes',
            'qualify_frequency' => 60,
        ]);

        $auth = [
            'id'        => $authId,
            'auth_type' => 'userpass',
            'username'  => $ext->numero,
        ];
        // Sin contraseña legible (cifrada con otra APP_KEY, como pasó en dev) NO se pisa
        // la que ya tiene Asterisk: escribir null dejaba al teléfono sin poder registrarse.
        $secreto = $ext->secret_plain;
        if ($secreto !== null && $secreto !== '') {
            $auth['password'] = $secreto;
        } else {
            Log::warning("VoIP: la contraseña de la extensión {$ext->numero} no se pudo leer; se conserva la que ya tiene Asterisk.");
        }
        $this->upsert('ps_auths', $auth);

        $this->upsert('ps_endpoints', $this->datosEndpoint($ext));

        $ext->update(['provisionado_at' => now()->toDateTimeString()]);
        Log::info("VoIP: extensión {$ext->numero} ({$id}) provisionada.");
    }

    /**
     * La fila de ps_endpoints de una extensión. Aparte de provisionarExtension() para
     * poder probarla sin la base realtime.
     */
    public function datosEndpoint(Extension $ext): array
    {
        $id     = $ext->endpointId();
        $authId = "{$id}_auth";

        $endpoint = [
            'id'           => $id,
            'transport'    => $ext->transporte,
            'aors'         => $id,
            'auth'         => $authId,
            'context'      => $ext->contexto,
            'allow'        => $ext->codecs,
            'direct_media' => 'no',
        ];
        if ($ext->callerid) {
            $endpoint['callerid'] = $ext->callerid;
        }

        // MegaVoz Fase 2 — la gemela WebRTC de una extensión. `webrtc=yes` es
        // el atajo oficial desde Asterisk 16: activa solo rtcp_mux, use_avpf,
        // ice_support y use_received_transport — lo que hace falta para que
        // el audio negocie con un navegador. DTLS (cifrado) es aparte.
        // auto_generate_cert es la opción "para arrancar rápido" — un
        // certificado propio (el mismo del sitio) es lo que tocaría en
        // producción, no aquí.
        if ($ext->es_webrtc) {
            $endpoint['webrtc']                  = 'yes';
            $endpoint['media_encryption']        = 'dtls';
            $endpoint['dtls_auto_generate_cert'] = 'yes';
            $endpoint['dtls_verify']             = 'fingerprint';
            $endpoint['dtls_setup']              = 'actpass';
        } else {
            // Teléfonos detrás de un router (casa, celular, Zoiper fuera de la oficina):
            // contestarles y mandarles el audio a la dirección de la que de verdad llegan
            // sus paquetes, no a la IP privada que anuncian. En la red local no cambia nada.
            $endpoint['force_rport']     = 'yes';
            $endpoint['rewrite_contact'] = 'yes';
            $endpoint['rtp_symmetric']   = 'yes';
        }

        // Con el transporte externo, el audio sale de la misma IP pública que la
        // señalización; si no, el router del teléfono descarta el audio de vuelta.
        // Se escribe también null para limpiar a una extensión que deja de ser externa.
        $ip = $ext->transporte === self::TRANSPORTE_EXTERNO ? self::ipTransporteExterno() : null;
        $endpoint['media_address']             = $ip;
        $endpoint['bind_rtp_to_media_address'] = $ip ? 'yes' : null;

        return $endpoint;
    }

    /** IP del transporte externo ("IP:puerto" en config), o null si no hay o es 0.0.0.0. */
    public static function ipTransporteExterno(): ?string
    {
        $bind = trim((string) config('voip.asterisk.bind_externo', ''));
        if ($bind === '') {
            return null;
        }
        $ip = str_contains($bind, ':') ? substr($bind, 0, strrpos($bind, ':')) : $bind;

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '0.0.0.0' ? $ip : null;
    }

    public function desprovisionarExtension(Extension $ext): void
    {
        $id     = $ext->endpointId();
        $authId = "{$id}_auth";

        foreach (['ps_endpoints', 'ps_aors'] as $table) {
            $this->db()->table($table)->where('id', $id)->delete();
        }
        $this->db()->table('ps_auths')->where('id', $authId)->delete();

        $ext->update(['provisionado_at' => null]);
        Log::info("VoIP: extensión {$ext->numero} ({$id}) desprovisionada.");
    }

    /**
     * Cambia el context de ps_endpoints a from-internal-restringido y actualiza
     * voip_extensiones.contexto. No re-provisiona completo — solo un UPDATE liviano.
     * Bloquea llamadas salientes; el usuario sigue recibiendo e internos.
     */
    public function restringirExtension(Extension $ext): void
    {
        $id = $ext->endpointId();
        $this->db()->table('ps_endpoints')->where('id', $id)->update(['context' => 'from-internal-restringido']);
        $ext->update(['contexto' => 'from-internal-restringido']);
        Log::info("VoIP: extensión {$ext->numero} ({$id}) restringida (solo entrantes/internos).");
    }

    /**
     * Restaura el context de ps_endpoints a from-internal tras desbloquear al usuario.
     */
    public function restaurarExtension(Extension $ext): void
    {
        $id = $ext->endpointId();
        $this->db()->table('ps_endpoints')->where('id', $id)->update(['context' => 'from-internal']);
        $ext->update(['contexto' => 'from-internal']);
        Log::info("VoIP: extensión {$ext->numero} ({$id}) restaurada (contexto from-internal).");
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Solo asegura la fila de ps_endpoint_id_ips e identify_by, sin tocar
     * auth/aors/registración. Útil para aplicar el fix a trunks ya provisionados
     * sin riesgo de romper la registración saliente activa.
     */
    public function asegurarIdentify(Troncal $troncal): array
    {
        $id       = $troncal->endpointId();
        $matchIps = $this->resolveProviderIps($troncal->host);

        $this->upsert('ps_endpoint_id_ips', [
            'id'       => $id,
            'endpoint' => $id,
            'match'    => $matchIps,
        ]);
        $this->db()->table('ps_endpoints')->where('id', $id)->update(['identify_by' => self::IDENTIFICAR_POR]);

        Log::info("VoIP: identify asegurado para {$troncal->nombre} ({$id}) → {$matchIps}");
        return ['endpoint' => $id, 'match' => $matchIps, 'identify_by' => self::IDENTIFICAR_POR];
    }

    /**
     * Resuelve todos los A records del host del proveedor y retorna una
     * cadena separada por comas lista para el campo match de ps_endpoint_id_ips.
     * Si el host ya es una IP la retorna directamente.
     * Resultado cacheado 5 minutos para evitar DNS en cada reload.
     */
    private function resolveProviderIps(string $host): string
    {
        // Si es IP directa no resolver
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        $cacheKey = "voip_dns_{$host}";
        $ips = Cache::remember($cacheKey, 300, function () use ($host) {
            $records = @dns_get_record($host, DNS_A);
            if (!empty($records)) {
                return array_column($records, 'ip');
            }
            // Fallback: gethostbynamel para resolución simple
            $fallback = @gethostbynamel($host);
            return is_array($fallback) ? $fallback : [];
        });

        if (empty($ips)) {
            Log::warning("VoIP: no se resolvieron IPs para {$host}; usando hostname como match.");
            return $host;
        }

        return implode(',', array_unique($ips));
    }

    private function db()
    {
        return DB::connection('asterisk_rt');
    }

    private function upsert(string $table, array $data): void
    {
        $this->upsertBy($table, 'id', $data);
    }

    /**
     * Igual que upsert(), pero para tablas realtime cuya llave natural no se
     * llama "id" (ej. queues, cuya llave es "name") — MegaVoz Fase 3.
     */
    private function upsertBy(string $table, string $keyColumn, array $data): void
    {
        $valor = $data[$keyColumn];
        try {
            $exists = $this->db()->table($table)->where($keyColumn, $valor)->exists();
            if ($exists) {
                $this->db()->table($table)->where($keyColumn, $valor)->update($data);
            } else {
                $this->db()->table($table)->insert($data);
            }
        } catch (QueryException $e) {
            throw FallaBaseAsterisk::de($e);
        }
    }
}
