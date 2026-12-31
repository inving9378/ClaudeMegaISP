<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2072 — liga las filas del catálogo `nomenclatures` sin caja con su caja de segundo nivel por clave y distrito.
 * Solo escribe `mapared_layer_id` (nunca `client_id`, `name` ni `updated_at`) y solo donde está vacío.
 * Criterio (el de conciliar-nomenclatura y la reclasificación): una clave repetida entre cajas, una caja
 * pendiente, una caja en Proyectos o la variante `W` NO se ligan: se listan. Si la caja no trae distrito y el
 * catálogo tiene esa clave en varios distritos, tampoco.
 */
class LigarNomenclaturaCajasService
{
    private const PATRON_RESPALDO = '/^nomenclatures_respaldo_ligas_\d{8}_\d{6}$/';

    /**
     * Solo lectura. `ligas` = id de caja => ids de filas a ligar. `filas` = conteo por resultado.
     * `cajas` = ids de caja no ligadas, por motivo.
     *
     * @return array{ligas:array<int,int[]>,filas:array<string,int>,cajas:array<string,int[]>}
     */
    public function analizar(bool $distritoPorCarpeta = false): array
    {
        $porClave = $this->cajasPorClave($distritoPorCarpeta);

        // Distritos que usa el catálogo en cada clave (incluye filas ya ligadas: el resultado no cambia al repetir).
        $distritos = [];
        foreach (DB::table('nomenclatures')->select('name')->orderBy('id')->cursor() as $n) {
            [$dist, $clave, $agresiva] = NomenclaturaCaja::leer($n->name);
            if ($clave !== null && ! $agresiva) {
                $distritos[$clave][$dist === null ? '' : (string) (int) $dist] = true;
            }
        }

        $filas = array_fill_keys(['ligables', 'ya_ligadas', 'sin_caja', 'clave_repetida', 'varios_distritos', 'normalizacion_w', 'caja_pendiente', 'caja_en_proyectos', 'nombre_de_caja_no_estricto', 'formato_no_reconocido'], 0);
        $ligas = [];
        $cajas = [];
        foreach (DB::table('nomenclatures')->select('id', 'name', 'mapared_layer_id')->orderBy('id')->cursor() as $n) {
            if ($n->mapared_layer_id !== null) {
                $filas['ya_ligadas']++;

                continue;
            }
            [$dist, $clave, $agresiva] = NomenclaturaCaja::leer($n->name);
            [$motivo, $ids] = $this->decidir($dist, $clave, $agresiva, $porClave[$clave] ?? [], count($distritos[$clave] ?? []));
            $filas[$motivo]++;
            if ($motivo === 'ligables') {
                $ligas[$ids[0]][] = (int) $n->id;
            } else {
                foreach ($ids as $id) {
                    $cajas[$motivo][$id] = $id;
                }
            }
        }

        return ['ligas' => $ligas, 'filas' => $filas, 'cajas' => array_map('array_values', $cajas)];
    }

    /** @return array{0:string,1:int[]} [motivo, cajas implicadas] */
    private function decidir(?string $dist, ?string $clave, bool $agresiva, array $candidatas, int $distritosEnCatalogo): array
    {
        if ($clave === null) {
            return ['formato_no_reconocido', []];
        }
        if ($dist !== null && config('mapared.ligar_nomenclatura_clave_con_distrito')) {
            // #3375: identidad = distrito+zona+caja. Una caja sin distrito conocido sigue siendo candidata (la ambigüedad se revisa a mano).
            $candidatas = array_values(array_filter($candidatas, fn ($c) => $c['dist'] === null || $c['dist'] === (string) (int) $dist));
        }
        if (! $candidatas) {
            return ['sin_caja', []];
        }
        $ids = array_column($candidatas, 'id');
        if (count($candidatas) > 1) {
            return ['clave_repetida', $ids];
        }
        $c = $candidatas[0];
        if ($agresiva || $c['agresiva']) {
            return ['normalizacion_w', $ids];
        }
        if ($c['pendiente']) {
            return ['caja_pendiente', $ids];
        }
        if (! $c['estricta']) {
            return ['nombre_de_caja_no_estricto', $ids];
        }
        if (! $c['red']) {
            return ['caja_en_proyectos', $ids];
        }
        if ($dist !== null && $c['dist'] !== null && (string) (int) $dist !== $c['dist']) {
            return ['sin_caja', []]; // la única caja con esa clave es de otro distrito
        }
        if ($c['dist'] === null && $distritosEnCatalogo > 1) {
            return ['varios_distritos', $ids];
        }

        return ['ligables', $ids];
    }

    private function cajasPorClave(bool $distritoPorCarpeta): array
    {
        $carpetas = $distritoPorCarpeta
            ? DB::table('mapared_proyects')->get(['id', 'parent_id', 'name'])->keyBy('id')
            : collect();
        $cajas = [];
        $filas = DB::table('mapared_layers')->where('dialog', 'service_box')
            ->select('id', 'classification', 'project_id', 'nombre_gen', 'text', 'data')->orderBy('id')->cursor();
        foreach ($filas as $f) {
            $d = json_decode((string) $f->data, true) ?: [];
            [$dist, $clave, $agresiva] = NomenclaturaCaja::leer($f->nombre_gen);
            if (! $clave && isset($d['zona'], $d['caja'])) {
                $clave = 'Z'.(int) $d['zona'].'C'.(int) $d['caja'];
            }
            $estricta = $clave !== null;
            // La clave amplia de la reclasificación cuenta para detectar repetidas («Z1C2 PEN», «Z1C2 algo»).
            $clave ??= ReclasificarProyectosARedService::clave($f->nombre_gen);
            if ($clave === null) {
                continue;
            }
            $dist = $d['distrito'] ?? $dist;
            if ($dist === null && $distritoPorCarpeta) {
                $dist = $this->distritoDeCarpeta($f->project_id, $carpetas);
            }
            $cajas[$clave][] = [
                'id' => (int) $f->id,
                'red' => $f->classification === PasoARedService::RED,
                'dist' => is_numeric($dist) ? (string) (int) $dist : null,
                'agresiva' => $agresiva,
                'estricta' => $estricta,
                'pendiente' => ReclasificarProyectosARedService::esPendiente($f->nombre_gen, $f->text, $d['name'] ?? null),
            ];
        }

        return $cajas;
    }

    /** Número de la carpeta ancestro más cercana llamada «DISTRITO <n>», o null. */
    public function distritoDeCarpeta(mixed $id, $carpetas): ?string
    {
        for ($i = 0; $i < 30 && $id && ($c = $carpetas->get($id)); $i++) {
            if (preg_match('/^\s*DISTRITO\s*(\d+)\s*$/iu', (string) $c->name, $m)) {
                return $m[1];
            }
            $id = $c->parent_id;
        }

        return null;
    }

    /**
     * Escribe: tabla de respaldo con fecha → transacción → liga solo filas que sigan sin caja.
     *
     * @param array<int,int[]> $ligas
     * @return array{0:?string,1:int} [tabla de respaldo, filas ligadas]
     */
    public function aplicar(array $ligas): array
    {
        if (! $ligas) {
            return [null, 0];
        }
        $tabla = 'nomenclatures_respaldo_ligas_'.now()->format('Ymd_His');
        Schema::create($tabla, function ($t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('mapared_layer_id_nuevo');
            $t->timestamp('respaldado_at')->nullable();
        });
        $total = 0;
        DB::transaction(function () use ($ligas, $tabla, &$total) {
            foreach ($ligas as $caja => $ids) {
                foreach (array_chunk($ids, 500) as $lote) {
                    $libres = DB::table('nomenclatures')->whereIn('id', $lote)->whereNull('mapared_layer_id')->lockForUpdate()->pluck('id');
                    DB::table($tabla)->insert($libres->map(fn ($id) => ['id' => $id, 'mapared_layer_id_nuevo' => $caja, 'respaldado_at' => now()])->all());
                    $total += DB::table('nomenclatures')->whereIn('id', $libres)->update(['mapared_layer_id' => $caja]);
                }
            }
        });

        return [$tabla, $total];
    }

    /** Vuelve a vacío lo que ligó ese respaldo; no toca filas cuya liga cambió después. */
    public function revertir(string $tabla): int
    {
        if (! preg_match(self::PATRON_RESPALDO, $tabla) || ! Schema::hasTable($tabla)) {
            throw new \InvalidArgumentException("Tabla de respaldo no válida: {$tabla}");
        }
        $n = 0;
        DB::transaction(function () use ($tabla, &$n) {
            DB::table($tabla)->orderBy('id')->chunk(1000, function ($lote) use (&$n) {
                foreach ($lote->groupBy('mapared_layer_id_nuevo') as $caja => $filas) {
                    $n += DB::table('nomenclatures')->whereIn('id', $filas->pluck('id'))->where('mapared_layer_id', $caja)
                        ->update(['mapared_layer_id' => null]);
                }
            });
        });

        return $n;
    }
}
