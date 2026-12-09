<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedEvidencia;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Services\Fotos\FotosPrivadasService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Throwable;

/**
 * Item #2360 — pestaña «Evidencias» (caja de empalme, caja de servicio, site).
 * Disco privado, lectura solo por `archivo` con sesión; ver = mapa_red_view (URL), escribir =
 * `mapa_red.escribe:contenido-site`. Imagen real por contenido, 1600 px, miniatura 300 px,
 * ~300 KB por foto. EXIF: se conserva por ahora (opción de quitarlo ubicación: decisión de Irving).
 */
class EvidenciasController extends Controller
{
    private const MAX_ARCHIVOS = 10;
    private const MAX_KB = 10240;
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function index(string $tipo, int $id)
    {
        $this->objeto($tipo, $id);

        $items = MapaRedEvidencia::with('autor:id,name')
            ->where('tipo_objeto', $tipo)->where('objeto_id', $id)
            ->orderByDesc('id')->get()
            ->map(fn ($e) => $this->payload($e));

        return response()->json($items);
    }

    public function store(Request $request, string $tipo, int $id)
    {
        $this->objeto($tipo, $id);

        $request->validate([
            'fotos' => 'required|array|min:1|max:' . self::MAX_ARCHIVOS,
            'fotos.*' => 'required|file|max:' . self::MAX_KB,
            'tipo_evidencia' => 'nullable|in:' . implode(',', MapaRedEvidencia::TIPOS_EVIDENCIA),
            'nota' => 'nullable|string|max:255',
        ]);

        $disco = FotosPrivadasService::DISCO;
        $carpeta = "mapa-red/evidencias/{$tipo}/{$id}";
        $creadas = [];
        $rechazadas = [];

        foreach ($request->file('fotos') as $archivo) {
            $info = @getimagesize($archivo->getRealPath());
            if (! $info || ! in_array($info['mime'], self::MIMES, true)) {
                $rechazadas[] = $archivo->getClientOriginalName();
                continue;
            }
            try {
                $nombre = bin2hex(random_bytes(12));
                $path = "{$carpeta}/{$nombre}.jpg";
                $thumb = "{$carpeta}/thumb_{$nombre}.jpg";
                Storage::disk($disco)->makeDirectory($carpeta);

                $img = Image::make($archivo->getRealPath())->orientate();
                $img->resize(1600, 1600, fn ($c) => $c->aspectRatio() && $c->upsize())
                    ->save(Storage::disk($disco)->path($path), 78, 'jpg');
                Image::make(Storage::disk($disco)->path($path))
                    ->resize(300, 300, fn ($c) => $c->aspectRatio() && $c->upsize())
                    ->save(Storage::disk($disco)->path($thumb), 70, 'jpg');
            } catch (Throwable $e) {
                $rechazadas[] = $archivo->getClientOriginalName();
                continue;
            }

            $ev = MapaRedEvidencia::create([
                'tipo_objeto' => $tipo,
                'objeto_id' => $id,
                'path' => $path,
                'thumb_path' => $thumb,
                'tipo_evidencia' => $request->input('tipo_evidencia', 'antes'),
                'nota' => $request->input('nota'),
                'tamano' => Storage::disk($disco)->size($path),
                'mime' => 'image/jpeg',
                'subido_por' => auth()->id(),
            ]);
            MapaRedHistorial::registrarEdicion("evidencia:{$tipo}", $id, 'evidencia_subida', null, $ev->id);
            $creadas[] = $this->payload($ev->load('autor:id,name'));
        }

        return response()->json(['creadas' => $creadas, 'rechazadas' => $rechazadas], $creadas ? 201 : 422);
    }

    public function update(Request $request, int $evidencia)
    {
        $ev = MapaRedEvidencia::findOrFail($evidencia);
        $data = $request->validate([
            'nota' => 'nullable|string|max:255',
            'tipo_evidencia' => 'nullable|in:' . implode(',', MapaRedEvidencia::TIPOS_EVIDENCIA),
        ]);
        $ev->update(array_filter($data, fn ($v) => $v !== null) + ['nota' => $data['nota'] ?? $ev->nota]);

        return response()->json($this->payload($ev->load('autor:id,name')));
    }

    public function destroy(int $evidencia)
    {
        $ev = MapaRedEvidencia::findOrFail($evidencia);
        $ev->delete(); // borrado lógico: el archivo se conserva
        MapaRedHistorial::registrarEdicion("evidencia:{$ev->tipo_objeto}", $ev->objeto_id, 'evidencia_eliminada', $ev->id, null);

        return response()->json(['ok' => true]);
    }

    /** GET …/evidencias/{id}/archivo[?thumb=1][&descargar=1] — con sesión y permiso, deja bitácora. */
    public function archivo(Request $request, FotosPrivadasService $fotos, int $evidencia)
    {
        $ev = MapaRedEvidencia::findOrFail($evidencia);
        $path = $request->boolean('thumb') && $ev->thumb_path ? $ev->thumb_path : $ev->path;

        return $fotos->responder('mapa-red-evidencias', $path, FotosPrivadasService::DISCO, ['evidencia_id' => $ev->id]);
    }

    private function objeto(string $tipo, int $id): void
    {
        abort_unless(in_array($tipo, MapaRedEvidencia::TIPOS_OBJETO, true), 404, 'Tipo de objeto no soportado.');
        MapaRedLayer::findOrFail($id);
    }

    private function payload(MapaRedEvidencia $e): array
    {
        return [
            'id' => $e->id,
            'tipo_objeto' => $e->tipo_objeto,
            'objeto_id' => $e->objeto_id,
            'tipo_evidencia' => $e->tipo_evidencia,
            'nota' => $e->nota,
            'tamano' => $e->tamano,
            'autor' => $e->autor->name ?? null,
            'fecha' => optional($e->created_at)->toDateTimeString(),
            'url' => "/mapa-red/api/evidencias/{$e->id}/archivo",
            'url_thumb' => "/mapa-red/api/evidencias/{$e->id}/archivo?thumb=1",
        ];
    }
}
