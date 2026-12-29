<?php

namespace App\Modules\Addons\VoIP\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Addons\VoIP\Services\EstadoTroncales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TroncalController extends Controller
{
    /** Mensajes de validación en palabras de la pantalla. */
    private const MENSAJES = [
        'nombre.required'      => 'Ponle un nombre para reconocerla.',
        'nombre.unique'        => 'Ya hay una troncal con ese nombre.',
        'host.required'        => 'Falta el servidor del proveedor.',
        'usuario.required_if'  => 'Falta el usuario que te dio el proveedor.',
        'secret.required_if'   => 'Falta la contraseña que te dio el proveedor.',
        'secret.required'      => 'Falta la contraseña que te dio el proveedor.',
        'secret.min'           => 'La contraseña es muy corta (mínimo 4 caracteres).',
        'puerto.integer'       => 'El puerto es un número (normalmente 5060).',
        'puerto.min'           => 'El puerto va de 1 a 65535 (normalmente 5060).',
        'puerto.max'           => 'El puerto va de 1 a 65535 (normalmente 5060).',
    ];

    public function __construct(
        private AsteriskProvisioningService $provisioner,
        private DialplanGeneratorService $generator,
        private EstadoTroncales $estados,
    ) {}

    // ── Vista ────────────────────────────────────────────────────────────────

    public function index()
    {
        if (! auth()->user()->can('voip.troncales.view')) {
            abort(403);
        }
        return view('addon-voip::troncales.index');
    }

    // ── API JSON ─────────────────────────────────────────────────────────────

    public function data(): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $lista   = Troncal::with('grupoEntrante')->orderBy('nombre')->get();
        $estados = $this->estados->de($lista);

        $troncales = $lista->map(function (Troncal $t) use ($estados) {
            return [
                'id'                   => $t->id,
                'nombre'               => $t->nombre,
                'proveedor'            => $t->proveedor,
                'tipo'                 => $t->tipo,
                'direccion'            => $t->direccion,
                'proposito'            => $t->proposito,
                'host'                 => $t->host,
                'puerto'               => $t->puerto,
                'usuario'              => $t->usuario,
                'contexto'             => $t->contexto,
                'did'                  => $t->did,
                'grupo_entrante_id'    => $t->grupo_entrante_id,
                'grupo_entrante_nombre'=> $t->grupoEntrante?->nombre,
                'codecs'               => $t->codecs,
                'transporte'           => $t->transporte,
                'activo'               => $t->activo,
                'provisionado_at'      => $t->provisionado_at?->toDateTimeString(),
                'endpoint_id'          => $t->endpointId(),
                'tiene_secret'         => ! empty($t->getAttributes()['secret'] ?? null),
                // Lo que de verdad pasa en Asterisk (registrada, rechazada y por qué…).
                'estado'               => $estados[$t->id],
            ];
        });

        return response()->json($troncales);
    }

    /** Estado real de todas las troncales en Asterisk (la pantalla lo pide cada pocos segundos). */
    public function estados(): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // Lo que Asterisk no aceptó por estar ocupado se reintenta aquí también (una vez por
        // minuto como mucho): sin el programador de Laravel se quedaba «cargando» para siempre.
        $this->provisioner->aplicarPendientesSiToca();
        $this->provisioner->reanimarRegistrosSiToca();

        return response()->json([
            'troncales' => $this->estados->de(Troncal::orderBy('id')->get()),
            'central'   => $this->central(),
        ]);
    }

    /** Lo que le pasa a la central en general: ataque SIP y recargas que esperan turno. */
    private function central(): array
    {
        $pendientes = array_keys(array_filter(
            AsteriskProvisioningService::MODULOS_PENDIENTES,
            fn ($clave) => Cache::has($clave),
            ARRAY_FILTER_USE_KEY
        ));

        return [
            'ataque'     => app(\App\Modules\Addons\VoIP\Services\AtaquesSip::class)->resumen(),
            'pendientes' => $pendientes,
        ];
    }

    /** Otra persona eliminó la troncal mientras se guardaba o se aplicaba. */
    private function yaNoExiste(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'La troncal ya no existe: alguien más la eliminó. Recarga la lista.'], 404);
    }

    /**
     * Lo que se le contesta a la pantalla después de guardar: la troncal, qué pasó en Asterisk
     * y su estado real en ese momento.
     *
     * @param  array{estado: string, mensaje: string}|null  $asterisk
     */
    private function respuesta(Troncal $troncal, ?array $asterisk, int $codigo = 200): JsonResponse
    {
        $troncal = $troncal->fresh('grupoEntrante');
        if ($troncal === null) {
            return $this->yaNoExiste();
        }

        return response()->json([
            'ok'       => true,
            'troncal'  => [
                'id' => $troncal->id, 'nombre' => $troncal->nombre, 'activo' => $troncal->activo,
                'provisionado_at' => $troncal->provisionado_at?->toDateTimeString(),
            ],
            // null = no hubo que tocar Asterisk (cambio de nombre, troncal apagada…)
            'asterisk' => $asterisk,
            'estado'   => $this->estados->de([$troncal])[$troncal->id],
            // Compatibilidad con la pantalla anterior.
            'provision_error' => ($asterisk['estado'] ?? 'ok') === 'error' ? $asterisk['mensaje'] : null,
        ], $codigo);
    }

    /**
     * Aplica la troncal en Asterisk sin dejar que una falla de la central tumbe el guardado.
     *
     * 29-dic: si el registro de la troncal quedó escrito igual (cambió la contraseña, o nada), Asterisk
     * no se vuelve a registrar por recargar: se le empuja aquí (registrarYa decide cómo, según cómo la
     * tenga Asterisk: a la registrada solo si cambió la contraseña; a la que no, siempre). Antes esperaba
     * a su siguiente intento: un minuto tras un rechazo, una hora si estaba registrada y nunca si ya se
     * había rendido. Si el bloque es nuevo o cambió (servidor, usuario), Asterisk ya la registra él solo.
     *
     * @param  bool  $credencialNueva  se guardó otra contraseña
     * @return array{estado: string, mensaje: string}
     */
    private function aplicar(Troncal $troncal, bool $credencialNueva = false): array
    {
        try {
            // Releída: con los valores por omisión de la base (activo, contexto, transporte…).
            $actual = $troncal->fresh();
            if ($actual === null) {
                // Otra persona la eliminó mientras tanto: no se vuelve a dar de alta en Asterisk.
                return ['estado' => 'error', 'mensaje' => 'La troncal ya no existe.'];
            }
            if (! $actual->activo) {
                return $this->provisioner->desprovisionar($actual);
            }

            $asterisk = $this->provisioner->provisionar($actual);
            $igual    = (bool) ($asterisk['registracion_igual'] ?? false);
            unset($asterisk['registracion_igual']);   // dato interno: a la pantalla va estado y mensaje
            if ($igual) {
                // El bloque quedó igual: la recarga no hace que Asterisk pruebe el registro de nuevo.
                $this->provisioner->registrarYa($actual, $credencialNueva);
            }

            return $asterisk;
        } catch (\Throwable $e) {
            Log::warning("VoIP: no se pudo aplicar la troncal #{$troncal->id} en Asterisk: {$e->getMessage()}");

            return ['estado' => 'error', 'mensaje' => $e->getMessage()];
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.create')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'nombre'            => ['required', 'string', 'max:100', 'unique:voip_troncales,nombre', \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'proveedor'         => ['nullable', 'string', 'max:100', \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'tipo'              => 'required|in:registro,ip',
            'direccion'         => 'required|in:entrante,saliente,ambas',
            'proposito'         => 'nullable|in:registro_ucm,saliente_cobranza,saliente_avisos,saliente_anuncio,saliente_corte',
            'host'              => ['required', 'string', 'max:255', function ($attr, $valor, $fail) {
                if (! \App\Modules\Core\Voice\TextoAsterisk::hostValido(trim((string) $valor))) {
                    $fail('Escribe solo el nombre del servidor o su IP, sin «sip:», puerto ni espacios (por ejemplo, sip.proveedor.mx).');
                }
            }],
            'puerto'            => 'nullable|integer|min:1|max:65535',
            // Una troncal «con usuario y contraseña» sin ellos se guardaba y nunca registraba.
            'usuario'           => ['nullable', 'required_if:tipo,registro', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-+*#!~%&=@]+$/'],
            'secret'            => 'nullable|required_if:tipo,registro|string|min:4',
            'contexto'          => ['nullable', 'string', 'max:100', $this->reglaContexto()],
            'did'               => 'nullable|string|max:50',
            // 14-dic: una troncal «Solo salientes» no recibe llamadas: no tiene grupo de entrada (ver sinGrupoSiSoloSale).
            'grupo_entrante_id' => ['exclude_if:direccion,saliente', 'nullable', 'bail', 'integer', 'exists:voip_grupos_timbrado,id', $this->reglaGrupoActivo()],
            'codecs'            => 'nullable|string|max:100',
            'transporte'        => 'nullable|string|max:100',
            'activo'            => 'nullable|boolean',
        ], self::MENSAJES);

        $troncal = Troncal::create(self::sinGrupoSiSoloSale(self::sinVacios($data)));
        $this->generarDialplan();

        // fresh() dentro de aplicar(): con los valores por omisión de la base (contexto, transporte…).
        $asterisk = $troncal->fresh()->activo ? $this->aplicar($troncal) : null;

        return $this->respuesta($troncal, $asterisk, 201);
    }

    /**
     * 12-dic: solo un grupo activo recibe las llamadas de una troncal. Un grupo apagado no está en el plan
     * de marcado (sus llamadas caían al primer grupo activo sin que nadie lo supiera). Al editar, el grupo
     * que la troncal ya tenía se deja pasar aunque esté apagado (datos de antes de esta regla): así no se
     * traba otro cambio urgente, y el plan ya manda esas llamadas al primer grupo activo.
     */
    private function reglaGrupoActivo(?Troncal $troncal = null): \Closure
    {
        return function (string $campo, $valor, \Closure $falla) use ($troncal) {
            if ($troncal && (int) $troncal->grupo_entrante_id === (int) $valor && self::respetaLoQueYaTenia($troncal)) {
                return;
            }
            if (! GrupoTimbrado::whereKey($valor)->where('activo', true)->exists()) {
                $falla('Ese grupo está apagado: solo un grupo activo puede recibir las llamadas de una troncal. '
                    . 'Préndelo en VoIP → Grupos de timbrado o elige otro.');
            }
        };
    }

    /** El valor de siempre (el de la base) de cada dato técnico de una troncal. */
    private const POR_OMISION = ['puerto' => 5060, 'contexto' => 'from-trunk', 'codecs' => 'ulaw,alaw', 'transporte' => 'transport-udp'];

    /**
     * Revisión 4 (14-dic): un dato técnico que se deja vacío toma su valor de siempre, y «activo» vacío no se toca
     * (al crear queda activa, como en la base). Antes el vacío llegaba como null a una columna que no lo acepta y
     * guardar daba error 500 (la pantalla deja borrar el puerto y las opciones técnicas).
     */
    private static function sinVacios(array $data): array
    {
        foreach (self::POR_OMISION as $campo => $valor) {
            if (array_key_exists($campo, $data) && $data[$campo] === null) {
                $data[$campo] = $valor;
            }
        }
        if (array_key_exists('activo', $data) && $data['activo'] === null) {
            unset($data['activo']);
        }

        return $data;
    }

    /**
     * Una troncal «Solo salientes» no recibe llamadas: no guarda grupo de entrada (14-dic). El formulario
     * mandaba el que tenía escondido: ese grupo no estaba protegido (se podía apagar o borrar) y, si se
     * borraba, editar la troncal fallaba en un campo que no se ve. Las que ya lo tenían guardado lo pierden
     * al guardarse; mientras, reglaGrupoActivo no las deja volver a recibir con un grupo apagado. Si una
     * «Solo salientes» pasa a recibir sin mandar grupo (JARVIS o una petición sin el campo), tampoco se queda
     * con el escondido: sus llamadas van a from-trunk (el primer grupo activo).
     */
    private static function sinGrupoSiSoloSale(array $data, ?Troncal $antes = null): array
    {
        if (($data['direccion'] ?? null) === 'saliente'
            || ($antes?->direccion === 'saliente' && ! array_key_exists('grupo_entrante_id', $data))) {
            $data['grupo_entrante_id'] = null;
        }

        return $data;
    }

    /**
     * ¿Se deja pasar el grupo que la troncal ya tenía aunque esté apagado? Sí, salvo cuando una troncal «Solo
     * salientes» pasa a recibir llamadas (revisión 2, 12-dic): su grupo escondido no estaba protegido (se pudo
     * apagar o borrar sin aviso) y, sin esto, volvía a recibir con un grupo apagado sin que nadie lo eligiera.
     */
    private static function respetaLoQueYaTenia(Troncal $troncal): bool
    {
        return $troncal->direccion !== 'saliente' || request()->input('direccion') === 'saliente';
    }

    /**
     * A dónde manda sus llamadas una troncal sin grupo de entrada: «from-trunk», el de la línea de Campañas
     * o un grupo (Troncal::contextoPermitido). 12-dic: un «grupo-N» tiene que ser un grupo activo, igual que
     * el grupo de entrada (reglaGrupoActivo). Antes se aceptaba uno apagado o que ya no existía: las llamadas
     * caían calladas al primer grupo activo y ese grupo ya no se podía borrar. Al editar, el que la troncal
     * ya tenía se deja pasar (datos de antes de esta regla), como en reglaGrupoActivo.
     */
    private function reglaContexto(?Troncal $troncal = null): \Closure
    {
        return function (string $campo, $valor, \Closure $falla) use ($troncal) {
            $contexto = trim((string) $valor);
            if (! Troncal::contextoPermitido($contexto)) {
                $falla('Las llamadas de la calle solo pueden ir a «from-trunk», «' . config('voip.trunk_context', 'from-servnet')
                    . '» o un grupo (grupo-N). Para mandarlas a un grupo, mejor elige el grupo de entrada.');

                return;
            }
            if (! preg_match('/^grupo-(\d+)$/D', $contexto, $m)
                || ($troncal && trim((string) $troncal->contexto) === $contexto && self::respetaLoQueYaTenia($troncal))) {
                return;
            }
            if (! GrupoTimbrado::whereKey((int) $m[1])->where('activo', true)->exists()) {
                $falla("«{$contexto}» no es un grupo activo (está apagado o ya no existe): solo un grupo activo puede recibir "
                    . 'las llamadas de una troncal. Préndelo en VoIP → Grupos de timbrado o, mejor, elige el grupo de entrada.');
            }
        };
    }

    public function update(Request $request, Troncal $troncal): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.edit')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'nombre'            => ['required', 'string', 'max:100', "unique:voip_troncales,nombre,{$troncal->id}", \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'proveedor'         => ['nullable', 'string', 'max:100', \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'tipo'              => 'required|in:registro,ip',
            'direccion'         => 'required|in:entrante,saliente,ambas',
            'proposito'         => 'nullable|in:registro_ucm,saliente_cobranza,saliente_avisos,saliente_anuncio,saliente_corte',
            'host'              => ['required', 'string', 'max:255', function ($attr, $valor, $fail) {
                if (! \App\Modules\Core\Voice\TextoAsterisk::hostValido(trim((string) $valor))) {
                    $fail('Escribe solo el nombre del servidor o su IP, sin «sip:», puerto ni espacios (por ejemplo, sip.proveedor.mx).');
                }
            }],
            'puerto'            => 'nullable|integer|min:1|max:65535',
            'usuario'           => ['nullable', 'required_if:tipo,registro', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-+*#!~%&=@]+$/'],
            // Al editar, vacía = se queda la que tenía; solo se exige si no tenía ninguna.
            'secret'            => [
                'nullable', 'string', 'min:4',
                \Illuminate\Validation\Rule::requiredIf(fn () => $request->input('tipo') === 'registro' && empty($troncal->getAttributes()['secret'] ?? null)),
            ],
            'contexto'          => ['nullable', 'string', 'max:100', $this->reglaContexto($troncal)],
            'did'               => 'nullable|string|max:50',
            'grupo_entrante_id' => ['exclude_if:direccion,saliente', 'nullable', 'bail', 'integer', 'exists:voip_grupos_timbrado,id', $this->reglaGrupoActivo($troncal)],
            'codecs'            => 'nullable|string|max:100',
            'transporte'        => 'nullable|string|max:100',
            'activo'            => 'nullable|boolean',
        ], self::MENSAJES);

        // No sobreescribir el secret cifrado si llega vacío
        if (empty($data['secret'])) {
            unset($data['secret']);
        }

        $data = self::sinVacios($data);

        // Detectar cambios en campos que afectan Asterisk (ANTES de update, pues update() sincroniza originals)
        $asteriskKeys   = ['host', 'puerto', 'usuario', 'tipo', 'codecs', 'transporte'];
        // Escribir la contraseña siempre vuelve a aplicar la troncal (quien la reescribe quiere que se pruebe),
        // pero solo una contraseña DISTINTA hace registrar de nuevo a una troncal que ya está registrada.
        $secretoNuevo   = isset($data['secret']) && $data['secret'] !== $troncal->secret_plain;
        $cambioAsterisk = isset($data['secret']);
        if (! $cambioAsterisk) {
            foreach ($asteriskKeys as $campo) {
                if (isset($data[$campo]) && (string) $troncal->$campo !== (string) $data[$campo]) {
                    $cambioAsterisk = true;
                    break;
                }
            }
        }

        $estabaActiva = (bool) $troncal->activo;
        $troncal->update(self::sinGrupoSiSoloSale($data, $troncal));
        $this->generarDialplan();

        // Se toca Asterisk si cambió algo que él usa, si se prendió o apagó, o si la troncal
        // activa todavía no estaba en Asterisk (antes eso solo pasaba con «Provisionar»).
        $troncal->refresh();
        $asterisk = null;
        if ($cambioAsterisk || $estabaActiva !== (bool) $troncal->activo || ($troncal->activo && ! $troncal->provisionado_at)) {
            $asterisk = $this->aplicar($troncal, $secretoNuevo);
            if ($asterisk['estado'] === 'error' && $troncal->activo) {
                $troncal->update(['provisionado_at' => null]);
            }
        }

        return $this->respuesta($troncal, $asterisk);
    }

    public function destroy(Troncal $troncal): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.delete')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // Siempre se quita de Asterisk (aunque aquí dijera «sin provisionar»: pudo quedar ahí
        // de antes) y se avisa si no se pudo, en vez de callarlo.
        $asterisk = null;
        try {
            $asterisk = $this->provisioner->desprovisionar($troncal);
        } catch (\Throwable $e) {
            Log::warning("VoIP: no se pudo quitar {$troncal->nombre} de Asterisk al eliminarla: {$e->getMessage()}");
            $asterisk = ['estado' => 'error', 'mensaje' => $e->getMessage()];
        }

        $troncal->delete();
        $this->generarDialplan();

        return response()->json(['ok' => true, 'asterisk' => $asterisk]);
    }

    // ── Provisión ────────────────────────────────────────────────────────────

    public function provisionar(Troncal $troncal): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.provision')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $this->generarDialplan();
        $asterisk = $this->aplicar($troncal);
        if ($asterisk['estado'] === 'error') {
            $actual = $troncal->fresh();
            if ($actual === null) {
                return $this->yaNoExiste();
            }

            return response()->json(['ok' => false, 'error' => $asterisk['mensaje'], 'asterisk' => $asterisk,
                'estado' => $this->estados->de([$actual])[$actual->id]], 500);
        }

        return $this->respuesta($troncal, $asterisk);
    }

    public function desprovisionar(Troncal $troncal): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.provision')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        try {
            return response()->json(['ok' => true, 'asterisk' => $this->provisioner->desprovisionar($troncal)]);
        } catch (\Throwable $e) {
            Log::error("VoIP: error desprovisionando {$troncal->nombre}: {$e->getMessage()}");
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function toggle(Troncal $troncal): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.edit')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $troncal->update(['activo' => ! $troncal->activo]);

        // Antes solo cambiaba el interruptor en MegaISP: la troncal seguía registrada en
        // Asterisk y recibiendo llamadas aunque aquí se viera apagada.
        $asterisk = $this->aplicar($troncal);
        $this->generarDialplan();

        $respuesta = $this->respuesta($troncal, $asterisk);
        if ($respuesta->status() !== 200) {
            return $respuesta;   // otra persona la eliminó mientras tanto
        }
        $r = $respuesta->getData(true);

        // La pantalla anterior leía estas llaves sueltas.
        return response()->json($r + [
            'activo'          => $r['troncal']['activo'],
            'provisionado_at' => $r['troncal']['provisionado_at'],
            'warning'         => $asterisk['estado'] === 'error' ? $asterisk['mensaje'] : null,
        ]);
    }

    // ── Tests de conectividad ─────────────────────────────────────────────────

    // ── Diagnóstico de llamadas ───────────────────────────────────────────────
    // Lo que en prod no se puede mirar en la consola de Asterisk, en texto para copiar.

    public function diagnostico(\App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas $diag): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.test')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return response()->json(['texto' => $diag->informe(), 'grabando_desde' => $diag->grabandoDesde()]);
    }

    public function diagnosticoGrabar(Request $request, \App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas $diag): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.test')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $accion = $request->validate(['accion' => 'required|in:iniciar,detener'])['accion'];

        if ($accion === 'iniciar') {
            $diag->grabar();

            return response()->json(['ok' => true, 'grabando_desde' => $diag->grabandoDesde()]);
        }

        $diag->detener();

        return response()->json(['ok' => true, 'grabando_desde' => null, 'texto' => $diag->informe()]);
    }

    private function generarDialplan(): void
    {
        try {
            $this->generator->regenerar();
        } catch (\Throwable $e) {
            Log::warning("VoIP: error regenerando dialplan: {$e->getMessage()}");
        }
    }

    public function probarConexion(): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.test')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $host  = config('voip.ari_host');
        $port  = config('voip.ari_port', 8088);
        $user  = config('voip.ari_user');
        $pass  = config('voip.ari_pass');

        try {
            $resp = Http::withBasicAuth($user, $pass)
                ->timeout(5)
                ->get("http://{$host}:{$port}/ari/asterisk/info");

            return response()->json([
                'ok'      => $resp->successful(),
                'status'  => $resp->status(),
                'version' => $resp->json('system.version') ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function verificarTroncal(Troncal $troncal): JsonResponse
    {
        if (! auth()->user()->can('voip.troncales.test')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        try {
            $result = Cache::remember("voip_reg_{$troncal->id}", 10, fn () =>
                $this->provisioner->verificarRegistro($troncal)
            );
            return response()->json($result);
        } catch (\Throwable $e) {
            Cache::forget("voip_reg_{$troncal->id}");
            Log::error("VoIP: verificarTroncal {$troncal->nombre}: {$e->getMessage()}");
            return response()->json([
                'ok'         => false,
                'status'     => 'Error',
                'server'     => $troncal->host,
                'expires'    => null,
                'last_error' => $e->getMessage(),
            ], 500);
        }
    }
}
