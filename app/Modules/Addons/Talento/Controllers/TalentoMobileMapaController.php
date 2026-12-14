<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoHallazgoCategoria;
use App\Modules\Addons\Talento\Services\CarpetasCampoService;
use App\Modules\Addons\Talento\Services\EvidenciaFotoCalidad;
use App\Modules\Addons\Talento\Services\GrabacionRecorridoService;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use App\Modules\Addons\Talento\Support\HechoEn;
use App\Modules\Addons\Talento\Support\PermisosApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Pestaña «Mapa» de la app (19-nov-2026): la red para ver, las órdenes de la persona como pines y las
 * carpetas de pines que envía al encargado. Todo es solo de la persona en sesión, y solo para planta
 * externa y su supervisor (MapaCampoService::veMapa).
 */
class TalentoMobileMapaController extends Controller
{
    public function __construct(private MapaCampoService $mapa, private CarpetasCampoService $carpetas) {}

    /** GET /talento/api/mapa/red?version= — con la versión que ya tiene la app, solo confirma que no cambió. */
    public function red(Request $request)
    {
        // 12-dic-2026: la red también la piden los vendedores para la pestaña «Cobertura» (MapaCampoService::veCobertura).
        $colaborador = $this->colaborador($request, cobertura: true);
        // 10-dic-2026: cada quien recibe solo la red que le toca (MapaCampoService::redPara).
        $red = $this->mapa->redPara($request->user(), $colaborador);
        $version = $red['version'];
        if ($request->query('version') === $version) {
            return response()->json(['version' => $version, 'sin_cambios' => true]);
        }

        // Son ~1 MB de JSON y ~220 KB comprimido; el servidor web no comprime JSON, así que se hace aquí.
        $json = json_encode($red);
        if (str_contains((string) $request->header('Accept-Encoding'), 'gzip')) {
            return response(gzencode($json, 6), 200, [
                'Content-Type' => 'application/json', 'Content-Encoding' => 'gzip', 'Vary' => 'Accept-Encoding',
            ]);
        }

        return response($json, 200, ['Content-Type' => 'application/json']);
    }

    /** GET /talento/api/mapa/ordenes */
    public function ordenes(Request $request)
    {
        $this->colaborador($request);

        return response()->json($this->mapa->ordenesDe($request->user()));
    }

    /** GET /talento/api/carpetas */
    public function carpetas(Request $request)
    {
        $colaborador = $this->colaborador($request);

        return response()->json([
            'carpetas' => $this->carpetas->lista($colaborador),
            // 2-dic-2026 (jefe de planta externa): las de su jefe y las de sus órdenes, sin poder cambiarlas.
            'del_area' => $this->carpetas->delArea($colaborador),
        ]);
    }

    /**
     * GET /talento/api/carpetas/archivadas — 27-nov-2026: las que se mandaron al archivo. Ruta aparte para que el modo
     * sin señal de la app no le sume las carpetas nuevas que todavía no suben (eso lo hace con GET /carpetas).
     */
    public function archivadas(Request $request)
    {
        return response()->json(['carpetas' => $this->carpetas->archivadas($this->colaborador($request))]);
    }

    /** PATCH /talento/api/carpetas/{id} {titulo} — 27-nov-2026 (jefe de planta externa): cambiarle el nombre. */
    public function renombrar(Request $request, int $id)
    {
        $carpeta = $this->suya($request, $id);
        $data = $request->validate(['titulo' => 'required|string|max:160'], [
            'titulo.required' => 'Escribe el nombre de la carpeta.',
        ]);
        abort_if(trim($data['titulo']) === '', 422, 'Escribe el nombre de la carpeta.');
        $this->carpetas->renombrar($carpeta, $data['titulo'], $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /**
     * POST /talento/api/carpetas/{id}/archivar — 27-nov-2026 (jefe de planta externa): «que quede inactiva pero en el
     * historial». Sale de «Mis carpetas» y del mapa; nada se borra.
     */
    public function archivar(Request $request, int $id)
    {
        $carpeta = $this->suya($request, $id);
        $this->carpetas->archivar($carpeta, $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /** POST /talento/api/carpetas/{id}/desarchivar — vuelve a «Mis carpetas». */
    public function desarchivar(Request $request, int $id)
    {
        $carpeta = $this->suya($request, $id);
        $this->carpetas->desarchivar($carpeta, $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /**
     * POST /talento/api/carpetas/{id}/completar — 3-dic-2026 (jefe de planta externa: «no eliminar, pero que salgan
     * como completadas»). Pasa a «Completadas» con sus pines y órdenes; nada se borra. La que ya tiene todo cerrado
     * sale completada sola, sin esto.
     */
    public function completar(Request $request, int $id)
    {
        $carpeta = $this->suya($request, $id);
        abort_if($carpeta->archivada_at !== null, 422, 'La carpeta está archivada; sácala del archivo primero.');
        $this->carpetas->completar($carpeta, $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /** POST /talento/api/carpetas/{id}/reabrir — vuelve a recibir pines. */
    public function reabrir(Request $request, int $id)
    {
        $carpeta = $this->suya($request, $id);
        $this->carpetas->reabrir($carpeta, $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /** GET /talento/api/carpetas/categorias — con su carpeta (`grupo`), que la app muestra primero (25-nov-2026). */
    public function categorias(Request $request)
    {
        $this->colaborador($request);

        return response()->json([
            'categorias' => TalentoHallazgoCategoria::where('activo', true)->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre', 'grupo']),
        ]);
    }

    /** POST /talento/api/carpetas {titulo?} */
    public function crear(Request $request)
    {
        $colaborador = $this->colaborador($request);
        $data = $request->validate(['titulo' => 'nullable|string|max:160']);
        $carpeta = $this->carpetas->crear($colaborador, $data['titulo'] ?? null, $request->user(), HechoEn::de($request));

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta)], 201);
    }

    /** POST /talento/api/carpetas/{id}/pines (multipart: lat, lng, precision_m?, categoria_id, descripcion, foto, foto_lat?, foto_lng?) */
    public function agregarPin(Request $request, int $id)
    {
        $carpeta = $this->borrador($request, $id);
        abort_if($carpeta->completada_at !== null, 422, 'La carpeta está completada; reábrela para agregarle pines.');
        $data = $request->validate([
            'lat'          => 'required|numeric|between:-90,90',
            'lng'          => 'required|numeric|between:-180,180',
            'precision_m'  => 'nullable|numeric|min:0',
            'categoria_id' => ['required', 'integer', Rule::exists('talento_hallazgo_categorias', 'id')->where('activo', true)],
            'descripcion'  => 'required|string|min:3|max:2000',
            // 4-dic-2026 (David): el pin no se guarda sin su foto. 10-dic-2026: salvo el jefe de planta externa, que saca
            // las órdenes desde donde esté y no siempre está en campo para tomarla (PermisosApp::pinSinFoto).
            'foto'         => [PermisosApp::pinSinFoto($request->user()) ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:30720'],
            // 4-dic-2026 (1.56): dónde estaba el teléfono al tomar la foto (el pin se pone donde se toca el mapa).
            'foto_lat'     => 'nullable|numeric|between:-90,90',
            'foto_lng'     => 'nullable|numeric|between:-180,180',
        ], [
            'categoria_id.required' => 'Elige qué encontraste.',
            'descripcion.required'  => 'Escribe qué está mal.',
            'descripcion.min'       => 'Escribe qué está mal (al menos 3 letras).',
            'foto.required'         => 'Toma la foto del pin: sin foto no se guarda.',
        ]);

        // 4-dic-2026: la foto oscura, tapada o movida no se guarda (ni el pin), igual que la evidencia de las órdenes
        // (mismo interruptor y mínimos): se toma otra.
        if (EvidenciaFotoCalidad::rechazoActivo() && $request->hasFile('foto')
            && ($motivo = (new EvidenciaFotoCalidad())->motivoRechazo((string) $request->file('foto')->getRealPath()))) {
            return response()->json([
                'message' => ($motivo === 'oscura'
                    ? 'La foto salió muy oscura y no sirve. Prende la linterna o busca más luz y tómala otra vez.'
                    : 'La foto salió movida, borrosa o tapada y no sirve. Detén el teléfono quieto, enfoca y tómala otra vez.'),
                'code'    => 'FOTO_NO_SIRVE',
                'motivo'  => $motivo,
            ], 422);
        }

        try {
            $pin = $this->carpetas->agregarPin($carpeta, $data + ['capturado_at' => HechoEn::de($request)], $request->file('foto'), $request->user());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh()), 'pin_id' => $pin->id], 201);
    }

    /** DELETE /talento/api/carpetas/{id}/pines/{pinId} */
    public function quitarPin(Request $request, int $id, int $pinId)
    {
        $carpeta = $this->borrador($request, $id);
        $pin = $carpeta->hallazgos()->whereKey($pinId)->firstOrFail();
        // 23-nov-2026: el encargado ya puede sacar la orden de su propio pin sin enviar la carpeta.
        abort_if($pin->estado !== 'pendiente', 422, 'Ese pin ya tiene orden o se descartó; ya no se puede quitar.');
        $pin->fill(['updated_by' => $request->user()->id])->save();
        $pin->delete();

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /** POST /talento/api/carpetas/{id}/enviar */
    public function enviar(Request $request, int $id)
    {
        $carpeta = $this->borrador($request, $id);
        if ($error = $this->carpetas->enviar($carpeta, $request->user())) {
            return response()->json(['message' => $error], 422);
        }

        return response()->json(['message' => 'Carpeta enviada al encargado.', 'carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /**
     * POST /talento/api/carpetas/{id}/puntos {puntos: [[lat, lng, t, precisión?], …], grabando: bool} (#1313).
     * Llega también después de enviar la carpeta: sin señal, la última tanda puede subir más tarde.
     */
    public function puntos(Request $request, int $id, GrabacionRecorridoService $grabacion)
    {
        $carpeta = $this->carpetas->carpetaDe($this->colaborador($request), $id);
        abort_unless($carpeta, 404, 'Carpeta no encontrada.');
        $data = $request->validate([
            'puntos'   => 'present|array|max:' . GrabacionRecorridoService::MAX_PUNTOS_POR_ENVIO,
            'grabando' => 'required|boolean',
        ]);
        $r = $grabacion->agregar($carpeta, $data['puntos'], (bool) $data['grabando']);
        $carpeta->refresh();

        return response()->json($r + [
            'puntos'      => $carpeta->puntos_total,
            'distancia_m' => $carpeta->distancia_m,
            'paradas'     => count($carpeta->paradas ?? []),
        ]);
    }

    /**
     * POST /talento/api/carpetas/{id}/ruta {puntos: [[lat, lng], …]} (26-nov-2026, pedido del jefe de planta externa): la
     * ruta que dibuja en su carpeta para que su gente la siga, p. ej. por dónde tender la fibra; se mide al guardar. Sin
     * puntos la quita. Se puede cambiar aunque la carpeta ya se haya mandado.
     */
    public function ruta(Request $request, int $id)
    {
        $carpeta = $this->carpetas->carpetaDe($this->colaborador($request), $id);
        abort_unless($carpeta, 404, 'Carpeta no encontrada.');
        $data = $this->validarPuntos($request, false);
        $this->carpetas->trazarRuta($carpeta, $data['puntos'], $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /**
     * POST /talento/api/carpetas/{id}/rutas {puntos, nombre?} (4-dic-2026, jefe de planta externa: «varias rutas
     * dentro de la misma carpeta»): una ruta más, con su propia orden después.
     */
    public function agregarRuta(Request $request, int $id)
    {
        $carpeta = $this->carpetas->carpetaDe($this->colaborador($request), $id);
        abort_unless($carpeta, 404, 'Carpeta no encontrada.');
        $data = $this->validarPuntos($request, true);
        $ruta = $this->carpetas->agregarRuta($carpeta, $data['puntos'], $request->user(), $data['nombre'] ?? null);
        if (is_string($ruta)) {
            return response()->json(['message' => $ruta], 422);
        }

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh()), 'ruta_id' => $ruta->id], 201);
    }

    /** PUT /talento/api/carpetas/{id}/rutas/{rutaId} {puntos}: cambiar por dónde va esa ruta. */
    public function cambiarRuta(Request $request, int $id, int $rutaId)
    {
        [$carpeta, $ruta] = $this->rutaDe($request, $id, $rutaId);
        $this->carpetas->cambiarRuta($ruta, $this->validarPuntos($request, true)['puntos'], $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /** DELETE /talento/api/carpetas/{id}/rutas/{rutaId}: quitarla; su orden se queda como estaba. */
    public function quitarRuta(Request $request, int $id, int $rutaId)
    {
        [$carpeta, $ruta] = $this->rutaDe($request, $id, $rutaId);
        $this->carpetas->quitarRuta($ruta, $request->user());

        return response()->json(['carpeta' => $this->carpetas->resumen($carpeta->fresh())]);
    }

    /** @return array{0: \App\Modules\Addons\Talento\Models\TalentoRecorrido, 1: \App\Modules\Addons\Talento\Models\TalentoCarpetaRuta} */
    private function rutaDe(Request $request, int $id, int $rutaId): array
    {
        $carpeta = $this->carpetas->carpetaDe($this->colaborador($request), $id);
        abort_unless($carpeta, 404, 'Carpeta no encontrada.');
        $ruta = $this->carpetas->rutaDe($carpeta, $rutaId);
        abort_unless($ruta, 404, 'Esa ruta ya no está en la carpeta.');

        return [$carpeta, $ruta];
    }

    /** Los puntos [lat, lng] de una ruta dibujada; con $minDos, que sí sea una ruta (la vieja con [] la quita). */
    private function validarPuntos(Request $request, bool $minDos): array
    {
        return $request->validate([
            'puntos'     => ($minDos ? 'required|array|min:2' : 'present|array') . '|max:' . CarpetasCampoService::MAX_PUNTOS_RUTA,
            'puntos.*'   => 'array|size:2',
            'puntos.*.0' => 'required|numeric|between:-90,90',
            'puntos.*.1' => 'required|numeric|between:-180,180',
            'nombre'     => 'nullable|string|max:120',
        ], [
            'puntos.max'      => 'La ruta tiene demasiados puntos (máximo ' . CarpetasCampoService::MAX_PUNTOS_RUTA . ').',
            'puntos.min'      => 'Toca al menos dos puntos en el mapa para la ruta.',
            'puntos.required' => 'Toca al menos dos puntos en el mapa para la ruta.',
        ]);
    }

    /** POST /talento/api/aviso-ubicacion {version} (#1314): queda quién aceptó el aviso y cuándo. */
    public function aceptarAviso(Request $request)
    {
        $this->colaborador($request);
        $data = $request->validate(['version' => 'required|integer|min:1|max:1000']);
        DB::table('talento_avisos_ubicacion')->insertOrIgnore([
            'user_id' => $request->user()->id, 'version' => $data['version'],
            'aceptado_at' => HechoEn::de($request) ?? now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    private function colaborador(Request $request, bool $cobertura = false): TalentoColaborador
    {
        $colaborador = TalentoColaborador::where('user_id', $request->user()->id)->where('status', 'active')->first();
        abort_unless($colaborador, 403, 'Sin perfil de colaborador activo.');
        if ($cobertura) {
            abort_unless($this->mapa->veCobertura($request->user(), $colaborador), 403, 'La cobertura es para vendedores y planta externa.');
        } else {
            abort_unless($this->mapa->veMapa($request->user(), $colaborador), 403, 'El mapa es solo para planta externa.');
        }

        return $colaborador;
    }

    /** Una carpeta de quien está en sesión; la de otra persona no se encuentra. */
    private function suya(Request $request, int $id)
    {
        $carpeta = $this->carpetas->carpetaDe($this->colaborador($request), $id);
        abort_unless($carpeta, 404, 'Carpeta no encontrada.');

        return $carpeta;
    }

    private function borrador(Request $request, int $id)
    {
        $carpeta = $this->suya($request, $id);
        abort_if($carpeta->archivada_at !== null, 422, 'La carpeta está archivada; sácala del archivo para cambiarla.');
        abort_unless($carpeta->esBorrador(), 422, 'La carpeta ya se envió; ya no se le pueden cambiar pines.');

        return $carpeta;
    }
}
