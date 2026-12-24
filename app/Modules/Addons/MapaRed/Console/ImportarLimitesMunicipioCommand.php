<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\LimitesMunicipioService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** #3196 — llena la capa «Municipios» desde el INEGI. Simula si no lleva --aplicar. */
class ImportarLimitesMunicipioCommand extends Command
{
    use ConCandadoProduccion;

    private const URL = 'https://gaia.inegi.org.mx/wscatgeo/v2/geo/mgem/';
    private const DISCO_MAXIMO = 95.0;

    protected $signature = 'mapared:importar-limites-municipio
        {--entidad=* : Claves INEGI de estado (01 a 32); sin ellas, todas}
        {--dir= : Carpeta con {clave}.geojson ya descargados (no sale a internet)}
        {--aplicar : Escribe en la base; sin esto solo informa}
        {--revertir : Vacía la tabla de límites (con --aplicar)}
        {--confirmar-produccion= : Frase del candado de producción}';

    protected $description = 'Importa los límites de municipios del INEGI para la capa del Mapa de red';

    public function tablasQueEscribe(): array
    {
        return [LimitesMunicipioService::TABLA];
    }

    public function handle(LimitesMunicipioService $limites): int
    {
        if ($this->option('revertir')) {
            $n = DB::table(LimitesMunicipioService::TABLA)->count();
            if (! $this->option('aplicar')) {
                $this->info("Simulación: se borrarían {$n} límites. Repetir con --aplicar.");

                return self::SUCCESS;
            }
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            DB::table(LimitesMunicipioService::TABLA)->delete();
            $this->bitacoraCandado(['borradas' => $n]);
            $this->info("Borrados {$n} límites.");

            return self::SUCCESS;
        }

        $dir = $this->option('dir');
        if (! $dir && ($uso = $this->usoDisco()) > self::DISCO_MAXIMO) {
            $this->error(sprintf('No se descargó nada: el disco está al %.1f %% (máximo %.0f %%). Liberar espacio y repetir.', $uso, self::DISCO_MAXIMO));

            return self::FAILURE;
        }

        $entidades = $this->option('entidad') ?: range(1, 32);
        $filas = $nombres = $fallas = [];
        foreach ($entidades as $e) {
            $ent = str_pad((string) (int) $e, 2, '0', STR_PAD_LEFT);
            $geo = $dir
                ? json_decode((string) @file_get_contents(rtrim($dir, '/')."/{$ent}.geojson"), true)
                : Http::timeout(120)->get(self::URL.$ent)->json();
            $features = $geo['features'] ?? [];
            if (! $features) {
                $fallas[] = $ent;

                continue;
            }
            foreach ($features as $feature) {
                if ($fila = $limites->fila($feature)) {
                    $filas[$fila['cvegeo']] = $fila;
                }
            }
            $nombres[$ent] = $this->nombreEstado($ent);
        }

        $cruce = $limites->cruceCatalogo($filas, $nombres);
        $sinCruce = array_keys(array_filter($cruce, fn ($id) => $id === null));
        $this->info(sprintf('%d municipios leídos; %d ligados al catálogo, %d sin ligar.', count($filas), count($filas) - count($sinCruce), count($sinCruce)));
        foreach ($sinCruce as $cvegeo) {
            $this->line("  sin ligar: {$cvegeo} {$filas[$cvegeo]['nombre']}");
        }
        if ($fallas) {
            $this->warn('Estados sin datos: '.implode(', ', $fallas));
        }
        if (! $filas) {
            return self::FAILURE;
        }
        if (! $this->option('aplicar')) {
            $this->info('Simulación: no se escribió nada. Repetir con --aplicar.');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }

        $ahora = now();
        foreach (array_chunk(array_values($filas), 50) as $lote) {
            $lote = array_map(fn ($f) => $f + ['municipality_id' => $cruce[$f['cvegeo']], 'created_at' => $ahora, 'updated_at' => $ahora], $lote);
            // Reimportar no pisa una liga puesta a mano: municipality_id y created_at quedan fuera de la actualización.
            DB::table(LimitesMunicipioService::TABLA)->upsert($lote, ['cvegeo'], ['nombre', 'geom_cerca', 'geom_lejos', 'min_lat', 'max_lat', 'min_lng', 'max_lng', 'corte', 'updated_at']);
        }
        $this->bitacoraCandado(['filas' => count($filas), 'reversa' => 'mapared:importar-limites-municipio --revertir --aplicar']);
        $this->info('Guardados.');

        return self::SUCCESS;
    }

    private function usoDisco(): float
    {
        return 100 * (1 - disk_free_space(base_path()) / disk_total_space(base_path()));
    }

    /** Nombre del estado en nuestro catálogo para la clave INEGI (orden oficial). */
    private function nombreEstado(string $ent): ?string
    {
        return [
            '01' => 'Aguascalientes', '02' => 'Baja California', '03' => 'Baja California Sur', '04' => 'Campeche',
            '05' => 'Coahuila de Zaragoza', '06' => 'Colima', '07' => 'Chiapas', '08' => 'Chihuahua',
            '09' => 'Ciudad de México', '10' => 'Durango', '11' => 'Guanajuato', '12' => 'Guerrero',
            '13' => 'Hidalgo', '14' => 'Jalisco', '15' => 'México', '16' => 'Michoacán de Ocampo',
            '17' => 'Morelos', '18' => 'Nayarit', '19' => 'Nuevo León', '20' => 'Oaxaca', '21' => 'Puebla',
            '22' => 'Querétaro', '23' => 'Quintana Roo', '24' => 'San Luis Potosí', '25' => 'Sinaloa',
            '26' => 'Sonora', '27' => 'Tabasco', '28' => 'Tamaulipas', '29' => 'Tlaxcala',
            '30' => 'Veracruz de Ignacio de la Llave', '31' => 'Yucatán', '32' => 'Zacatecas',
        ][$ent] ?? null;
    }
}
