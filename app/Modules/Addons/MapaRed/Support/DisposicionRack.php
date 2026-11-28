<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedRackUnidadLibre;

/**
 * #1331 (Fase A de #1330) — reglas de la disposición de los equipos dentro del rack.
 *
 * Las U se cuentan desde arriba: un equipo con rack_u = 3 y alto_u = 2 ocupa la 3 y la 4.
 * Las funciones puras reciben todo por parámetro (se prueban sin Laravel, ver
 * tests/Unit/DisposicionRackTest.php); `layoutEfectivo()` tiene su gemela en
 * resources/js/components/module/mapared/helper/disposicionRack.js y las dos deben dar lo mismo.
 */
final class DisposicionRack
{
    /** Orden en que la pantalla apilaba los equipos antes de #1331 (sin disposición guardada). */
    public const ORDEN_TIPOS = ['router', 'switch', 'organizer', 'olt', 'splitter'];

    /**
     * #1657 — ODF con la cuadrícula exacta que pidió el usuario (data.cuadricula): sus U salen de las FILAS.
     * Mismos valores que helper/placaRack.js y su gemelo disposicionRack.js (CUADRICULA): cabecera 20 + relleno
     * 2 × 3 px, separación 5 px, puerto mínimo de 30 px de alto (26 en ODF de 73 puertos o más), 1U ≥ 56 px.
     */
    public const CUADRICULA = ['alto_u_px' => 56, 'fijo_px' => 26, 'gap_px' => 5, 'alto_min_px' => 30, 'alto_min_denso_px' => 26, 'denso_desde' => 73, 'encabezado_fibra_px' => 11];

    /**
     * U que necesita una cuadrícula de `filas` × `columnas` con el puerto mínimo ratificado. #1663: en modo buffer de 12
     * se suman los dos encabezados de colores de fibra (arriba y, salvo que se apague con data.fibras_abajo, también abajo; 10 px + 1 px de separación cada uno).
     * #1672: `$fibrasAbajo` (por defecto true) cuenta 1 o 2 encabezados.
     */
    public static function uParaCuadricula(int $filas, int $columnas, bool $buffer = false, bool $fibrasAbajo = true): int
    {
        $c = self::CUADRICULA;
        $f = max(1, $filas);
        $col = max(1, $columnas);
        $n = $f * $col;
        $min = $n >= $c['denso_desde'] ? $c['alto_min_denso_px'] : $c['alto_min_px'];
        $encabezados = $buffer && $col === 12 ? ($fibrasAbajo ? 2 : 1) * $c['encabezado_fibra_px'] : 0;
        $alto = $c['fijo_px'] + $encabezados + $f * $min + ($f - 1) * $c['gap_px'];

        return max(1, (int) ceil($alto / $c['alto_u_px']));
    }

    // ── #1663: motor ÚNICO de disposición de puertos (gemelo de disposicionRack.js; mismos casos en las pruebas) ──
    public const ORDENES_DISPOSICION = ['impares_arriba', 'pares_arriba', 'por_filas'];

    /** filas 1|2, origen izq|der (dónde está el puerto 1) y orden con 2 filas; lo que no se reconoce va al valor por defecto. */
    public static function normalizarDisposicion(?array $d): array
    {
        return [
            'filas' => (int) ($d['filas'] ?? 1) === 2 ? 2 : 1,
            'origen' => ($d['origen'] ?? null) === 'der' ? 'der' : 'izq',
            'orden' => in_array($d['orden'] ?? null, self::ORDENES_DISPOSICION, true) ? $d['orden'] : 'impares_arriba',
        ];
    }

    /** #1673 — origen del panel (puerto 1 a la izquierda o a la derecha de su cuadrícula); con modo buffer de 12 siempre «izq». */
    public static function normalizarOrigenPanel(mixed $origen, bool $buffer = false): string
    {
        return ! $buffer && $origen === 'der' ? 'der' : 'izq';
    }

    /** Fila y columna (desde 1; columna contada desde la izquierda) de cada número 1..total. El número no cambia. */
    public static function posicionesPuertos(int $total, ?array $disposicion): array
    {
        $d = self::normalizarDisposicion($disposicion);
        $n = max(0, $total);
        $columnas = $d['filas'] === 2 ? (int) ceil($n / 2) : $n;
        $posiciones = [];
        for ($k = 1; $k <= $n; $k++) {
            $fila = 1;
            $paso = $k;
            if ($d['filas'] === 2 && $d['orden'] === 'por_filas') {
                $fila = $k <= $columnas ? 1 : 2;
                $paso = $k <= $columnas ? $k : $k - $columnas;
            } elseif ($d['filas'] === 2) {
                $paso = (int) ceil($k / 2);
                $fila = ($d['orden'] === 'impares_arriba') === ($k % 2 === 1) ? 1 : 2;
            }
            $posiciones[] = ['numero' => $k, 'fila' => $fila, 'columna' => $d['origen'] === 'der' ? $columnas - $paso + 1 : $paso];
        }

        return ['filas' => $n ? $d['filas'] : 0, 'columnas' => $columnas, 'posiciones' => $posiciones];
    }

    /** «1 → 24», «24 ← 1» o «2 filas · impares arriba». */
    public static function etiquetaRegla(?array $disposicion, int $primero = 1, int $ultimo = 1): string
    {
        $d = self::normalizarDisposicion($disposicion);
        if ($d['filas'] === 2) {
            return '2 filas · '.['impares_arriba' => 'impares arriba', 'pares_arriba' => 'pares arriba', 'por_filas' => 'por filas'][$d['orden']];
        }

        return $d['origen'] === 'der' ? "{$ultimo} ← {$primero}" : "{$primero} → {$ultimo}";
    }

    public static function uMinimasDisposicion(?array $disposicion): int
    {
        return $disposicion && self::normalizarDisposicion($disposicion)['filas'] === 2 ? 2 : 1;
    }

    /** Alto por defecto, en U, de un equipo según su tipo (organizador: por puertos por lado; con cuadrícula pedida, por filas). */
    public static function altoPorDefecto(string $tipo, ?array $data, array $altoPorTipo, int $puertosPorU): int
    {
        if ($tipo === 'organizer' && ! empty($data['cuadricula']) && (int) ($data['rows'] ?? 0) > 0 && (int) ($data['columns'] ?? 0) > 0) {
            return self::uParaCuadricula((int) $data['rows'], (int) $data['columns'], ! empty($data['buffer12']), ($data['fibras_abajo'] ?? true) !== false);
        }
        if (($tipo === 'router' || $tipo === 'switch') && ! empty($data['disposicion']) && is_array($data['disposicion'])) {
            return max(self::uMinimasDisposicion($data['disposicion']), (int) ($altoPorTipo[$tipo] ?? 1));
        }
        if ($tipo === 'organizer') {
            $porLado = (int) ($data['rows'] ?? 0) * (int) ($data['columns'] ?? 0);

            return max(1, (int) ceil($porLado / max(1, $puertosPorU)));
        }

        return max(1, (int) ($altoPorTipo[$tipo] ?? 1));
    }

    /**
     * Revisa la disposición de UN rack.
     *
     * @param  array<int, array{id:int, nombre?:string, rack_u:int, alto_u:int}>  $equipos
     * @return array<int, array{id:int, motivo:string}>  vacío = válida
     */
    public static function validar(array $equipos, int $capacidad): array
    {
        $errores = [];
        $enRango = [];

        foreach ($equipos as $e) {
            $u = (int) $e['rack_u'];
            $alto = (int) $e['alto_u'];
            $fin = $u + $alto - 1;

            if ($alto < 1) {
                $errores[] = ['id' => (int) $e['id'], 'motivo' => 'La altura debe ser de al menos 1U.'];
            } elseif ($u < 1) {
                $errores[] = ['id' => (int) $e['id'], 'motivo' => 'La U inicial debe ser 1 o mayor.'];
            } elseif ($fin > $capacidad) {
                $errores[] = ['id' => (int) $e['id'], 'motivo' => "No cabe: ocuparía de la U {$u} a la U {$fin} y el rack tiene {$capacidad}U."];
            } else {
                $enRango[] = $e;
            }
        }

        usort($enRango, fn ($a, $b) => [$a['rack_u'], $a['id']] <=> [$b['rack_u'], $b['id']]);
        $total = count($enRango);
        for ($i = 0; $i < $total; $i++) {
            $b = $enRango[$i];
            $bFin = $b['rack_u'] + $b['alto_u'] - 1;
            for ($j = 0; $j < $i; $j++) {
                $a = $enRango[$j];
                $aFin = $a['rack_u'] + $a['alto_u'] - 1;
                if ($a['rack_u'] <= $bFin && $b['rack_u'] <= $aFin) {
                    $nombre = $a['nombre'] ?? ('equipo #' . $a['id']);
                    $errores[] = ['id' => (int) $b['id'], 'motivo' => "Se encima con «{$nombre}» (U {$a['rack_u']} a {$aFin})."];
                    break;
                }
            }
        }

        return $errores;
    }

    /**
     * #2182 — por qué un equipo de $alto U no cabe desde la U $u junto a los demás del rack (null = sí cabe).
     * Solo revisa el lugar pedido: lo que los demás ya tengan encimado no cuenta. Gemela en disposicionRack.js.
     *
     * @param  array<int, array{nombre:string, rack_u:int, alto_u:int}>  $otros
     */
    public static function motivoNoCabe(array $otros, int $u, int $alto, int $capacidad): ?string
    {
        $fin = $u + $alto - 1;
        if ($u < 1) {
            return 'No cabe: quedaría arriba de la U 1.';
        }
        if ($fin > $capacidad) {
            return "No cabe: ocuparía de la U {$u} a la U {$fin} y el rack tiene {$capacidad}U.";
        }
        foreach ($otros as $o) {
            $finOtro = $o['rack_u'] + $o['alto_u'] - 1;
            if ($u <= $finOtro && $o['rack_u'] <= $fin) {
                return "No cabe: se encima con «{$o['nombre']}» (U {$o['rack_u']} a {$finOtro}).";
            }
        }

        return null;
    }

    /**
     * Primera U libre (desde arriba) donde cabe un equipo de $alto U, o null si ya no cabe.
     *
     * @param  array<int, array{0:int, 1:int}>  $ocupados  [[u inicial, alto], ...]
     */
    public static function primerHuecoLibre(array $ocupados, int $alto, int $capacidad): ?int
    {
        $alto = max(1, $alto);
        for ($u = 1; $u + $alto - 1 <= $capacidad; $u++) {
            $choca = null;
            foreach ($ocupados as [$ini, $h]) {
                if ($u <= $ini + $h - 1 && $ini <= $u + $alto - 1) {
                    $choca = $ini + $h - 1;
                    break;
                }
            }
            if ($choca === null) {
                return $u;
            }
            $u = $choca; // el for suma 1: sigue justo debajo del equipo con el que chocó
        }

        return null;
    }

    /**
     * Dónde va cada equipo de un rack, guardado o no.
     *  - Rack sin nada guardado: apilados sin huecos en el orden de siempre (tipo, luego id).
     *  - Rack con algo guardado: lo guardado se respeta; lo que no tiene lugar (p. ej. un equipo
     *    nuevo) va, por id, a la primera U libre donde quepa, o debajo del último si ya no cabe.
     *
     * @param  array<int, array{id:int, type:string, rack_u:?int, alto_u:int}>  $equipos  alto_u ya resuelto
     * @return array<int, array{rack_u:int, alto_u:int, guardado:bool, cabe:bool}>  por id
     */
    public static function layoutEfectivo(array $equipos, int $capacidad): array
    {
        $orden = array_flip(self::ORDEN_TIPOS);
        $res = [];
        $guardados = array_values(array_filter($equipos, fn ($e) => $e['rack_u'] !== null));
        $sinLugar = array_values(array_filter($equipos, fn ($e) => $e['rack_u'] === null));

        if ($guardados === []) {
            usort($sinLugar, fn ($a, $b) => [$orden[$a['type']] ?? 99, $a['id']] <=> [$orden[$b['type']] ?? 99, $b['id']]);
            $u = 1;
            foreach ($sinLugar as $e) {
                $res[$e['id']] = ['rack_u' => $u, 'alto_u' => $e['alto_u'], 'guardado' => false, 'cabe' => $u + $e['alto_u'] - 1 <= $capacidad];
                $u += $e['alto_u'];
            }

            return $res;
        }

        $ocupados = [];
        $finMax = 0;
        foreach ($guardados as $e) {
            $res[$e['id']] = ['rack_u' => (int) $e['rack_u'], 'alto_u' => $e['alto_u'], 'guardado' => true, 'cabe' => $e['rack_u'] + $e['alto_u'] - 1 <= $capacidad];
            $ocupados[] = [(int) $e['rack_u'], $e['alto_u']];
            $finMax = max($finMax, $e['rack_u'] + $e['alto_u'] - 1);
        }
        usort($sinLugar, fn ($a, $b) => $a['id'] <=> $b['id']);
        foreach ($sinLugar as $e) {
            $u = self::primerHuecoLibre($ocupados, $e['alto_u'], $capacidad);
            $cabe = $u !== null;
            $u ??= $finMax + 1;
            $res[$e['id']] = ['rack_u' => $u, 'alto_u' => $e['alto_u'], 'guardado' => false, 'cabe' => $cabe];
            $ocupados[] = [$u, $e['alto_u']];
            $finMax = max($finMax, $u + $e['alto_u'] - 1);
        }

        return $res;
    }

    // ── Con configuración (Laravel) ────────────────────────────────────────────────────────────

    /** Lo que la pantalla necesita para dibujar y validar igual que el servidor. */
    public static function paraPantalla(): array
    {
        $c = (array) config('mapared.disposicion', []);

        return [
            'capacidad_rack_u' => (int) ($c['capacidad_rack_u'] ?? 42),
            'canal_px' => (int) ($c['canal_px'] ?? 8),
            'alto_u_por_tipo' => (array) ($c['alto_u_por_tipo'] ?? ['router' => 1, 'switch' => 1, 'splitter' => 1, 'olt' => 2]),
            'puertos_por_u_organizador' => (int) ($c['puertos_por_u_organizador'] ?? 24),
            // #1332 — lienzo del site (racks y entradas).
            'pasillo_px' => (int) ($c['pasillo_px'] ?? 80),
            'margen_px' => (int) ($c['margen_px'] ?? 10),
            'cuadricula_px' => (int) ($c['cuadricula_px'] ?? 10),
            'min_px' => (int) ($c['min_px'] ?? 20),
        ];
    }

    public static function capacidad(MapaRedDevice $rack): int
    {
        return $rack->capacidad_u ?: self::paraPantalla()['capacidad_rack_u'];
    }

    public static function alto(MapaRedDevice $equipo): int
    {
        if ($equipo->alto_u) {
            return (int) $equipo->alto_u;
        }
        $c = self::paraPantalla();

        return self::altoPorDefecto((string) $equipo->type, is_array($equipo->data) ? $equipo->data : null, $c['alto_u_por_tipo'], $c['puertos_por_u_organizador']);
    }

    /**
     * Equipo recién creado dentro de un rack que ya tiene disposición guardada: lo deja en la
     * primera U libre donde cabe. En un rack nunca acomodado no guarda nada (la pantalla lo
     * apila en el orden de siempre); si el rack está lleno tampoco (la pantalla lo marca).
     */
    public static function ubicarNuevo(MapaRedDevice $equipo): void
    {
        if (! $equipo->parent_id || $equipo->rack_u !== null) {
            return;
        }
        $rack = MapaRedDevice::find($equipo->parent_id);
        if (! $rack || $rack->type !== 'rack') {
            return;
        }
        $hermanos = MapaRedDevice::where('parent_id', $rack->id)->where('id', '!=', $equipo->id)->get();
        // #2183 — el equipo nuevo evita las unidades libres; si solo cabe en ellas, las recorta.
        $libres = MapaRedRackUnidadLibre::where('rack_id', $rack->id)->get()->map(fn ($b) => [$b->unidad_inicial, $b->cantidad])->all();
        if ($libres === [] && $hermanos->whereNotNull('rack_u')->isEmpty()) {
            return;
        }

        $capacidad = self::capacidad($rack);
        $layout = self::layoutEfectivo($hermanos->map(fn ($h) => [
            'id' => (int) $h->id, 'type' => (string) $h->type, 'rack_u' => $h->rack_u, 'alto_u' => self::alto($h),
        ])->values()->all(), $capacidad);
        $ocupados = array_map(fn ($p) => [$p['rack_u'], $p['alto_u']], array_values($layout));

        $alto = self::alto($equipo);
        $u = self::primerHuecoLibre(array_merge($ocupados, $libres), $alto, $capacidad)
            ?? self::primerHuecoLibre($ocupados, $alto, $capacidad);
        if ($u !== null) {
            $equipo->forceFill(['rack_u' => $u, 'alto_u' => $alto])->save();
            UnidadesLibresRack::ocupar((int) $rack->id, $u, $alto);
        }
    }
}
