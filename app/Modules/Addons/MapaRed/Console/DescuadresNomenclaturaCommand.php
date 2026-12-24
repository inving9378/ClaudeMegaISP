<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\PuertoClienteService;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #3102 — descuadres de la cadena Proyecto → Red → Nomenclatura → Cliente. SOLO LECTURA: corre en una
 * transacción READ ONLY y no tiene opción de escritura. Salida: conteos, códigos de caja/zona y, solo con
 * `--listar`, ids internos de cliente. Nunca nombres, direcciones, teléfonos ni coordenadas.
 *
 * Los clientes se cuentan por `client_id` (estados Activo, Bloqueado e Inactivo, sin borrados).
 */
class DescuadresNomenclaturaCommand extends Command
{
    protected $signature = 'mapared:descuadres-nomenclatura {--umbral=300 : metros caja-domicilio a partir de los cuales se marca} {--muestra=5 : ejemplos (códigos) por caso} {--listar : lista completa por caso, con id interno de cliente} {--caso=* : limita la salida a estos casos (p. ej. puerto_compartido, nomenclatura_sin_coordenadas)}';

    protected $description = '#3102: reporte de solo lectura de descuadres cliente / nomenclatura / caja / drop / ONU.';

    private const ESTADOS = ['Activo', 'Bloqueado', 'Inactivo'];

    private const CASOS = [
        'sin_nomenclatura' => 'Sin nomenclatura en el catálogo',
        'ficha_distinta' => 'La ficha (box_nomenclator) apunta a una fila que el catálogo no le asigna',
        'caja_en_proyectos' => 'Nomenclatura de una caja que está en Proyectos',
        'caja_inexistente' => 'Nomenclatura de una caja que no está en el mapa',
        'caja_sin_liga' => 'La caja existe (por nombre) pero la fila no está ligada a ella',
        'puerto_compartido' => 'Puerto con dos o más clientes',
        'cliente_en_dos_puertos' => 'Cliente en dos o más puertos',
        'mapa_sin_cotejar' => 'El mapa lo tiene en una caja sin Z..C.. en el nombre (mismo puerto: no se puede cotejar)',
        'sin_coordenadas' => 'Sin coordenadas (ni geo_data ni geodata)',
        'nomenclatura_sin_coordenadas' => 'Con nomenclatura (catálogo o ficha) y sin coordenadas',
        'solo_geodata' => 'Con geodata pero sin geo_data (el drop automático no las ve)',
        'coordenadas_distintas' => 'geo_data y geodata no coinciden',
        'sin_drop' => 'Con coordenadas pero sin drop (ni en mapared_drops ni en el mapa)',
        'lejos_de_caja' => 'Domicilio a más del umbral de su caja',
        'sin_onu' => 'Sin ONU en SmartOLT',
        'onu_otra_zona' => 'ONU con zona de SmartOLT distinta a la de su nomenclatura',
        'onu_otro_pon' => 'ONU en un puerto PON distinto al mayoritario de su zona',
    ];

    public function handle(): int
    {
        if ($desconocidos = array_diff($this->option('caso'), array_keys(self::CASOS))) {
            $this->error('Caso desconocido: '.implode(', ', $desconocidos).'. Válidos: '.implode(', ', array_keys(self::CASOS)));

            return self::FAILURE;
        }

        // Candado de base: cualquier escritura dentro fallaría. Con una transacción ya abierta (pruebas) no se puede fijar.
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION READ ONLY');
        }

        return DB::transaction(fn () => $this->reportar());
    }

    private function reportar(): int
    {
        $umbral = max(1, (int) $this->option('umbral'));
        $clientes = $this->clientes();
        $cajas = $this->cajas();
        $porClave = [];
        foreach ($cajas as $id => $c) {
            if ($c['clave']) {
                $porClave[$c['clave']][$id] = $c;
            }
        }

        $catalogo = DB::table('nomenclatures')->whereNotNull('client_id')->orderBy('id')->get(['id', 'name', 'client_id', 'mapared_layer_id']);
        $noms = $catalogo->groupBy('client_id');
        $fichas = DB::table('client_additional_information')->whereNull('deleted_at')->whereNotNull('box_nomenclator')
            ->where('box_nomenclator', '<>', '')->pluck('box_nomenclator', 'client_id');
        $filas = DB::table('nomenclatures')->whereIn('id', $fichas->filter(fn ($v) => ctype_digit((string) $v))->values()->all())
            ->get(['id', 'name', 'client_id', 'mapared_layer_id'])->keyBy('id');

        $conDrop = DB::table('mapared_drops')->where('estado', '<>', 'retirado')->whereNotNull('client_id')->pluck('client_id')->flip();
        // El mapa identifica al cliente por client_main_information.id.
        $dropMapa = DB::table('mapared_devices_ports')->where('type', 'drop_out')->whereNotNull('client_id')->pluck('client_id')->flip();
        [$onus, $ponDeZona] = $this->onus();

        // Claves Z..C.. que el catálogo usa en más de un distrito: por nombre solo no se sabe cuál caja es.
        $distritos = [];
        foreach ($catalogo->concat($filas->values()) as $f) {
            [$d, $clave] = NomenclaturaCaja::leer($f->name);
            if ($d !== null && $clave !== null) {
                $distritos[$clave][(int) $d] = true;
            }
        }
        // Cajas que corresponden a una fila: la ligada; sin liga, las de su misma clave.
        $cajasDe = function (object $f) use ($cajas, $porClave): array {
            if ($f->mapared_layer_id && isset($cajas[$f->mapared_layer_id])) {
                return [$f->mapared_layer_id => $cajas[$f->mapared_layer_id]];
            }

            return $porClave[NomenclaturaCaja::leer($f->name)[1]] ?? [];
        };
        // Un mismo puerto físico debe dar la misma clave venga del catálogo, de la ficha o del mapa.
        $claveDePuerto = function (object $f) use ($cajasDe, $distritos): string {
            $n = PuertoClienteService::puertoDeNombre($f->name);
            $candidatas = $cajasDe($f);
            $varios = ! $f->mapared_layer_id && count($distritos[NomenclaturaCaja::leer($f->name)[1]] ?? []) > 1;
            if ($n === null || count($candidatas) !== 1 || $varios) {
                return $f->name;
            }

            return $this->codigoCaja(reset($candidatas), (int) array_key_first($candidatas)).":{$n}";
        };

        // Ocupantes de cada puerto según las tres fuentes: catálogo, ficha y mapa. Todo en ids de `clients`.
        $puertos = [];
        $deCmi = DB::table('client_main_information')->pluck('client_id', 'id');
        foreach ($catalogo as $n) {
            $puertos[$claveDePuerto($n)][(int) $n->client_id]['catálogo'] = true;
        }
        foreach ($fichas as $cid => $v) {
            if (isset($clientes[$cid], $filas[$v])) {
                $puertos[$claveDePuerto($filas[$v])][(int) $cid]['ficha'] = true;
            }
        }
        foreach (app(PuertoClienteService::class)->puertosDeCajas(array_keys($cajas)) as $layerId => $salidas) {
            foreach ($salidas as $n => $ocupantes) {
                foreach ($ocupantes as $cmi) {
                    if ($cmi && isset($deCmi[$cmi])) {
                        $puertos[$this->codigoCaja($cajas[$layerId], $layerId).":{$n}"][(int) $deCmi[$cmi]]['mapa'] = true;
                    }
                }
            }
        }

        $casos = array_fill_keys(array_keys(self::CASOS), []);
        $puertosDeCliente = [];
        $compartidos = [];
        $porFuente = ['catálogo' => 0, 'ficha' => 0, 'mapa' => 0, 'solo al cruzar fuentes' => 0];
        foreach ($puertos as $puerto => $ids) {
            if (count(array_intersect_key($ids, $clientes)) && count($ids) > 1) {
                $solas = false;
                foreach (['catálogo', 'ficha', 'mapa'] as $fuente) {
                    if (count(array_filter($ids, fn ($f) => isset($f[$fuente]))) > 1) {
                        $porFuente[$fuente]++;
                        $solas = true;
                    }
                }
                $porFuente['solo al cruzar fuentes'] += $solas ? 0 : 1;
            }
            foreach (array_keys($ids) as $cid) {
                $puertosDeCliente[$cid][] = $puerto;
                if (count($ids) > 1 && isset($clientes[$cid])) {
                    $compartidos[$puerto] = true;
                    $nombre = $noms[$cid][0]->name ?? $filas[$fichas[$cid] ?? 0]->name ?? null;
                    $casos['puerto_compartido'][] = [$cid, $puerto, $this->zonaDe($nombre)];
                }
            }
        }

        foreach ($clientes as $cid => $c) {
            $nom = $noms[$cid][0] ?? null;
            $ficha = $filas[$fichas[$cid] ?? 0] ?? null;
            $onu = $onus[$cid] ?? null;
            $ref = $nom ?? $ficha;
            $codigo = $ref->name ?? null;
            $zona = $this->zonaDe($codigo) ?? ($onu['zona'] ?? null) ?? 'sin zona';
            $anota = function (string $caso, ?string $detalle = null) use (&$casos, $cid, $codigo, $zona) {
                $casos[$caso][] = [$cid, $detalle ?? $codigo ?? $zona, $zona];
            };

            if (! $nom) {
                $anota('sin_nomenclatura');
            }
            if ($ficha && (! $nom || $nom->id !== $ficha->id)) {
                $anota('ficha_distinta', $ficha->name);
            }
            // «D1Z1C2:3» por nombre y «caja#N:3» de una caja sin clave son probablemente el mismo puerto: no se
            // afirma que sean dos; se reporta aparte.
            $suyos = $puertosDeCliente[$cid] ?? [];
            $sinClave = preg_filter('/^caja#\d+:(\d+)$/', '$1', $suyos);
            $sinCotejar = array_filter($suyos, fn ($p) => ! str_starts_with($p, 'caja#')
                && in_array((string) PuertoClienteService::puertoDeNombre($p), $sinClave, true));
            if ($sinCotejar) {
                $anota('mapa_sin_cotejar', implode(' / ', $suyos));
                $suyos = array_diff($suyos, $sinCotejar);
            }
            if (count($suyos) > 1) {
                $anota('cliente_en_dos_puertos', implode(' / ', $suyos));
            }

            $caja = null;
            if ($ref) {
                $candidatas = $cajasDe($ref);
                $enRed = array_filter($candidatas, fn ($x) => $x['red']);
                if (! $candidatas) {
                    $anota('caja_inexistente');
                } elseif (! $enRed) {
                    $anota('caja_en_proyectos');
                } else {
                    if (! $ref->mapared_layer_id) {
                        $anota('caja_sin_liga');
                    }
                    // Con la misma clave en varias cajas y sin liga no se sabe cuál es: no se mide distancia.
                    $caja = count($enRed) === 1 ? reset($enRed) : null;
                }
            }

            $punto = $c['geo_data'] ?? $c['geodata'];
            if (! $punto) {
                $anota('sin_coordenadas');
                if ($ref) {
                    $anota('nomenclatura_sin_coordenadas', "{$codigo} · fila {$ref->id}");
                }
            } else {
                if (! $c['geo_data']) {
                    $anota('solo_geodata');
                } elseif ($c['geodata'] && MapaRedDrop::haversine(...array_merge($c['geo_data'], $c['geodata'])) > 20) {
                    $anota('coordenadas_distintas');
                }
                if (! isset($conDrop[$cid]) && ! isset($dropMapa[$c['cmi']])) {
                    $anota('sin_drop');
                }
                if ($caja && $caja['punto']) {
                    $m = MapaRedDrop::haversine(...array_merge($caja['punto'], $punto));
                    if ($m > $umbral) {
                        $anota('lejos_de_caja', $codigo.' · '.($m > 1000 ? 'más de 1 km' : round($m).' m'));
                    }
                }
            }

            if (! $onu) {
                $anota('sin_onu');
            } elseif ($codigo && ($z = $this->zonaDe($codigo))) {
                if ($onu['zona'] && $onu['zona'] !== $z) {
                    $anota('onu_otra_zona', "{$codigo} · ONU en {$onu['zona']}");
                }
                if (isset($ponDeZona[$z]) && $onu['pon'] !== null && $onu['pon'] !== $ponDeZona[$z]) {
                    $anota('onu_otro_pon', "{$codigo} · ONU en PON {$onu['pon']}, zona en {$ponDeZona[$z]}");
                }
            }
        }

        $this->imprimir($clientes, $casos, $compartidos, $umbral);
        $solo = $this->option('caso');
        if (! $solo || in_array('puerto_compartido', $solo, true)) {
            $this->line('Puertos compartidos según la fuente: '.implode(', ', array_map(fn ($k) => "{$k} {$porFuente[$k]}", array_keys($porFuente))));
        }
        if (! $solo) {
            $this->imprimirCajas($cajas);
        }

        return self::SUCCESS;
    }

    /** @return array<int,array{cmi:int,estado:string,geo_data:?array,geodata:?array}> */
    private function clientes(): array
    {
        $out = [];
        $q = DB::table('client_main_information')->whereNull('deleted_at')->whereIn('estado', self::ESTADOS)->orderBy('id')
            ->get(['id', 'client_id', 'estado', 'geo_data', 'geodata']);
        foreach ($q as $f) {
            $out[(int) $f->client_id] ??= ['cmi' => (int) $f->id, 'estado' => $f->estado,
                'geo_data' => $this->punto($f->geo_data), 'geodata' => $this->punto($f->geodata)];
        }

        return $out;
    }

    /** Cajas de clientes (service_box). */
    private function cajas(): array
    {
        $conSplitter = DB::table('mapared_devices')->where('type', 'splitter')->pluck('layer_id')
            ->merge(DB::table('mapared_caja_salidas')->pluck('layer_id'))->flip();
        $conNoms = DB::table('nomenclatures')->whereNotNull('mapared_layer_id')->distinct()->pluck('mapared_layer_id')->flip();
        $out = [];
        foreach (DB::table('mapared_layers')->where('dialog', 'service_box')->orderBy('id')->get(['id', 'classification', 'nombre_gen', 'coords', 'data']) as $l) {
            $d = json_decode((string) $l->data, true) ?: [];
            $p = json_decode((string) $l->coords, true);
            $distrito = (int) ($d['distrito'] ?? 0);
            $zona = (int) ($d['zona'] ?? 0);
            $numero = (int) ($d['caja'] ?? 0);
            $out[(int) $l->id] = [
                'red' => $l->classification === 'network',
                'clave' => $zona && $numero ? "Z{$zona}C{$numero}" : NomenclaturaCaja::leer($l->nombre_gen)[1],
                'punto' => isset($p['lat'], $p['lng']) ? $this->punto("{$p['lat']},{$p['lng']}") : null,
                'splitter' => isset($conSplitter[$l->id]),
                'noms' => isset($conNoms[$l->id]),
                'datos' => $distrito && $zona,
            ];
        }

        return $out;
    }

    /** @return array{0:array<int,array{zona:?string,pon:?string}>,1:array<string,string>} ONU por cliente y PON mayoritario por zona */
    private function onus(): array
    {
        $porCliente = [];
        $conteo = [];
        foreach (DB::table('olt_onus')->orderBy('id')->get(['client_id', 'olt_id', 'board', 'port', 'zone_name']) as $o) {
            $zona = preg_match('/^D(\d+)[\s_]*Z(?:ONA)?[\s_]*(\d+)/i', trim((string) $o->zone_name), $m) ? 'D'.(int) $m[1].'Z'.(int) $m[2] : null;
            $pon = $o->board !== null && $o->port !== null ? "OLT{$o->olt_id} {$o->board}/{$o->port}" : null;
            if ($zona && $pon) {
                $conteo[$zona][$pon] = ($conteo[$zona][$pon] ?? 0) + 1;
            }
            if ($o->client_id) {
                $porCliente[(int) $o->client_id] = ['zona' => $zona, 'pon' => $pon];
            }
        }
        $mayoritario = [];
        foreach ($conteo as $zona => $pons) {
            arsort($pons);
            $mayoritario[$zona] = array_key_first($pons);
        }

        return [$porCliente, $mayoritario];
    }

    private function codigoCaja(array $caja, int $layerId): string
    {
        return "caja#{$layerId}".($caja['clave'] ? " {$caja['clave']}" : '');
    }

    private function zonaDe(?string $codigo): ?string
    {
        return preg_match('/^D(\d+)Z(\d+)C/', (string) $codigo, $m) ? "D{$m[1]}Z{$m[2]}" : null;
    }

    /** @return ?array{0:float,1:float} */
    private function punto(?string $texto): ?array
    {
        $p = array_map('trim', explode(',', (string) $texto));
        if (count($p) !== 2 || ! is_numeric($p[0]) || ! is_numeric($p[1])) {
            return null;
        }
        [$lat, $lng] = [(float) $p[0], (float) $p[1]];

        return abs($lat) <= 90 && abs($lng) <= 180 && ! ($lat == 0 && $lng == 0) ? [$lat, $lng] : null;
    }

    private function imprimir(array $clientes, array $casos, array $compartidos, int $umbral): void
    {
        $totales = array_count_values(array_column($clientes, 'estado'));
        $this->info('== Descuadres de nomenclatura (#3102, solo lectura) ==');
        $this->line('Clientes revisados: '.count($clientes).' ('.implode(', ', array_map(fn ($e) => "{$e} ".($totales[$e] ?? 0), self::ESTADOS)).')');
        $this->line("Umbral de distancia: {$umbral} m. Puertos compartidos: ".count($compartidos));

        $definidos = self::CASOS;
        if ($solo = $this->option('caso')) {
            $definidos = array_intersect_key($definidos, array_flip($solo));
            $casos = array_intersect_key($casos, $definidos);
        }

        $tabla = [];
        $zonas = [];
        foreach ($definidos as $caso => $titulo) {
            $ids = array_unique(array_column($casos[$caso], 0));
            $porEstado = array_count_values(array_map(fn ($i) => $clientes[$i]['estado'], $ids));
            $tabla[] = [$caso, $titulo, count($ids), ...array_map(fn ($e) => $porEstado[$e] ?? 0, self::ESTADOS)];
            foreach ($casos[$caso] as [$cid, , $zona]) {
                $zonas[$zona ?? 'sin zona'][$caso][$cid] = true;
            }
        }
        $this->table(['caso', 'descripción', 'clientes', ...self::ESTADOS], $tabla);

        $this->line('-- Por zona (clientes por caso) --');
        ksort($zonas, SORT_NATURAL);
        foreach ($zonas as $zona => $porCaso) {
            $this->line("{$zona}: ".implode(', ', array_map(fn ($k) => "{$k}=".count($porCaso[$k]), array_keys($porCaso))));
        }

        $this->line('-- Muestra por caso (códigos) --');
        $muestra = max(0, (int) $this->option('muestra'));
        foreach ($casos as $caso => $filas) {
            if ($this->option('listar')) {
                foreach ($filas as [$cid, $detalle]) {
                    $this->line("{$caso}\tcliente {$cid}\t{$detalle}");
                }
            } elseif ($filas) {
                $this->line("{$caso}: ".implode(' | ', array_slice(array_values(array_unique(array_column($filas, 1))), 0, $muestra)));
            }
        }
    }

    private function imprimirCajas(array $cajas): void
    {
        $this->line('-- Cajas de clientes (service_box) --');
        foreach (['en Red' => true, 'en Proyectos' => false] as $titulo => $red) {
            $g = array_filter($cajas, fn ($c) => $c['red'] === $red);
            $sin = array_filter($g, fn ($c) => $c['splitter'] && ! $c['noms']);
            $this->line(sprintf('%s: %d cajas · con splitter %d · con splitter y sin nomenclaturas %d (de ellas sin distrito/zona en la ficha %d)',
                $titulo, count($g), count(array_filter($g, fn ($c) => $c['splitter'])), count($sin), count(array_filter($sin, fn ($c) => ! $c['datos']))));
            if ($sin) {
                $this->line('  muestra: '.implode(' | ', array_map(fn ($id) => $this->codigoCaja($sin[$id], $id), array_slice(array_keys($sin), 0, (int) $this->option('muestra')))));
            }
        }
    }
}
