<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Support\Facades\DB;

/**
 * #3128 — limpia los descuadres de nomenclatura (#3105, decisión 1): manda el mapa si hay conexión física; si no,
 * el catálogo; la ficha se regenera. Lo dudoso (dos puertos, puerto ocupado, sin mapa ni catálogo) no se toca y se
 * lista para revisión a mano. Antes liga las filas sin caja y completa distrito/zona/número de las cajas.
 *
 * Solo escribe `nomenclatures.mapared_layer_id` y `client_id`, `client_additional_information.box_nomenclator` y
 * `mapared_layers.data`; nunca el mapa. Cada cambio queda en `mapared_nomenclatura_limpieza` (lote y reversa).
 * La simulación hace lo mismo dentro de una transacción y la deshace: el resumen es el real.
 */
class LimpiarNomenclaturaService
{
    public const REGISTRO = 'mapared_nomenclatura_limpieza';
    public const TABLAS = ['nomenclatures', 'client_additional_information', 'mapared_layers', self::REGISTRO];
    private const ESTADOS = ['Activo', 'Bloqueado', 'Inactivo'];

    private string $lote;
    /** @var array<string,int> */
    private array $cambios = [];
    /** @var array<int,array{0:string,1:string,2:int}> [motivo, 'cliente'|'caja', id] */
    private array $manual = [];

    public function __construct(private LigarNomenclaturaCajasService $ligas, private PuertoClienteService $mapa)
    {
    }

    /** @return array{lote:string,cambios:array<string,int>,manual:array<int,array{0:string,1:string,2:int}>} */
    public function ejecutar(bool $aplicar, bool $distritoPorCarpeta = false): array
    {
        $this->lote = 'limpieza-'.date('Ymd-His').'-'.bin2hex(random_bytes(2));
        $this->cambios = ['filas_ligadas_a_caja' => 0, 'cajas_con_distrito_zona' => 0, 'catalogo_asignado' => 0, 'catalogo_liberado' => 0, 'ficha_regenerada' => 0];
        $this->manual = [];

        DB::beginTransaction();
        try {
            $this->ligarFilas($distritoPorCarpeta);
            $this->completarCajas($distritoPorCarpeta);
            $this->resolverClientes();
            $aplicar ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        if ($aplicar && $this->cambios['cajas_con_distrito_zona']) {
            MapaRedProyectRepository::invalidateNodesCache();
        }

        return ['lote' => $this->lote, 'cambios' => $this->cambios, 'manual' => $this->manual];
    }

    /** Deshace un lote, del último cambio al primero. Lo que alguien cambió después se respeta. */
    public function revertir(string $lote): array
    {
        $r = ['revertidos' => 0, 'omitidos' => 0];
        DB::transaction(function () use ($lote, &$r) {
            $filas = DB::table(self::REGISTRO)->where('lote', $lote)->whereNull('revertido_at')->orderByDesc('id')->lockForUpdate()->get();
            foreach ($filas as $f) {
                if (! in_array($f->tabla, self::TABLAS, true)) {
                    continue;
                }
                $actual = DB::table($f->tabla)->where('id', $f->fila_id)->lockForUpdate()->value($f->columna);
                if (! $this->iguales($f->columna, $actual, $f->despues)) {
                    $r['omitidos']++;

                    continue;
                }
                DB::table($f->tabla)->where('id', $f->fila_id)->update([$f->columna => $f->antes]);
                DB::table(self::REGISTRO)->where('id', $f->id)->update(['revertido_at' => now()]);
                $r['revertidos']++;
            }
        });
        MapaRedProyectRepository::invalidateNodesCache();

        return $r;
    }

    private function iguales(string $columna, mixed $a, mixed $b): bool
    {
        if ($columna === 'data') {
            return json_decode((string) $a, true) == json_decode((string) $b, true);
        }

        return ($a === null) === ($b === null) && (string) $a === (string) $b;
    }

    private function cambiar(string $tabla, int $id, string $columna, mixed $antes, mixed $despues): void
    {
        DB::table($tabla)->where('id', $id)->update([$columna => $despues]);
        DB::table(self::REGISTRO)->insert(['lote' => $this->lote, 'tabla' => $tabla, 'fila_id' => $id, 'columna' => $columna,
            'antes' => $antes, 'despues' => $despues, 'created_at' => now()]);
    }

    private function ligarFilas(bool $distritoPorCarpeta): void
    {
        foreach ($this->ligas->analizar($distritoPorCarpeta)['ligas'] as $caja => $ids) {
            foreach (DB::table('nomenclatures')->whereIn('id', $ids)->whereNull('mapared_layer_id')->lockForUpdate()->pluck('id') as $id) {
                $this->cambiar('nomenclatures', (int) $id, 'mapared_layer_id', null, $caja);
                $this->cambios['filas_ligadas_a_caja']++;
            }
        }
    }

    /** Distrito/zona/número de la ficha de caja: de sus nomenclaturas ligadas o, sin ellas, de su nombre. */
    private function completarCajas(bool $distritoPorCarpeta): void
    {
        $nombres = DB::table('nomenclatures')->whereNotNull('mapared_layer_id')->get(['name', 'mapared_layer_id'])->groupBy('mapared_layer_id');
        $carpetas = $distritoPorCarpeta ? DB::table('mapared_proyects')->get(['id', 'parent_id', 'name'])->keyBy('id') : collect();
        $cajas = DB::table('mapared_layers')->where('dialog', 'service_box')->orderBy('id')->get(['id', 'project_id', 'nombre_gen', 'data']);

        $usados = [];
        foreach ($cajas as $c) {
            $d = json_decode((string) $c->data, true) ?: [];
            if (! empty($d['distrito']) && ! empty($d['zona']) && ! empty($d['caja'])) {
                $usados[(int) $d['distrito'].'-'.(int) $d['zona'].'-'.(int) $d['caja']] = true;
            }
        }

        $propuestas = [];
        foreach ($cajas as $c) {
            $d = json_decode((string) $c->data, true) ?: [];
            if (! empty($d['distrito']) && ! empty($d['zona'])) {
                continue;
            }
            $fuentes = [];
            foreach ($nombres[$c->id] ?? [] as $n) {
                if ($t = $this->tripleta($n->name)) {
                    $fuentes[implode('-', $t)] = $t;
                }
            }
            if (! $fuentes && ($t = $this->tripleta($c->nombre_gen, $distritoPorCarpeta ? $this->ligas->distritoDeCarpeta($c->project_id, $carpetas) : null))) {
                $fuentes[implode('-', $t)] = $t;
            }
            if (count($fuentes) !== 1) {
                if ($fuentes) {
                    $this->manual[] = ['caja_con_claves_distintas', 'caja', (int) $c->id];
                }

                continue;
            }
            [$distrito, $zona, $numero] = reset($fuentes);
            // Lo que la ficha ya dice no se contradice.
            if ((! empty($d['distrito']) && (int) $d['distrito'] !== $distrito) || (! empty($d['zona']) && (int) $d['zona'] !== $zona)
                || (! empty($d['caja']) && (int) $d['caja'] !== $numero)) {
                $this->manual[] = ['caja_ficha_contradice', 'caja', (int) $c->id];

                continue;
            }
            $propuestas[key($fuentes)][] = [$c, $d, $distrito, $zona, $numero];
        }

        foreach ($propuestas as $clave => $lista) {
            if (count($lista) > 1 || isset($usados[$clave])) {
                foreach ($lista as [$c]) {
                    $this->manual[] = ['caja_clave_repetida', 'caja', (int) $c->id];
                }

                continue;
            }
            [$c, $d, $distrito, $zona, $numero] = $lista[0];
            $nuevo = array_merge($d, ['distrito' => $distrito, 'zona' => $zona, 'caja' => $numero]);
            $this->cambiar('mapared_layers', (int) $c->id, 'data', $c->data, json_encode($nuevo, JSON_UNESCAPED_UNICODE));
            $this->cambios['cajas_con_distrito_zona']++;
        }
    }

    /** @return ?array{0:int,1:int,2:int} distrito, zona, número; null si el texto no trae los tres */
    private function tripleta(?string $texto, ?string $distritoCarpeta = null): ?array
    {
        [$d, $clave, $agresiva] = NomenclaturaCaja::leer($texto);
        $d ??= $distritoCarpeta;
        if ($d === null || ! (int) $d || $agresiva || ! preg_match('/^Z(\d+)C(\d+)$/', (string) $clave, $m)) {
            return null;
        }

        return [(int) $d, (int) $m[1], (int) $m[2]];
    }

    private function resolverClientes(): void
    {
        $clientes = [];
        $deCmi = [];
        foreach (DB::table('client_main_information')->whereNull('deleted_at')->whereIn('estado', self::ESTADOS)->orderBy('id')->get(['id', 'client_id']) as $c) {
            $clientes[(int) $c->client_id] = true;
            $deCmi[(int) $c->id] = (int) $c->client_id;
        }

        // Mapa: puerto físico «caja:N» => clientes conectados, y al revés.
        $enPuerto = [];
        $delCliente = [];
        $cajas = DB::table('mapared_layers')->where('dialog', 'service_box')->pluck('id')->map(fn ($i) => (int) $i);
        foreach ($cajas->chunk(500) as $lote) {
            foreach ($this->mapa->puertosDeCajas($lote->values()->all()) as $layerId => $salidas) {
                foreach ($salidas as $n => $ocupantes) {
                    foreach ($ocupantes as $cmi) {
                        if (isset($deCmi[$cmi])) {
                            $enPuerto["{$layerId}:{$n}"][$deCmi[$cmi]] = true;
                            $delCliente[$deCmi[$cmi]]["{$layerId}:{$n}"] = true;
                        }
                    }
                }
            }
        }

        // Catálogo en memoria; se actualiza conforme se escribe.
        $filas = [];
        $filasDePuerto = [];
        $filasDe = [];
        foreach (DB::table('nomenclatures')->orderBy('id')->get(['id', 'name', 'client_id', 'mapared_layer_id']) as $f) {
            $n = PuertoClienteService::puertoDeNombre($f->name);
            $f->puerto = $f->mapared_layer_id && $n !== null ? "{$f->mapared_layer_id}:{$n}" : null;
            $filas[(int) $f->id] = $f;
            if ($f->puerto) {
                $filasDePuerto[$f->puerto][] = (int) $f->id;
            }
            if ($f->client_id) {
                $filasDe[(int) $f->client_id][(int) $f->id] = true;
            }
        }
        $fichas = DB::table('client_additional_information')->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'client_id', 'box_nomenclator'])->groupBy('client_id');
        // Otro cliente tiene en el catálogo otra fila del mismo puerto físico.
        $tomado = function (string $puerto, int $cid) use (&$filas, $filasDePuerto): bool {
            foreach ($filasDePuerto[$puerto] ?? [] as $id) {
                if ($filas[$id]->client_id && (int) $filas[$id]->client_id !== $cid) {
                    return true;
                }
            }

            return false;
        };

        foreach (array_keys($clientes) as $cid) {
            $mapa = array_keys($delCliente[$cid] ?? []);
            $suyas = array_keys($filasDe[$cid] ?? []);
            $ficha = $fichas[$cid][0] ?? null;
            $motivo = null;
            $destino = null;

            if (count($mapa) > 1) {
                $motivo = 'mapa_en_varios_puertos';
            } elseif ($mapa) {
                $candidatas = $filasDePuerto[$mapa[0]] ?? [];
                $propias = array_values(array_intersect($candidatas, $suyas));
                if (count($enPuerto[$mapa[0]]) > 1) {
                    $motivo = 'puerto_compartido_en_mapa';
                } elseif (! $candidatas) {
                    $motivo = 'puerto_del_mapa_sin_nomenclatura';
                } elseif ($tomado($mapa[0], $cid)) {
                    $motivo = 'puerto_del_mapa_ocupado_en_catalogo';
                } elseif (count($propias) === 1) {
                    $destino = $propias[0];
                } elseif (count($candidatas) > 1) {
                    $motivo = 'puerto_del_mapa_con_varias_filas';
                } elseif (count($suyas) > 1) {
                    $motivo = 'cliente_con_varias_nomenclaturas';
                } else {
                    $destino = $candidatas[0];
                }
            } elseif (count($suyas) > 1) {
                $motivo = 'cliente_con_varias_nomenclaturas';
            } elseif ($suyas) {
                $puerto = $filas[$suyas[0]]->puerto;
                if ($puerto && isset($enPuerto[$puerto])) {
                    $motivo = 'puerto_del_catalogo_ocupado_en_mapa';
                } elseif ($puerto && $tomado($puerto, $cid)) {
                    $motivo = 'puerto_compartido_en_catalogo';
                } else {
                    $destino = $suyas[0];
                }
            } elseif ($ficha && trim((string) $ficha->box_nomenclator) !== '') {
                $motivo = 'solo_en_la_ficha';
            }

            if ($motivo) {
                $this->manual[] = [$motivo, 'cliente', $cid];
            }
            if (! $destino) {
                continue;
            }

            if (! $filas[$destino]->client_id) {
                // Solo pasa con conexión en el mapa: se mueve porque el mapa dice otro puerto.
                foreach ($suyas as $vieja) {
                    $this->cambiar('nomenclatures', $vieja, 'client_id', $cid, null);
                    $filas[$vieja]->client_id = null;
                    $this->cambios['catalogo_liberado']++;
                }
                $this->cambiar('nomenclatures', $destino, 'client_id', null, $cid);
                $filas[$destino]->client_id = $cid;
                $filasDe[$cid] = [$destino => true];
                $this->cambios['catalogo_asignado']++;
            }
            if ($ficha && (string) $ficha->box_nomenclator !== (string) $destino) {
                $this->cambiar('client_additional_information', (int) $ficha->id, 'box_nomenclator', $ficha->box_nomenclator, (string) $destino);
                $this->cambios['ficha_regenerada']++;
            }
        }
    }
}
