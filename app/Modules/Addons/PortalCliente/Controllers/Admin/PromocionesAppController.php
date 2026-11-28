<?php

namespace App\Modules\Addons\PortalCliente\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Addons\PortalCliente\Models\AparienciaImagen;
use App\Modules\Addons\PortalCliente\Models\AppPromocion;
use App\Modules\Addons\PortalCliente\Services\AparienciaImagenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Configuración → Portal Cliente → Promociones de la app (25-nov-2026, plática Irving–David). Lo que se guarda aquí
 * lo ve el cliente en la app al momento: el aviso al abrir y el carrusel de abajo. Las rutas ya exigen el permiso; se
 * repite aquí como en Apariencia.
 */
class PromocionesAppController extends Controller
{
    public function __construct(private AparienciaImagenService $imagenes)
    {
    }

    public function index()
    {
        $this->exigir('ver');

        return view('addon-portal-cliente::admin.promociones');
    }

    public function lista(Request $request): JsonResponse
    {
        $this->exigir('ver');

        return response()->json([
            'promociones' => AppPromocion::with('imagen')->orderBy('orden')->orderByDesc('id')->get()
                ->map(fn (AppPromocion $p) => $this->fila($p)),
            'puede_editar' => (bool) $request->user()->can('portal-cliente.promociones.editar'),
            'imagen' => [
                'minimo' => [900, 300],
                'peso_maximo_kb' => (int) config('portalcliente.apariencia.peso_maximo_kb', 10240),
            ],
        ]);
    }

    public function guardar(Request $request, ?AppPromocion $promocion = null): JsonResponse
    {
        $this->exigir('editar');
        $datos = $request->validate([
            'titulo'   => ['required', 'string', 'max:80'],
            'texto'    => ['nullable', 'string', 'max:240'],
            'enlace'   => ['nullable', 'string', 'max:500', function ($campo, $valor, $falla) {
                if ($valor !== null && ! self::enlaceValido($valor)) {
                    $falla('El enlace debe ser una pantalla del portal (empieza con «/», p. ej. /servicios) o una liga https://.');
                }
            }],
            'desde'    => ['nullable', 'date'],
            'hasta'    => ['nullable', 'date', 'after_or_equal:desde'],
            'al_abrir' => ['boolean'],
            'activa'   => ['boolean'],
            'orden'    => ['nullable', 'integer', 'min:0', 'max:999'],
            'archivo'  => [$promocion ? 'nullable' : 'required', 'file', 'max:' . (int) config('portalcliente.apariencia.peso_maximo_kb', 10240)],
        ], [
            'archivo.required'     => 'Sube la imagen de la promoción.',
            'archivo.max'          => 'La imagen pesa demasiado: el máximo es :max KB.',
            'hasta.after_or_equal' => 'La fecha de fin no puede ser antes de la de inicio.',
        ]);

        $usuario = $request->user()->id;
        $promocion = DB::transaction(function () use ($datos, $request, $promocion, $usuario) {
            $campos = [
                'titulo'   => trim($datos['titulo']),
                'texto'    => isset($datos['texto']) ? trim($datos['texto']) ?: null : null,
                'enlace'   => isset($datos['enlace']) ? trim($datos['enlace']) ?: null : null,
                'desde'    => $datos['desde'] ?? null,
                'hasta'    => $datos['hasta'] ?? null,
                'al_abrir' => (bool) ($datos['al_abrir'] ?? false),
                'activa'   => (bool) ($datos['activa'] ?? true),
                'orden'    => (int) ($datos['orden'] ?? 0),
            ];
            $anterior = null;
            if ($request->hasFile('archivo')) {
                $campos['imagen_id'] = $this->imagenes->subir($request->file('archivo'), 'promocion', $usuario)->id;
                $anterior = $promocion?->imagen;
            }

            $promocion ??= new AppPromocion();
            $promocion->fill($campos)->save();
            // La imagen que se reemplazó ya no la usa nadie.
            if ($anterior) {
                $this->imagenes->eliminar($anterior);
            }

            return $promocion;
        });

        return response()->json([
            'message'   => 'Promoción guardada. Los clientes la ven en la app al abrirla.',
            'promocion' => $this->fila($promocion->load('imagen')),
        ]);
    }

    public function eliminar(AppPromocion $promocion): JsonResponse
    {
        $this->exigir('editar');
        DB::transaction(function () use ($promocion) {
            $imagen = $promocion->imagen;
            $promocion->delete();
            if ($imagen) {
                $this->imagenes->eliminar($imagen);
            }
        });

        return response()->json(['message' => 'Promoción borrada.']);
    }

    public function imagen(string $uuid)
    {
        $this->exigir('ver');
        abort_unless(Str::isUuid($uuid), 404);

        return $this->imagenes->respuesta(AparienciaImagen::where('uuid', $uuid)->where('tipo', 'promocion')->firstOrFail(), false);
    }

    /** Una pantalla del portal («/servicios») o una liga https. Nada de javascript:, http: ni rutas relativas. */
    public static function enlaceValido(string $enlace): bool
    {
        $enlace = trim($enlace);
        if (str_starts_with($enlace, '/')) {
            return ! str_starts_with($enlace, '//') && ! preg_match('/[\s\\\\]/', $enlace);
        }

        return (bool) filter_var($enlace, FILTER_VALIDATE_URL) && str_starts_with(strtolower($enlace), 'https://');
    }

    private function fila(AppPromocion $p): array
    {
        return [
            'id'         => $p->id,
            'titulo'     => $p->titulo,
            'texto'      => $p->texto,
            'enlace'     => $p->enlace,
            'desde'      => $p->desde?->toDateString(),
            'hasta'      => $p->hasta?->toDateString(),
            'al_abrir'   => $p->al_abrir,
            'activa'     => $p->activa,
            'orden'      => $p->orden,
            'vigente'    => $p->vigente(),
            'imagen_url' => $p->imagen ? route('admin.portal-cliente.promociones.imagen', $p->imagen->uuid) : null,
        ];
    }

    private function exigir(string $accion): void
    {
        abort_unless(auth()->user()?->can("portal-cliente.promociones.{$accion}"), 403);
    }
}
