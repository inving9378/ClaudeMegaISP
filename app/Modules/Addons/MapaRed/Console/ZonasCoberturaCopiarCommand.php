<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedCoverageArea;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #2529 (Z1) — copia las regiones «COBERTURA» del árbol (mapared_layers, dialog=region, con
 * COBERTURA en su nombre o descripción) a zonas de cobertura comercial en BORRADOR
 * (publicada=false, estado con_servicio, color y contorno de la región).
 *
 * Solo LEE mapared_layers: no mueve, no borra y no modifica las regiones originales.
 * Idempotente: una región ya copiada (origen_region_id, incluso si su zona se unió a otra y quedó
 * borrada en suave) se omite.
 */
class ZonasCoberturaCopiarCommand extends Command
{
    protected $signature = 'mapared:zonas-cobertura-copiar {--dry-run : Solo muestra lo que copiaría}';

    protected $description = 'Copia las regiones COBERTURA del árbol a zonas de cobertura en borrador (#2529)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $regiones = DB::table('mapared_layers')
            ->where('dialog', 'region')
            ->where(function ($w) {
                $w->whereRaw("UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data, '$.name')), '')) LIKE '%COBERTURA%'")
                    ->orWhereRaw("UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data, '$.description')), '')) LIKE '%COBERTURA%'");
            })
            ->orderBy('id')
            ->get(['id', 'color', 'coords', 'geom_json', 'data']);

        $yaCopiadas = MapaRedCoverageArea::withTrashed()
            ->whereIn('origen_region_id', $regiones->pluck('id'))
            ->pluck('origen_region_id')
            ->all();

        $creadas = 0;
        $omitidas = 0;
        $sinContorno = 0;

        foreach ($regiones as $r) {
            if (in_array($r->id, $yaCopiadas)) {
                $omitidas++;
                continue;
            }

            $poligono = self::poligonoDesde($r->coords ?: $r->geom_json);
            if ($poligono === null) {
                $sinContorno++;
                $this->warn("Región {$r->id}: sin contorno válido, se omite.");
                continue;
            }

            $data = json_decode($r->data ?? '', true) ?: [];
            $nombre = trim((string) ($data['name'] ?? '')) ?: 'Zona';
            $nombre = mb_substr("{$nombre} · región {$r->id}", 0, 255);
            $color = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $r->color) ? $r->color : '#1E88E5';

            if (! $dry) {
                MapaRedCoverageArea::create([
                    'nombre' => $nombre,
                    'tipo_tecnologia' => 'ftth',
                    'polygon' => $poligono,
                    'activo' => true,
                    'color' => $color,
                    'estado' => 'con_servicio',
                    'publicada' => false,
                    'origen_region_id' => $r->id,
                ]);
            }
            $creadas++;
        }

        $verbo = $dry ? 'Crearía' : 'Creó';
        $this->info("Regiones COBERTURA encontradas: {$regiones->count()}");
        $this->info("{$verbo} {$creadas} zona(s) en borrador; omitió {$omitidas} ya copiada(s)"
            .($sinContorno ? " y {$sinContorno} sin contorno" : '').'.');

        return self::SUCCESS;
    }

    /**
     * coords/geom_json de una región: [{lat,lng},...] o [[{lat,lng},...], ...] (con huecos o
     * varias partes). Devuelve un anillo [[lat,lng],...] o varias partes; null si no hay 3 puntos.
     */
    public static function poligonoDesde(?string $json): ?array
    {
        $c = json_decode($json ?? '', true);
        if (! is_array($c) || $c === []) {
            return null;
        }
        $partes = isset($c[0]['lat']) ? [$c] : $c;

        $salida = [];
        foreach ($partes as $parte) {
            if (! is_array($parte)) {
                continue;
            }
            $anillo = [];
            foreach ($parte as $p) {
                if (is_array($p) && is_numeric($p['lat'] ?? null) && is_numeric($p['lng'] ?? null)) {
                    $anillo[] = [(float) $p['lat'], (float) $p['lng']];
                }
            }
            if (count($anillo) >= 3) {
                $salida[] = $anillo;
            }
        }

        return match (count($salida)) {
            0 => null,
            1 => $salida[0],
            default => $salida,
        };
    }
}
