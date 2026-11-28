<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #1932 (5/6) — conciliación de SOLO LECTURA: clasifica a cada cliente con nomenclatura contra las cajas de
 * segundo nivel (`service_box`) del Mapa de red. No escribe nada en la base.
 *
 * Clave: `Z<zona>C<caja>` (sin distrito cuando la caja no lo trae; con distrito si ambas partes lo traen).
 * Clases: coincide · solo_proyectos · sin_coincidencia · ambiguo · vacia.
 */
class ConciliarNomenclaturaCommand extends Command
{
    protected $signature = 'mapared:conciliar-nomenclatura {--csv= : nombre de archivo CSV (se escribe en storage/app/conciliacion-nomenclatura/)}';

    protected $description = '#1932: concilia (solo lectura) la nomenclatura de cada cliente contra las cajas service_box en Red.';

    /** @return array{0:?string,1:?string,2:bool} ver NomenclaturaCaja::leer (#2072) */
    public static function claveDe(?string $texto): array
    {
        return NomenclaturaCaja::leer($texto);
    }

    public function handle(): int
    {
        // Cajas de segundo nivel indexadas por clave.
        $cajas = [];
        DB::table('mapared_layers')->where('dialog', 'service_box')->orderBy('id')
            ->select('id', 'classification', 'nombre_gen', 'data')
            ->chunkById(2000, function ($rows) use (&$cajas) {
                foreach ($rows as $r) {
                    $d = json_decode((string) $r->data, true) ?: [];
                    [$dist, $clave] = self::claveDe($r->nombre_gen);
                    if (! $clave && isset($d['zona'], $d['caja'])) {
                        $clave = 'Z'.(int) $d['zona'].'C'.(int) $d['caja'];
                    }
                    if (! $clave) {
                        continue;
                    }
                    $dist = $d['distrito'] ?? $dist;
                    $cajas[$clave][] = ['id' => $r->id, 'red' => $r->classification === 'network', 'dist' => $dist !== null ? (string) (int) $dist : null];
                }
            });

        $cat = DB::table('nomenclatures')->pluck('name', 'id');
        $conteo = ['coincide' => 0, 'solo_proyectos' => 0, 'sin_coincidencia' => 0, 'ambiguo' => 0, 'vacia' => 0];
        $filas = [];

        DB::table('client_additional_information')->whereNull('deleted_at')->orderBy('id')
            ->select('id', 'client_id', 'box_nomenclator')
            ->chunkById(2000, function ($rows) use (&$conteo, &$filas, $cat, $cajas) {
                foreach ($rows as $r) {
                    $valor = trim((string) $r->box_nomenclator);
                    if ($valor === '') {
                        $conteo['vacia']++;

                        continue;
                    }
                    $nombre = $cat[(int) $valor] ?? null;
                    [$clase, $motivo, $cands] = $nombre === null
                        ? ['sin_coincidencia', 'id_fuera_del_catalogo', []]
                        : $this->clasificar($nombre, $cajas);
                    $conteo[$clase]++;
                    $filas[] = [$r->client_id, $nombre ?? $valor, implode('|', $cands), $clase, $motivo];
                }
            });

        $this->info('== Conciliación de nomenclatura (#1932, solo lectura) ==');
        foreach ($conteo as $k => $n) {
            $this->line(str_pad($k, 18).$n);
        }

        if ($this->option('csv')) {
            $dir = storage_path('app/conciliacion-nomenclatura');
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $ruta = $dir.'/'.basename((string) $this->option('csv'));
            $fh = fopen($ruta, 'w');
            fputcsv($fh, ['client_id', 'nomenclatura', 'cajas_candidatas', 'clase', 'motivo']);
            foreach ($filas as $f) {
                fputcsv($fh, $f);
            }
            fclose($fh);
            $this->line("Detalle: {$ruta}");
        }

        return self::SUCCESS;
    }

    /** @return array{0:string,1:string,2:array<int>} */
    private function clasificar(string $nombre, array $cajas): array
    {
        [$dist, $clave, $agresiva] = self::claveDe($nombre);
        if (! $clave) {
            return ['sin_coincidencia', 'formato_no_reconocido', []];
        }
        $cand = array_values(array_filter($cajas[$clave] ?? [], fn ($c) => $dist === null || $c['dist'] === null || $c['dist'] === (string) (int) $dist));
        $ids = array_column($cand, 'id');
        $red = array_filter($cand, fn ($c) => $c['red']);

        if (! $cand) {
            return ['sin_coincidencia', 'ninguna_caja', []];
        }
        if (count($red) > 1) {
            return ['ambiguo', 'varias_cajas_en_red', $ids];
        }
        if (count($red) === 1) {
            return $agresiva ? ['ambiguo', 'solo_con_normalizacion_agresiva', $ids] : ['coincide', 'una_caja_en_red', $ids];
        }
        if (count($cand) > 1) {
            return ['ambiguo', 'varias_cajas_en_proyectos', $ids];
        }

        return ['solo_proyectos', $agresiva ? 'una_caja_en_proyectos_normalizacion_agresiva' : 'una_caja_en_proyectos', $ids];
    }
}
