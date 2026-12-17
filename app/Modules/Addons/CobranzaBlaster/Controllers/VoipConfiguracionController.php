<?php

namespace App\Modules\Addons\CobranzaBlaster\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Core\Voice\VoiceGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class VoipConfiguracionController extends Controller
{
    /**
     * 11-dic: guardar y prender/apagar la línea no se cruzan. Sin esto, «activar» y «desactivar» al
     * mismo tiempo podían dejarla «activa» en MegaISP y fuera de Asterisk (llamadas que fallan).
     */
    private const CANDADO_LINEA = 'cobranza-voip-linea';

    private const OCUPADA = 'Alguien más está cambiando la línea en este momento. Espera unos segundos y vuelve a intentarlo.';

    public function index()
    {
        if (! auth()->user()->can('cobranza.configure')) {
            abort(403);
        }

        $config = VoipConfiguracion::first();
        return view('addon-cobranza-blaster::voip.index', compact('config'));
    }

    public function show(): JsonResponse
    {
        if (! auth()->user()->can('cobranza.configure')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $config = VoipConfiguracion::first();
        $grupos = $this->gruposTimbrado();

        // 17-dic: la IP pública de la central, si tiene (la del transporte de los teléfonos de fuera).
        $ipPublica = AsteriskProvisioningService::ipTransporteExterno();

        if (!$config) {
            return response()->json(['grupos' => $grupos, 'ip_publica' => $ipPublica]);
        }

        // Devolver sin el secret desencriptado por seguridad — el frontend solo sabe si está configurado
        return response()->json([
            'id'              => $config->id,
            'nombre'          => $config->nombre,
            'sip_host'        => $config->sip_host,
            'sip_port'        => $config->sip_port,
            'sip_username'    => $config->sip_username,
            'sip_secret'      => $config->sip_secret ? '••••••••' : '',
            'por_ip'          => (bool) $config->por_ip,
            'sip_fromuser'    => $config->sip_fromuser,
            'sip_fromdomain'  => $config->sip_fromdomain,
            'sip_outbound_proxy' => $config->sip_outbound_proxy,
            'sip_salida'      => $config->sip_salida === 'publica' ? 'publica' : 'privada',
            'ip_publica'      => $ipPublica,
            'callerid_nombre' => $config->callerid_nombre,
            'callerid_numero' => $config->callerid_numero,
            'grupo_entrante_id' => $config->grupo_entrante_id,
            'grupos'          => $grupos,
            'activa'          => $config->activa,
            'estado'          => $config->estado,
            'ultimo_registro_at' => $config->ultimo_registro_at,
            'tarifa_minuto'   => $config->tarifa_minuto,
            'tarifa_cobro_segundos' => $config->tarifa_cobro_segundos ?: 60,
        ]);
    }

    /**
     * Tarifa del proveedor (6-dic): con ella el Dashboard y la página de cada campaña calculan
     * cuánto saldo consumió cada llamada. Se guarda sola, sin volver a aplicar la troncal.
     */
    public function guardarTarifa(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.configure')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'tarifa_minuto'         => 'nullable|numeric|min:0|max:1000',
            'tarifa_cobro_segundos' => 'required|integer|in:' . implode(',', VoipConfiguracion::COBROS),
        ], [], [
            'tarifa_minuto'         => 'costo por minuto',
            'tarifa_cobro_segundos' => 'cómo cobra',
        ]);

        $config = VoipConfiguracion::first();
        if (! $config) {
            return response()->json(['message' => 'Primero guarda la troncal; luego su tarifa.'], 422);
        }
        $config->update([
            'tarifa_minuto'         => $data['tarifa_minuto'] ?? null,
            'tarifa_cobro_segundos' => (int) $data['tarifa_cobro_segundos'],
        ]);

        return response()->json([
            'ok'                    => true,
            'tarifa_minuto'         => $config->tarifa_minuto,
            'tarifa_cobro_segundos' => $config->tarifa_cobro_segundos,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.configure')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // 14-dic (Irving): «Por IP, sin contraseña». La línea de Blaster es aparte: sale por la IP privada
        // y el NAT la lleva a la que reconoce el proveedor. Sin cuenta ni registro; el usuario es opcional.
        $porIp = $request->boolean('por_ip');

        $data = $request->validate([
            'sip_host'        => 'required|string|max:255',
            'sip_port'        => 'nullable|integer|min:1|max:65535',
            'por_ip'          => 'nullable|boolean',
            'sip_username'    => [$porIp ? 'nullable' : 'required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-+*#!~%&=@]+$/'],
            // sometimes: si el front omite el secret (no lo reescribieron), se conserva
            // el existente; si viene, se valida. Evita 422 al re-guardar sin tocar el secret.
            'sip_secret'      => $porIp ? 'nullable' : 'sometimes|required|string|min:4',   // por IP se ignora
            'sip_fromuser'    => 'nullable|string|max:100',
            'sip_fromdomain'  => 'nullable|string|max:255',
            'sip_outbound_proxy' => 'nullable|string|max:255',
            'sip_salida'      => 'nullable|in:privada,publica',
            // Van en cada llamada de campaña dentro de la acción AMI: sin saltos de línea (11-dic).
            'callerid_nombre' => ['nullable', 'string', 'max:100', \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'callerid_numero' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9]*$/'],
            'grupo_entrante_id' => 'nullable|integer|exists:voip_grupos_timbrado,id',
            'activa'          => 'nullable|boolean',
        ]);

        // 11-dic: un servidor que no existe se guardaba igual y la línea quedaba «Activa». Se
        // revisa antes de tocar Asterisk.
        $data['sip_host'] = trim($data['sip_host']);
        if (! PruebaLineaCampanas::hostValido($data['sip_host'])) {
            throw ValidationException::withMessages([
                'sip_host' => 'Escribe solo el nombre del servidor o su IP, sin «sip:», puerto ni espacios (por ejemplo, sip.proveedor.mx).',
            ]);
        }
        if (! app(PruebaLineaCampanas::class)->ipsDe($data['sip_host'])) {
            throw ValidationException::withMessages([
                'sip_host' => "No se encuentra «{$data['sip_host']}» en internet (DNS). Revisa que esté completo; por ejemplo, que termine en .mx.",
            ]);
        }

        // 15-dic: proxy de salida (Servnet: el que cambia el número por llamada). La llamada va al
        // servidor de la cuenta, que pide la contraseña, pero se manda al proxy.
        $proxy = trim((string) ($data['sip_outbound_proxy'] ?? ''));
        if ($proxy !== '') {
            $partes = \App\Modules\Core\Voice\TextoAsterisk::hostYPuerto($proxy);
            if ($partes === null) {
                throw ValidationException::withMessages([
                    'sip_outbound_proxy' => 'Escribe solo el nombre del proxy o su IP, y si hace falta el puerto (por ejemplo, proxy.proveedor.mx o proxy.proveedor.mx:5060), sin «sip:» ni espacios.',
                ]);
            }
            if (! app(PruebaLineaCampanas::class)->ipsDe($partes[0])) {
                throw ValidationException::withMessages([
                    'sip_outbound_proxy' => "No se encuentra «{$partes[0]}» en internet (DNS). Revisa que esté completo.",
                ]);
            }
        }
        $data['sip_outbound_proxy'] = $proxy !== '' ? $proxy : null;

        // 17-dic (Irving): por qué IP sale la línea. Solo cambia la IP de salida: la llamada sigue
        // yendo al servidor, con su cuenta y por el proxy. La pública es la del transporte de los
        // teléfonos de fuera; si la central no lo tiene, no se puede elegir. Sin el campo se
        // conserva lo guardado.
        if (array_key_exists('sip_salida', $data)) {
            $data['sip_salida'] = $data['sip_salida'] ?: 'privada';
            if ($data['sip_salida'] === 'publica' && AsteriskProvisioningService::ipTransporteExterno() === null) {
                throw ValidationException::withMessages([
                    'sip_salida' => 'Esta central no tiene una IP pública para llamar: la configura «Instalar dependencias» de VoIP cuando el servidor tiene una. Elige «IP privada».',
                ]);
            }
        }

        // 11-dic: sin contraseña escrita se conserva la guardada; si no hay una que se pueda leer
        // (nunca se guardó, o se cifró con otra llave), la línea quedaba en Asterisk sin
        // contraseña, Asterisk ni la cargaba y no se avisaba.
        $data['por_ip'] = $porIp;
        if ($porIp) {
            // Sin contraseña de verdad: la que hubiera guardada se borra (no se manda a Asterisk).
            $data['sip_secret'] = '';
            $data['sip_username'] = (string) ($data['sip_username'] ?? '');
        } elseif (! array_key_exists('sip_secret', $data) && (string) optional(VoipConfiguracion::find(1))->sip_secret === '') {
            throw ValidationException::withMessages([
                'sip_secret' => 'Escribe la contraseña: no hay una guardada que se pueda usar.',
            ]);
        }

        // 11-dic: la línea solo se prende y se apaga con su botón (cambiarLinea). Guardar una
        // línea desactivada guarda los datos y no la vuelve a dar de alta en Asterisk.
        unset($data['activa']);

        $candado = Cache::lock(self::CANDADO_LINEA, 120);
        if (! $candado->get()) {
            return response()->json(['message' => self::OCUPADA], 409);
        }
        try {
            $apagada = optional(VoipConfiguracion::find(1))->estado === 'inactiva';

            try {
                $config = VoipConfiguracion::updateOrCreate(['id' => 1], $data);
            } catch (\Throwable $e) {
                Log::error('CobranzaBlaster: fallo al guardar la línea de Campañas', ['error' => $e->getMessage()]);

                return response()->json(['ok' => false, 'msg' => 'No se pudo guardar la línea: ' . $e->getMessage()], 200);
            }

            if ($apagada) {
                return response()->json([
                    'ok'       => true,
                    'aplicada' => false,
                    'warnings' => [],
                    'msg'      => 'Datos guardados. La línea sigue desactivada: se aplican en Asterisk al activarla.',
                ]);
            }

            return $this->aplicar($config, 'Troncal de Campañas/Blaster aplicada en Asterisk.');
        } finally {
            $candado->release();
        }
    }

    /**
     * Botón «Activar / Desactivar línea» (11-dic, pedido de Irving). Recibe el estado deseado,
     * no un «cambia»: dos clics seguidos no la dejan al revés.
     *  - Desactivar: primero el estado (el marcador y el Sandbox dejan de llamar; las campañas
     *    esperan sin gastar intentos) y luego se quita de Asterisk. Las troncales de VoIP, aunque
     *    usen la misma cuenta, tienen otros ids y no se tocan.
     *  - Activar: la vuelve a dar de alta con los datos guardados, igual que «Guardar y aplicar».
     */
    public function cambiarLinea(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.configure')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $activa = (bool) $request->validate(['activa' => 'required|boolean'])['activa'];

        $candado = Cache::lock(self::CANDADO_LINEA, 120);
        if (! $candado->get()) {
            return response()->json(['message' => self::OCUPADA], 409);
        }
        try {
            Log::info('CobranzaBlaster: ' . ($activa ? 'activar' : 'desactivar') . ' la línea de Campañas, por ' . auth()->user()->login_user);

            return $this->ponerLinea($activa);
        } finally {
            $candado->release();
        }
    }

    private function ponerLinea(bool $activa): JsonResponse
    {
        $config = VoipConfiguracion::find(1);
        if (! $config) {
            return response()->json(['message' => 'Primero guarda los datos de la línea.'], 422);
        }

        if ($activa) {
            if (! $config->por_ip && (string) $config->sip_secret === '') {
                return response()->json([
                    'message' => 'No hay una contraseña guardada que se pueda usar: escríbela y guarda antes de activar la línea.',
                ], 422);
            }

            return $this->aplicar($config, 'Línea activada: ya está en Asterisk y las campañas pueden llamar.');
        }

        $config->update(['estado' => 'inactiva', 'activa' => false]);
        try {
            app(VoiceGateway::class)->removeTrunk();
        } catch (\Throwable $e) {
            Log::error('CobranzaBlaster: fallo al quitar la línea de Campañas de Asterisk', ['error' => $e->getMessage()]);

            return response()->json([
                'ok'     => false,
                'estado' => 'inactiva',
                'activa' => false,
                'msg'    => 'Las campañas ya no llaman, pero no se pudo quitar la línea de Asterisk: ' . $e->getMessage() . ' Vuelve a intentarlo.',
            ], 200);
        }

        return response()->json([
            'ok'     => true,
            'estado' => 'inactiva',
            'activa' => false,
            'msg'    => 'Línea desactivada: se quitó de Asterisk y las campañas esperan hasta que la actives. Las troncales de VoIP no se tocaron.',
        ]);
    }

    /** Da de alta la línea en Asterisk con los datos guardados y regenera el plan de marcado. */
    private function aplicar(VoipConfiguracion $config, string $msg): JsonResponse
    {
        try {
            // C4: provisión en PJSIP Realtime vía el VoiceGateway (ya NO se escribe
            // /etc/asterisk/sip.conf ni se hace `sip reload` chan_sip).
            $gateway = app(VoiceGateway::class);
            $result  = $gateway->configureTrunk([
                'host'            => $config->sip_host,
                'port'            => $config->sip_port ?: 5060,
                'username'        => $config->sip_username,
                'secret'          => $config->por_ip ? '' : $config->sip_secret,      // accessor → texto plano (AJUSTE-B)
                'por_ip'          => (bool) $config->por_ip,   // 14-dic: sin cuenta ni registro
                'fromuser'        => $config->sip_fromuser,
                'fromdomain'      => $config->sip_fromdomain,
                'outbound_proxy'  => $config->sip_outbound_proxy,   // 15-dic
                // 17-dic: por la IP pública, el transporte amarrado a ella y el audio desde ella.
                'transporte'      => $config->sip_salida === 'publica' ? AsteriskProvisioningService::TRANSPORTE_EXTERNO : null,
                'ip_salida'       => $config->sip_salida === 'publica' ? AsteriskProvisioningService::ipTransporteExterno() : null,
                'callerid_nombre' => $config->callerid_nombre,
                'callerid_numero' => $config->callerid_numero,
            ]);
            // 3-dic: sin recargar res_pjsip.so. Endpoint, auth, AOR e identify de esta troncal
            // son realtime y Asterisk los lee al momento; esa recarga, con la central bajo
            // ataque, tardó 9 minutos y bloqueó toda otra recarga (troncales de VoIP incluidas).
            $reloaded = true;

            $config->update(['estado' => 'activa', 'activa' => true]);

            // Plan de marcado de la troncal: entrantes → grupo elegido, salientes → mensaje
            // de la campaña. Lo arma el mismo generador de VoIP para que «Instalar
            // dependencias» (voip:sincronizar) lo deje igual.
            $warnings = $result['warnings'];
            try {
                app(DialplanGeneratorService::class)->regenerar();
            } catch (\Throwable $e) {
                Log::error('CobranzaBlaster: fallo al regenerar el plan de marcado', ['error' => $e->getMessage()]);
                $warnings[] = 'La troncal quedó aplicada pero no se pudo regenerar el plan de marcado: ' . $e->getMessage();
            }

            return response()->json([
                'ok'       => true,
                'estado'   => 'activa',
                'activa'   => true,
                'reloaded' => $reloaded,
                'warnings' => $warnings,
                'ips'      => $result['ips'],
                'msg'      => $msg,
            ]);
        } catch (\Throwable $e) {
            // Fallo de infraestructura (Asterisk/AMI/BD realtime): nunca 500 hacia la UI.
            Log::error('CobranzaBlaster: fallo al provisionar troncal VoIP', ['error' => $e->getMessage()]);
            $config->update(['estado' => 'error']);

            return response()->json([
                'ok'     => false,
                'estado' => 'error',
                'msg'    => 'No se pudo provisionar la troncal en Asterisk: ' . $e->getMessage(),
            ], 200);
        }
    }

    /**
     * «Probar conexión» (11-dic): prueba real de la línea de Blaster, paso por paso (servidor, el
     * proveedor contesta, Asterisk la tiene y, desde el 14-dic, el proveedor la acepta en un intento
     * de llamada a un número que no existe). Antes leía el estado del endpoint en ARI, que sale
     * «online» aunque nada funcione. Ver PruebaLineaCampanas.
     */
    public function testConexion(): JsonResponse
    {
        if (! auth()->user()->can('cobranza.configure')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $config = VoipConfiguracion::find(1);
        if (! $config) {
            return response()->json([
                'ok' => true, 'registrado' => false, 'listo' => false,
                'titulo' => 'Sin configurar', 'texto' => 'Guarda primero los datos de la línea.',
                'pasos' => [], 'output' => '',
            ]);
        }
        // 11-dic: apagada a propósito no es una falla; la prueba diría «Asterisk no la tiene».
        if ($config->estado === 'inactiva') {
            return response()->json([
                'ok' => true, 'registrado' => false, 'listo' => false, 'desactivada' => true,
                'titulo' => 'Línea desactivada', 'texto' => 'La línea de Campañas está desactivada: actívala para probarla.',
                'pasos' => [], 'output' => '',
            ]);
        }

        try {
            // El remitente, como VoiceGateway::configureTrunk: el From User o, si no hay, la cuenta.
            return response()->json(app(PruebaLineaCampanas::class)->probar(
                (string) $config->sip_host, $config->sip_port, (string) $config->sip_username, porIp: (bool) $config->por_ip,
                clave: $config->por_ip ? null : $config->sip_secret,
                deUsuario: trim((string) $config->sip_fromuser) !== '' ? $config->sip_fromuser : $config->sip_username,
                deDominio: $config->sip_fromdomain,
                proxy: $config->sip_outbound_proxy,
                transporte: $config->sip_salida === 'publica' ? AsteriskProvisioningService::TRANSPORTE_EXTERNO : 'transport-udp',
            ));
        } catch (\Throwable $e) {
            Log::error('CobranzaBlaster: fallo al probar la línea de Campañas', ['error' => $e->getMessage()]);

            return response()->json([
                'ok'         => false,
                'registrado' => false,
                'listo'      => false,
                'titulo'     => 'No se pudo probar',
                'texto'      => 'No se pudo probar la línea: ' . $e->getMessage(),
                'pasos'      => [],
                'output'     => $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Grupos de timbrado activos de VoIP, para elegir a dónde van las llamadas que entran. Con cuántas
     * extensiones y cómo timbra cada uno (28-nov: el selector los muestra y busca). En orden de id: «el
     * primer grupo activo» es el que usa el plan de marcado cuando no se elige ninguno.
     */
    private function gruposTimbrado(): array
    {
        try {
            $miembros = DB::table('voip_grupo_extension')->selectRaw('grupo_id, COUNT(*) as n')->groupBy('grupo_id')->pluck('n', 'grupo_id');

            return DB::table('voip_grupos_timbrado')
                ->where('activo', true)->orderBy('id')
                ->get(['id', 'nombre', 'estrategia', 'es_cola', 'ring_time'])
                ->map(fn ($g) => [
                    'id'         => $g->id,
                    'nombre'     => $g->nombre,
                    'estrategia' => $g->estrategia,
                    'es_cola'    => (bool) $g->es_cola,
                    'ring_time'  => (int) $g->ring_time,
                    'miembros'   => (int) ($miembros[$g->id] ?? 0),
                ])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * C4: NO-OP. La troncal Servnet ya se provisiona en PJSIP Realtime vía el
     * VoiceGateway (ver store()), no en chan_sip. Se deja el método (sin llamarlo)
     * para no alterar el contrato de la clase; NO se borra /etc/asterisk/sip.conf
     * de producción (allí Asterisk se instala en la próxima actualización — items
     * 185/186). El cuerpo chan_sip original queda comentado como referencia histórica.
     */
    private function escribirSipConf(VoipConfiguracion $config): void
    {
        // no-op — reemplazado por VoiceGateway::configureTrunk() (PJSIP Realtime).
        //
        // $fromuser   = $config->sip_fromuser   ? "fromuser = {$config->sip_fromuser}" : '';
        // $fromdomain = $config->sip_fromdomain ? "fromdomain = {$config->sip_fromdomain}" : '';
        // $callerid   = $config->callerid_numero ? "<{$config->callerid_numero}>" : '';
        //
        // $conf = <<<CONF
        // [general]
        // context = default
        // allowoverlap = no
        // udpbindaddr = 0.0.0.0
        // tcpenable = no
        // transport = udp
        // srvlookup = yes
        // qualify = yes
        //
        // [servnet-trunk]
        // type = peer
        // host = {$config->sip_host}
        // port = {$config->sip_port}
        // username = {$config->sip_username}
        // secret = {$config->sip_secret}
        // {$fromuser}
        // {$fromdomain}
        // insecure = port,invite
        // nat = force_rport,comedia
        // dtmfmode = rfc2833
        // disallow = all
        // allow = ulaw
        // allow = alaw
        // context = from-servnet
        // qualify = yes
        // CONF;
        //
        // file_put_contents('/etc/asterisk/sip.conf', $conf);
    }
}
