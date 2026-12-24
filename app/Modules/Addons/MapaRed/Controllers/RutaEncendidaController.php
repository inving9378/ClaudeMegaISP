<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Illuminate\Http\Request;

/** Item #1947 — ruta encendida completa de un puerto (y #2047: hilo o zona PON), lista para pintar en el mapa (solo lectura). */
class RutaEncendidaController extends Controller
{
    public function __construct(private RutaEncendidaService $servicio)
    {
    }

    public function puerto(int $puertoId, Request $request)
    {
        return response()->json($this->servicio->porPuerto($puertoId, $request->boolean('fresco')));
    }

    public function hilo(int $hiloId, Request $request)
    {
        return response()->json($this->servicio->porHilo($hiloId, $request->boolean('fresco')));
    }

    /** Un buffer: hasta 144 hilos separados por coma. */
    public function hilos(string $ids, Request $request)
    {
        return response()->json($this->servicio->porHilos(array_slice(explode(',', $ids), 0, 144), $request->boolean('fresco')));
    }

    public function zona(string $ref, Request $request)
    {
        $site = $request->integer('site') ?: null;

        return response()->json($this->servicio->porZona($ref, $site, $request->boolean('fresco')));
    }

    /**
     * #2186 — listado (JSON o `?formato=csv`) de los clientes sin ubicación de una ruta encendida. Permiso propio en la
     * ruta: lleva nombres de clientes.
     */
    public function sinUbicacion(string $tipo, string $ref, Request $request)
    {
        abort_unless($tipo === 'zona' || preg_match($tipo === 'hilos' ? '/^\d{1,10}(,\d{1,10}){0,143}$/' : '/^\d{1,10}$/', $ref), 404);
        $ruta = match ($tipo) {
            'puerto' => $this->servicio->porPuerto((int) $ref),
            'caja' => $this->servicio->porCaja((int) $ref),
            'hilo' => $this->servicio->porHilo((int) $ref),
            'hilos' => $this->servicio->porHilos(explode(',', $ref)),
            'zona' => $this->servicio->porZona($ref, $request->integer('site') ?: null),
        };
        $lista = $this->servicio->sinUbicacion($ruta);
        if ($request->query('formato') !== 'csv') {
            return response()->json($lista)->header('Cache-Control', 'no-store');
        }

        return response()->streamDownload(function () use ($lista) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF"); // para que Excel lea los acentos
            fputcsv($f, ['Número de cliente', 'Nombre', 'Caja', 'Motivo', 'OLT · PON · zona']);
            foreach ($lista['clientes'] as $c) {
                fputcsv($f, array_map(self::celda(...), [$c['numero'], $c['nombre'], $c['caja'], $c['motivo'] ?? '', $c['pon'] ?? '']));
            }
            fclose($f);
        }, 'clientes-sin-ubicacion-'.$tipo.'-'.now()->format('Ymd-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** Un texto que empieza como fórmula no debe ejecutarse al abrir el CSV en una hoja de cálculo. */
    private static function celda(mixed $v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }

    public function pasos(int $layerId, Request $request)
    {
        $rutas = array_values(array_filter((array) $request->query('rutas', []), fn ($r) => is_string($r) && strlen($r) <= 200));

        return response()->json($this->servicio->pasosEnCaja($layerId, $rutas));
    }

    public function caja(int $layerId, Request $request)
    {
        return response()->json($this->servicio->porCaja($layerId, $request->boolean('fresco')));
    }
}
