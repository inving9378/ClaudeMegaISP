<?php

namespace App\Modules\Addons\PortalCliente\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ClientInvoiceCfdi;
use App\Modules\Addons\PortalCliente\Controllers\Concerns\PortalAccountRateLimiting;
use App\Modules\Addons\PortalCliente\Models\AppLlave;
use App\Modules\Addons\PortalCliente\Models\AppPromocion;
use App\Modules\Addons\PortalCliente\Models\PortalClient;
use App\Modules\Addons\PortalCliente\Services\AudienciaCliente;
use App\Modules\Addons\PortalCliente\Services\CredencialesPortal;
use App\Modules\Addons\PortalCliente\Services\PortalClientScope;
use App\Modules\Addons\PortalCliente\Support\EstadoFactura;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * API de la app de clientes «Mi Meganet» 2.0 (19-dic-2026): pantallas propias en vez de abrir el portal.
 * Contrato con la app: docs/portal-cliente/app-clientes-api.md. Todo se filtra por el cliente de la llave
 * (PortalClientScope), igual que el portal.
 */
class AppClienteController extends Controller
{
    use PortalAccountRateLimiting;

    /** Segundos que vive el enlace de un solo uso para abrir el portal ya con sesión. */
    public const ENLACE_SEGUNDOS = 120;

    private const SERVICIOS = [
        'internet'      => ['client_internet_services', 'internet_id', 'internets'],
        'telefonia'     => ['client_voz_services', 'voz_id', 'voises'],
        'paquete'       => ['client_bundle_services', 'bundle_id', 'bundles'],
        'personalizado' => ['client_custom_services', 'custom_id', 'customs'],
    ];

    public function __construct(private AudienciaCliente $audiencia)
    {
    }

    public function entrar(Request $request, CredencialesPortal $credenciales): JsonResponse
    {
        $data = $request->validate([
            'identificador' => ['required', 'string', 'max:191'],
            'contrasena'    => ['required', 'string', 'max:191'],
            'dispositivo'   => ['nullable', 'string', 'max:120'],
        ], [
            'identificador.required' => 'Escribe tu número de cliente, usuario o correo.',
            'contrasena.required'    => 'Escribe tu contraseña.',
        ]);

        $key = 'portal-app-login:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Demasiados intentos. Intenta en ' . RateLimiter::availableIn($key) . ' segundos.'], 429);
        }

        $cmi = $credenciales->cuenta($data['identificador']);
        // El límite por cuenta es el mismo del portal: los intentos de la web y de la app suman juntos.
        $accountKey = $this->accountRateLimitKey('portal-login-cuenta', $cmi, $data['identificador']);
        if (RateLimiter::tooManyAttempts($accountKey, 10)) {
            return response()->json(['message' => 'Demasiados intentos para esta cuenta. Intenta en ' . RateLimiter::availableIn($accountKey) . ' segundos.'], 429);
        }

        [$ok, $rehash] = $credenciales->verificar($cmi, (string) $data['contrasena']);
        if (! $ok || ! $cmi->client_id) {
            RateLimiter::hit($key, 60);
            $this->hitAccountRateLimiter($accountKey, 'app-login');
            $mensaje = 'Datos incorrectos. Revisa tu número de cliente o correo y tu contraseña.';

            return response()->json(['message' => $mensaje, 'errors' => ['identificador' => [$mensaje]]], 422);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($accountKey);
        $credenciales->alEntrar($cmi, (string) $data['contrasena'], $rehash);
        $llave = AppLlave::emitir($cmi->fresh(), $data['dispositivo'] ?? null);

        return response()->json([
            'token'   => $llave,
            'cliente' => ['numero' => (int) $cmi->client_id, 'nombre' => $this->nombre($cmi)],
        ]);
    }

    public function salir(Request $request): JsonResponse
    {
        $request->attributes->get('portal_app_llave')?->delete();

        return response()->json(['ok' => true]);
    }

    public function inicio(Request $request): JsonResponse
    {
        $cmi = $this->cliente();
        $clientId = PortalClientScope::clientId();
        $perfil = $this->audiencia->perfil($cmi);
        $vencidas = $this->audiencia->vencidas($clientId);
        $segmentos = $this->audiencia->segmentos();

        $plan = DB::table('client_internet_services as cis')
            ->join('internets as i', 'i.id', 'cis.internet_id')
            ->where('cis.client_id', $clientId)
            ->whereNotIn('cis.estado', AudienciaCliente::SERVICIO_FUERA)
            ->orderByDesc('cis.id')
            ->first(['i.title', 'i.download_speed', 'i.upload_speed', 'cis.estado']);

        $saldo = DB::table('balances')->where('balanceable_id', $clientId)
            ->where('balanceable_type', 'App\\Models\\Client')->value('amount') ?? 0;

        $ci = DB::table('company_information')->first(['atention_client_phone', 'email']);
        $telefono = preg_replace('/\D/', '', (string) ($ci->atention_client_phone ?? '')) ?: null;

        return response()->json([
            'cliente' => [
                'numero'   => (int) $clientId,
                'nombre'   => $this->nombre($cmi),
                'segmento' => ['codigo' => $perfil['segmento'], 'nombre' => $segmentos[$perfil['segmento']] ?? $perfil['segmento']],
            ],
            'cuenta' => [
                'estado_pago' => $perfil['estado_pago'],
                'texto'       => match ($perfil['estado_pago']) {
                    'bloqueado'  => 'Tu servicio está suspendido',
                    'con_adeudo' => $vencidas['conteo'] === 1 ? 'Tienes 1 factura vencida' : "Tienes {$vencidas['conteo']} facturas vencidas",
                    default      => 'Estás al corriente',
                },
                'saldo'      => round((float) $saldo, 2),
                'vencidas'   => $vencidas,
                'fecha_pago' => $this->fechaPago($clientId),
            ],
            'plan' => $plan ? [
                'nombre' => $plan->title,
                'bajada' => $this->velocidad($plan->download_speed),
                'subida' => $this->velocidad($plan->upload_speed),
                'estado' => $plan->estado,
            ] : null,
            'promociones' => $this->promocionesPara($perfil),
            'soporte' => [
                'telefono' => $telefono,
                'whatsapp' => $telefono && strlen($telefono) === 10 ? '52' . $telefono : $telefono,
                'correo'   => $ci->email ?? null,
            ],
        ]);
    }

    public function promociones(): JsonResponse
    {
        return response()->json(['promociones' => $this->promocionesPara($this->audiencia->perfil($this->cliente()))]);
    }

    public function plan(): JsonResponse
    {
        $clientId = PortalClientScope::clientId();
        $servicios = collect();

        foreach (self::SERVICIOS as $tipo => [$tabla, $fk, $catalogo]) {
            $q = DB::table("{$tabla} as s")->leftJoin("{$catalogo} as c", 'c.id', "s.{$fk}")
                ->where('s.client_id', $clientId)->whereNotIn('s.estado', AudienciaCliente::SERVICIO_FUERA)
                ->orderByDesc('s.id');
            $campos = ['s.id', 's.price', 's.estado', 'c.title'];
            if ($tipo === 'internet') {
                array_push($campos, 'c.download_speed', 'c.upload_speed');
            }
            foreach ($q->get($campos) as $s) {
                $servicios->push([
                    'tipo'    => $tipo,
                    'nombre'  => $s->title ?: AudienciaCliente::SERVICIOS[$tipo],
                    'detalle' => $tipo === 'internet'
                        ? trim($this->velocidad($s->download_speed) . ' de bajada · ' . $this->velocidad($s->upload_speed) . ' de subida', ' ·')
                        : null,
                    'precio'  => $s->price !== null ? round((float) $s->price, 2) : null,
                    'estado'  => $s->estado,
                ]);
            }
        }

        return response()->json(['servicios' => $servicios->values(), 'fecha_pago' => $this->fechaPago($clientId)]);
    }

    public function facturas(): JsonResponse
    {
        $facturas = DB::table('client_invoices')->where('client_id', PortalClientScope::clientId())
            ->orderByRaw("COALESCE(STR_TO_DATE(document_date, '%d/%m/%Y'), '1900-01-01') DESC")->orderByDesc('id')
            ->limit(36)
            ->get(['id', 'number', 'total', 'estado', 'payment_date', 'document_date']);

        return response()->json(['facturas' => $facturas->map(fn ($f) => $this->factura($f))->values()]);
    }

    public function facturaDetalle(int $id): JsonResponse
    {
        $f = DB::table('client_invoices')->where('id', $id)->where('client_id', PortalClientScope::clientId())
            ->first(['id', 'number', 'total', 'estado', 'payment_date', 'document_date']);
        abort_unless($f, 404);

        $cfdi = class_exists(ClientInvoiceCfdi::class)
            && ClientInvoiceCfdi::where('client_invoice_id', $id)->whereNull('cancelado_at')->exists();

        return response()->json(['factura' => $this->factura($f) + ['cfdi' => $cfdi]]);
    }

    /** Enlace de un solo uso que abre el portal en el navegador ya con sesión (pagar, documentos, soporte). */
    public function enlacePortal(Request $request): JsonResponse
    {
        $data = $request->validate(['destino' => ['required', 'string', 'max:120', 'regex:#^/[A-Za-z0-9/_-]*$#']], [
            'destino.regex' => 'Esa sección del portal no existe.',
        ]);
        abort_if(str_contains($data['destino'], '//'), 422, 'Esa sección del portal no existe.');

        $codigo = Str::random(48);
        Cache::put(self::claveEnlace($codigo), [
            'cliente_portal_id' => $this->cliente()->id,
            'destino'           => $data['destino'],
        ], self::ENLACE_SEGUNDOS);

        return response()->json(['url' => route('portal.app.entrar', ['codigo' => $codigo])]);
    }

    /** GET /portal/app/entrar/{codigo} (navegador, con sesión web): gasta el enlace y abre el destino. */
    public function entrarConEnlace(Request $request, string $codigo): RedirectResponse
    {
        $datos = strlen($codigo) === 48 ? Cache::pull(self::claveEnlace($codigo)) : null;
        $cmi = $datos ? PortalClient::find($datos['cliente_portal_id']) : null;
        // Mismo montaje que trajo la petición: /portal/… o el dominio propio del portal sin prefijo.
        $base = Str::before($request->path(), 'app/entrar/');

        if (! $cmi || ! $cmi->client_id) {
            return redirect('/' . $base . 'login')->withErrors([
                'identificador' => 'El enlace de la app ya no es válido. Entra con tu número de cliente y contraseña.',
            ]);
        }

        Auth::guard('cliente')->login($cmi);
        $request->session()->regenerate();

        return redirect('/' . $base . ltrim($datos['destino'], '/'));
    }

    public static function claveEnlace(string $codigo): string
    {
        return 'portal-app-enlace:' . hash('sha256', $codigo);
    }

    private function cliente(): PortalClient
    {
        /** @var PortalClient $cmi */
        $cmi = Auth::guard('cliente')->user();

        return $cmi;
    }

    private function nombre(PortalClient $cmi): string
    {
        return $cmi->nombre_completo ?: ('Cliente ' . $cmi->client_id);
    }

    /** @param array{segmento: string, estado_pago: string, servicios: array<int, string>} $perfil */
    private function promocionesPara(array $perfil): array
    {
        return AppPromocion::vigentes()->with('imagen')->get()
            ->filter(fn (AppPromocion $p) => $p->aplicaA($perfil))
            ->map(fn (AppPromocion $p) => $p->paraApp())
            ->values()->all();
    }

    private function factura(object $f): array
    {
        $e = mb_strtolower(trim((string) $f->estado));
        [, $texto] = EstadoFactura::insignia($f->estado);

        return [
            'id'           => (int) $f->id,
            'numero'       => (string) $f->number,
            'fecha'        => $f->document_date,
            'vence'        => $f->payment_date ?: null,
            'total'        => round((float) $f->total, 2),
            'estado'       => match (true) {
                EstadoFactura::pagada($f->estado)  => 'pagada',
                EstadoFactura::parcial($f->estado) => 'parcial',
                $e === 'atrasado'                  => 'atrasada',
                $e === 'impagado', str_starts_with($e, 'pagar') => 'pendiente',
                default                            => 'otro',
            },
            'estado_texto' => $texto,
            'pagable'      => EstadoFactura::pagable($f->estado),
        ];
    }

    private function fechaPago(int $clientId): ?string
    {
        $fecha = DB::table('clients')->where('id', $clientId)->value('fecha_pago');
        try {
            return $fecha ? Carbon::parse($fecha)->locale('es')->translatedFormat('j \d\e F \d\e Y') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * El catálogo guarda kbps (102400 = 100 Mbps, 250000 = 250 Mbps): múltiplo de 1024 se divide entre 1024, si no
     * entre 1000. 0 o vacío = sin dato.
     */
    private function velocidad($valor): string
    {
        $v = trim((string) $valor);
        if ($v === '' || ! is_numeric($v)) {
            return $v;
        }
        $kbps = (int) $v;
        if ($kbps <= 0) {
            return '';
        }
        $mbps = round($kbps % 1024 === 0 ? $kbps / 1024 : $kbps / 1000, 1);

        return rtrim(rtrim(number_format($mbps, 1, '.', ''), '0'), '.') . ' Mbps';
    }
}
