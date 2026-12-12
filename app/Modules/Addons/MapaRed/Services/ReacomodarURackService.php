<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * #2789 — reacomodo de U de UN rack, portátil (no usa ids de un entorno). Apila los equipos del rack en su orden actual
 * (rack_u, luego id), de arriba abajo y sin huecos, cada uno con las U que pide su disposición (ODF con cuadrícula:
 * las de sus filas, en modo buffer con sus franjas de colores; el resto, su alto actual). Solo toca rack_u/alto_u.
 * Si no caben en la capacidad del rack no escribe nada. Solo se acomoda un rack que tenga algún ODF por buffer.
 */
class ReacomodarURackService
{
    /** @return array{estado:string, motivo:?string, capacidad:int, usadas:int, equipos:array<int,array>} estado: cambia|sin_cambio|omitido|no_cabe */
    public function propuesta(MapaRedDevice $rack, bool $soloOdf = false): array
    {
        $capacidad = DisposicionRack::capacidad($rack);
        $hijos = MapaRedDevice::where('parent_id', $rack->id)->get()
            ->sortBy(fn ($h) => [$h->rack_u === null ? PHP_INT_MAX : (int) $h->rack_u, (int) $h->id])->values();
        $res = ['estado' => 'sin_cambio', 'motivo' => null, 'capacidad' => $capacidad, 'usadas' => 0, 'equipos' => []];
        if (! $hijos->contains(fn ($h) => $this->esOdfBuffer($h))) {
            $res['estado'] = 'omitido';
            $res['motivo'] = 'el rack no tiene ODF por buffer';

            return $res;
        }
        // #2792: con $soloOdf los demás equipos (switches, OLT…) conservan su U y los ODF se apilan en los huecos libres.
        $ocupadas = [];
        if ($soloOdf) {
            foreach ($hijos as $h) {
                if ($h->type !== 'organizer' && $h->rack_u !== null) {
                    for ($k = 0, $n = max(1, (int) $h->alto_u); $k < $n; $k++) {
                        $ocupadas[(int) $h->rack_u + $k] = true;
                    }
                }
            }
        }
        $u = 1;
        $maxU = 0;
        foreach ($hijos as $h) {
            if ($soloOdf && $h->type !== 'organizer') {
                $maxU = max($maxU, $h->rack_u === null ? 0 : (int) $h->rack_u + max(1, (int) $h->alto_u) - 1);

                continue;
            }
            $alto = $this->altoPedido($h);
            if ($soloOdf) {
                while (collect(range($u, $u + $alto - 1))->contains(fn ($x) => isset($ocupadas[$x]))) {
                    $u++;
                }
                for ($k = 0; $k < $alto; $k++) {
                    $ocupadas[$u + $k] = true;
                }
            }
            $res['equipos'][(int) $h->id] = [
                'nombre' => (string) $h->name, 'rack_u_antes' => $h->rack_u, 'alto_u_antes' => $h->alto_u, 'rack_u' => $u, 'alto_u' => $alto,
            ];
            if ($h->rack_u === null || (int) $h->rack_u !== $u || (int) $h->alto_u !== $alto) {
                $res['estado'] = 'cambia';
            }
            $u += $alto;
        }
        $res['usadas'] = max($u - 1, $maxU, $soloOdf && $ocupadas ? max(array_keys($ocupadas)) : 0);
        if ($res['usadas'] > $capacidad) {
            $res['estado'] = 'no_cabe';
            $res['motivo'] = "piden {$res['usadas']}U y el rack tiene {$capacidad}U";
        }

        return $res;
    }

    /** Escribe (con respaldo JSON previo). Devuelve ['archivo' => ruta|null, 'error' => ?string, 'equipos' => [id => rack_u/alto_u]]. */
    public function aplicar(MapaRedDevice $rack, bool $soloOdf = false): array
    {
        $p = $this->propuesta($rack, $soloOdf);
        if ($p['estado'] === 'no_cabe') {
            return ['archivo' => null, 'error' => 'No se escribió nada: '.$p['motivo'], 'equipos' => []];
        }
        if ($p['estado'] !== 'cambia') {
            return ['archivo' => null, 'error' => null, 'equipos' => []];
        }
        $dir = storage_path('app/mapared/respaldos');
        File::ensureDirectoryExists($dir);
        $archivo = $dir.'/reacomodo-u-'.now()->format('Ymd-His').'-'.(int) $rack->id.'.json';
        File::put($archivo, json_encode([
            'creado' => now()->toDateTimeString(), 'rack' => (int) $rack->id,
            'equipos' => collect($p['equipos'])->map(fn ($x, $id) => ['id' => $id, 'rack_u' => $x['rack_u_antes'], 'alto_u' => $x['alto_u_antes']])->values()->all(),
        ], JSON_PRETTY_PRINT));

        $hechos = [];
        DB::transaction(function () use ($p, &$hechos) {
            foreach ($p['equipos'] as $id => $x) {
                if ($x['rack_u_antes'] === $x['rack_u'] && (int) $x['alto_u_antes'] === $x['alto_u']) {
                    continue;
                }
                $e = MapaRedDevice::find($id);
                $antes = ['rack_u' => $e->rack_u, 'alto_u' => $e->alto_u];
                $e->forceFill(['rack_u' => $x['rack_u'], 'alto_u' => $x['alto_u']])->save();
                MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $id, 'rack_u', $antes, ['rack_u' => $x['rack_u'], 'alto_u' => $x['alto_u']]);
                $hechos[$id] = "U {$x['rack_u']} · {$x['alto_u']}U";
            }
        });

        return ['archivo' => $archivo, 'error' => null, 'equipos' => $hechos];
    }

    public function deshacer(string $archivo): array
    {
        if (! File::exists($archivo)) {
            return ['error' => "No existe el respaldo {$archivo}", 'equipos' => []];
        }
        $json = json_decode(File::get($archivo), true);
        if (! is_array($json) || ! isset($json['equipos'])) {
            return ['error' => 'Respaldo ilegible', 'equipos' => []];
        }
        $res = [];
        DB::transaction(function () use ($json, &$res) {
            foreach ($json['equipos'] as $r) {
                $e = MapaRedDevice::find($r['id'] ?? 0);
                if (! $e) {
                    $res[$r['id'] ?? 0] = 'omitido: el equipo ya no existe';

                    continue;
                }
                $antes = ['rack_u' => $e->rack_u, 'alto_u' => $e->alto_u];
                $e->forceFill(['rack_u' => $r['rack_u'], 'alto_u' => $r['alto_u']])->save();
                MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $e->id, 'rack_u', $antes, ['rack_u' => $r['rack_u'], 'alto_u' => $r['alto_u']]);
                $res[$e->id] = 'restaurado';
            }
        });

        return ['error' => null, 'equipos' => $res];
    }

    private function esOdfBuffer(MapaRedDevice $e): bool
    {
        $d = is_array($e->data) ? $e->data : [];

        return $e->type === 'organizer' && ! empty($d['cuadricula']) && ! empty($d['buffer12']) && (int) ($d['columns'] ?? 0) === 12;
    }

    private function altoPedido(MapaRedDevice $e): int
    {
        $d = is_array($e->data) ? $e->data : [];
        if ($e->type === 'organizer' && ! empty($d['cuadricula']) && (int) ($d['rows'] ?? 0) > 0 && (int) ($d['columns'] ?? 0) > 0) {
            return DisposicionRack::uParaCuadricula((int) $d['rows'], (int) $d['columns'], ! empty($d['buffer12']), ($d['fibras_abajo'] ?? true) !== false);
        }

        return (int) DisposicionRack::alto($e);
    }
}
