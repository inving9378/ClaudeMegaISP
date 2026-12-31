<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1936 — reclasifica cajas (service_box/junction_box) de Proyectos a Red por ESTADO, nunca por ids.
 * Marca de «pendiente» (la más segura, documentada en la bitácora): la palabra PEN / PEND / PENDIENTE
 * en `nombre_gen`, `text` o `data.name`. Un PEN pegado a otras letras es ambiguo: no se mueve.
 * Ambiguos (no se tocan): sin padre, sin puertos (`inputs` vacío) y clave de caja repetida.
 */
class ReclasificarProyectosARedService
{
    public const DIALOGS = ['service_box', 'junction_box'];
    private const PALABRA_PEN = '/(?<![\p{L}\p{N}])(PEN|PEND|PENDIENTE)(?![\p{L}\p{N}])/iu';

    public function __construct(private PasoARedService $paso = new PasoARedService())
    {
    }

    public static function esPendiente(?string ...$textos): bool
    {
        foreach ($textos as $t) {
            if ($t !== null && preg_match(self::PALABRA_PEN, $t)) {
                return true;
            }
        }

        return false;
    }

    private static function pegado(?string ...$textos): bool
    {
        foreach ($textos as $t) {
            if ($t !== null && stripos($t, 'pen') !== false && ! preg_match(self::PALABRA_PEN, $t)) {
                return true;
            }
        }

        return false;
    }

    /** Clave genérica «Z<n>C<n>» (sin distrito), o la del formato antiguo (#2072), de una caja o nomenclatura. */
    public static function clave(?string $texto): ?string
    {
        $base = strtoupper(preg_replace('/[\s\-_]+/', '', explode(':', (string) $texto)[0]));

        return preg_match('/Z(\d+)C(\d+)/', $base, $m) ? "Z{$m[1]}C{$m[2]}" : NomenclaturaCaja::claveAntigua($texto);
    }

    /** #3376 — flag compartido con la fase 2a (#3375): identidad de caja = distrito+zona+caja. Apagado = criterio anterior. */
    public static function conDistrito(): bool
    {
        return (bool) config('mapared.ligar_nomenclatura_clave_con_distrito');
    }

    /** Clave para comparar cajas entre Red y Proyectos: con el flag y distrito conocido, «D<d>|Z<z>C<c>»; si no, la clave de siempre. */
    public static function claveIdentidad(?string $texto): ?string
    {
        $k = self::clave($texto);
        $d = $k !== null && self::conDistrito() ? self::distrito($texto) : null;

        return $d !== null ? "D{$d}|{$k}" : $k;
    }

    /** Distrito (sin ceros a la izquierda) de una caja o nomenclatura, o null si no lo trae. */
    public static function distrito(?string $texto): ?string
    {
        $d = NomenclaturaCaja::leer($texto)[0];

        return $d !== null ? (string) (int) $d : null;
    }

    /**
     * Cajas (ids) que comparten identidad con la clave dada: misma clave y, con el flag encendido,
     * mismo distrito (una caja o nomenclatura sin distrito conocido cuenta como posible coincidencia).
     *
     * @param array<string, array<int, array{id:int, dist:?string}>> $porClave
     * @return int[]
     */
    private static function coincidencias(array $porClave, string $clave, ?string $dist): array
    {
        $out = [];
        foreach ($porClave[$clave] ?? [] as $c) {
            if (! self::conDistrito() || $dist === null || $c['dist'] === null || $c['dist'] === $dist) {
                $out[] = $c['id'];
            }
        }

        return $out;
    }

    /** Solo lectura. Devuelve conteos y listas de ids por categoría. */
    public function analizar(): array
    {
        $filas = DB::table('mapared_layers')->whereIn('dialog', self::DIALOGS)
            ->select('id', 'dialog', 'classification', 'project_id', 'inputs', 'nombre_gen', 'text', 'data')->get();

        $claves = [];
        $porClave = [];
        foreach ($filas as $f) {
            if ($f->dialog === 'service_box' && ($k = self::clave($f->nombre_gen))) {
                $claves[$k][] = $f->id;
                $porClave[$k][] = ['id' => $f->id, 'dist' => self::distrito($f->nombre_gen)];
            }
        }
        // Sin flag: clave repetida = misma Z#C#. Con flag: solo si otra caja coincide también en distrito.
        $repetidas = [];
        foreach ($porClave as $k => $lista) {
            if (! self::conDistrito()) {
                if (count($lista) > 1) {
                    $repetidas[$k] = true;
                }
                continue;
            }
            foreach ($lista as $c) {
                if (count(self::coincidencias($porClave, $k, $c['dist'])) > 1) {
                    $repetidas[$k][$c['id']] = true;
                }
            }
        }

        $r = ['antes' => [], 'mover' => [], 'quedan_pendiente' => [], 'ambiguos' => ['sin_padre' => [], 'sin_puertos' => [], 'clave_repetida' => [], 'pen_pegado' => []]];
        foreach ($filas as $f) {
            $r['antes'][$f->dialog][$f->classification] = ($r['antes'][$f->dialog][$f->classification] ?? 0) + 1;
            if ($f->classification !== PasoARedService::PROYECTO) {
                continue;
            }
            $nombre = json_decode((string) $f->data, true)['name'] ?? null;
            if (self::esPendiente($f->nombre_gen, $f->text, $nombre)) {
                $r['quedan_pendiente'][] = $f->id;
                continue;
            }
            $amb = false;
            if (self::pegado($f->nombre_gen, $f->text, $nombre)) {
                $r['ambiguos']['pen_pegado'][] = $f->id;
                $amb = true;
            }
            if (! $f->project_id) {
                $r['ambiguos']['sin_padre'][] = $f->id;
                $amb = true;
            }
            if ($f->dialog === 'service_box' && (int) $f->inputs <= 0) {
                $r['ambiguos']['sin_puertos'][] = $f->id;
                $amb = true;
            }
            if ($f->dialog === 'service_box' && ($k = self::clave($f->nombre_gen)) && (self::conDistrito() ? isset($repetidas[$k][$f->id]) : isset($repetidas[$k]))) {
                $r['ambiguos']['clave_repetida'][] = $f->id;
                $amb = true;
            }
            if (! $amb) {
                $r['mover'][] = $f->id;
            }
        }

        $r['despues'] = $r['antes'];
        foreach ($filas as $f) {
            if (in_array($f->id, $r['mover'], true)) {
                $r['despues'][$f->dialog][PasoARedService::PROYECTO]--;
                $r['despues'][$f->dialog][PasoARedService::RED] = ($r['despues'][$f->dialog][PasoARedService::RED] ?? 0) + 1;
            }
        }
        $r['fuera_de_alcance_en_proyectos'] = DB::table('mapared_layers')->where('classification', PasoARedService::PROYECTO)
            ->where(fn ($q) => $q->whereNull('dialog')->orWhereNotIn('dialog', self::DIALOGS))
            ->selectRaw('type, count(*) n')->groupBy('type')->pluck('n', 'type')->all();
        $r['carpetas_en_proyectos'] = DB::table('mapared_proyects')->where('classification', PasoARedService::PROYECTO)->count();
        $r['clientes'] = $this->clientes($r, $porClave, $repetidas);

        return $r;
    }

    private function clientes(array $r, array $porClave, array $repetidas): array
    {
        $porId = [];
        foreach (['mover' => 'mueve', 'quedan_pendiente' => 'pendiente'] as $k => $e) {
            foreach ($r[$k] as $id) {
                $porId[$id] = $e;
            }
        }
        $enRed = DB::table('mapared_layers')->where('dialog', 'service_box')->where('classification', PasoARedService::RED)->pluck('id')->all();
        $c = ['con_nomenclatura' => 0, 'pasan_a_red' => 0, 'quedan_en_proyectos_pendiente' => 0, 'ya_en_red' => 0, 'ambigua_o_clave_repetida' => 0, 'sin_caja' => 0, 'formato_no_reconocido' => 0];
        $detalle = [];
        DB::table('nomenclatures')->whereNotNull('client_id')->select('id', 'client_id', 'name')->orderBy('id')->chunk(2000, function ($lote) use (&$c, &$detalle, $porClave, $repetidas, $porId, $enRed) {
            foreach ($lote as $n) {
                $c['con_nomenclatura']++;
                $k = self::clave($n->name);
                if ($k === null) {
                    $c['formato_no_reconocido']++;
                    $res = 'formato_no_reconocido';
                } elseif (! ($cands = self::coincidencias($porClave, $k, self::distrito($n->name)))) {
                    $c['sin_caja']++;
                    $res = 'sin_caja';
                } elseif (self::conDistrito() ? count($cands) > 1 : isset($repetidas[$k])) {
                    $c['ambigua_o_clave_repetida']++;
                    $res = 'ambigua';
                } else {
                    $caja = $cands[0];
                    $e = $porId[$caja] ?? null;
                    if ($e === 'mueve') {
                        $c['pasan_a_red']++;
                        $res = 'pasa_a_red';
                    } elseif ($e === 'pendiente') {
                        $c['quedan_en_proyectos_pendiente']++;
                        $res = 'pendiente';
                    } elseif (in_array($caja, $enRed, true)) {
                        $c['ya_en_red']++;
                        $res = 'ya_en_red';
                    } else {
                        $c['ambigua_o_clave_repetida']++;
                        $res = 'ambigua';
                    }
                    $detalle[] = [$n->client_id, $n->name, $caja, $res];
                    continue;
                }
                $detalle[] = [$n->client_id, $n->name, '', $res];
            }
        });
        $c['_detalle'] = $detalle;
        $c['_por_caja'] = $this->porCaja($detalle);

        return $c;
    }

    /**
     * Solo lectura: por cada caja que pasaría de Proyectos a Red, cuántos clientes distintos y cuántos
     * servicios (nomenclaturas) tiene ligados. No modifica nada (eso es #1937).
     */
    private function porCaja(array $detalle): array
    {
        $o = [];
        foreach ($detalle as [$cliente, , $caja, $res]) {
            if ($res !== 'pasa_a_red') {
                continue;
            }
            $o[$caja]['clientes'][$cliente] = true;
            $o[$caja]['servicios'] = ($o[$caja]['servicios'] ?? 0) + 1;
        }
        $o = array_map(fn ($v) => ['clientes' => count($v['clientes']), 'servicios' => $v['servicios']], $o);
        ksort($o);

        return $o;
    }

    /** Escribe: respaldo con fecha → transacción → pasarARed por caja. Devuelve [tabla, movidas]. */
    public function aplicar(?array $ids = null): array
    {
        $ids ??= $this->analizar()['mover'];
        if (! $ids) {
            return [null, 0];
        }
        $tabla = 'mapared_layers_respaldo_'.now()->format('Ymd_Hi');
        Schema::create($tabla, function ($t) {
            $t->unsignedBigInteger('id')->primary();
            $t->string('classification_anterior', 20)->nullable();
            $t->timestamp('respaldado_at')->nullable();
        });
        $movidas = 0;
        DB::transaction(function () use ($ids, $tabla, &$movidas) {
            foreach (array_chunk($ids, 500) as $lote) {
                $filas = DB::table('mapared_layers')->whereIn('id', $lote)->where('classification', PasoARedService::PROYECTO)->get(['id', 'classification']);
                DB::table($tabla)->insert($filas->map(fn ($f) => ['id' => $f->id, 'classification_anterior' => $f->classification, 'respaldado_at' => now()])->all());
                foreach ($filas as $f) {
                    $movidas += $this->paso->pasarARed((int) $f->id) ? 1 : 0;
                }
            }
        });

        return [$tabla, $movidas];
    }

    /** Restaura exactamente la clasificación anterior de lo respaldado. */
    public function revertir(string $tabla): int
    {
        if (! preg_match('/^mapared_layers_respaldo_\d{8}_\d{4}$/', $tabla) || ! Schema::hasTable($tabla)) {
            throw new \InvalidArgumentException("Tabla de respaldo no válida: {$tabla}");
        }
        $n = 0;
        DB::transaction(function () use ($tabla, &$n) {
            foreach (DB::table($tabla)->orderBy('id')->cursor() as $f) {
                $n += $this->paso->clasificar((int) $f->id, $f->classification_anterior) ? 1 : 0;
            }
        });

        return $n;
    }
}
