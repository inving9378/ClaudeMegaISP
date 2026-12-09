<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;

/**
 * Item #1655 — auditoría (solo lectura) de la cadena de luz por puerto PON: dónde se corta.
 *
 * Para cada puerto PON (salida) de las OLTs del mapa corre `RutaLuzService::desdePuertoPon` y resume el
 * árbol: cajas y clientes alcanzados, tramos sin distancia, splitters sin relación y nodos «hoja» que no
 * son puerto de cliente (posible corte: el último nodo al que llega la luz, con su caja si la tiene).
 * No modifica ningún servicio existente. Sin nombres de clientes: a lo más «Cliente #id».
 *
 * Clasificación: sin_salida = la luz no sale del PON; completa = la luz LLEGA A CLIENTES (las ramas que terminan
 * sin cliente se cuentan aparte en hojas_sin_cliente: un splitter con salidas libres o un puerto de ODF sin usar
 * es normal en la red); parcial = la luz sale pero no llega a ningún cliente, o el árbol se truncó.
 * (Antes «completa» exigía cero ramas sin cliente y en dev daba 0 de 272 PON; 49 sí llegan a clientes.)
 */
class CadenaLuzAuditoriaService
{
    public const ORDEN = ['sin_salida' => 0, 'parcial' => 1, 'completa' => 2];

    public function __construct(private RutaLuzService $ruta)
    {
    }

    /** Puertos PON (salidas de OLT) a auditar: [{puerto_id, olt_id}], filtrables por OLT y con tope. */
    public function puertosPon(?int $oltId = null, ?int $limite = null): array
    {
        $q = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.type', 'olt')->where('p.type', 'out')->orderBy('d.id')->orderBy('p.id');
        if ($oltId) {
            $q->where('d.id', $oltId);
        }
        if ($limite) {
            $q->limit($limite);
        }

        return $q->get(['p.id as puerto_id', 'd.id as olt_id'])->map(fn ($f) => ['puerto_id' => (int) $f->puerto_id, 'olt_id' => (int) $f->olt_id])->all();
    }

    /** Audita los puertos dados y devuelve las filas ordenadas de peor a mejor. */
    public function auditar(array $puertos): array
    {
        $filas = [];
        foreach ($puertos as $p) {
            $arbol = $this->ruta->desdePuertoPon((int) $p['puerto_id']);
            $filas[] = $this->resumirArbol($arbol) + ['site' => $this->siteDeOlt((int) $p['olt_id'])];
        }
        return $this->ordenar($filas);
    }

    /** Ordena filas de peor a mejor (lo usa también el job por tramos #2667 al juntar los tramos). */
    public function ordenar(array $filas): array
    {
        usort($filas, fn ($a, $b) => [self::ORDEN[$a['estado']], $a['clientes']] <=> [self::ORDEN[$b['estado']], $b['clientes']]);

        return $filas;
    }

    /** Resumen de UN árbol de RutaLuzService (puro: sin acceso a BD, probable con un árbol sintético). */
    public function resumirArbol(array $arbol): array
    {
        $nodos = $arbol['nodos'] ?? [];
        $porId = array_column($nodos, null, 'id');
        $conHijos = [];
        foreach ($nodos as $n) {
            if ($n['padre'] ?? null) {
                $conHijos[$n['padre']] = true;
            }
        }
        $cajas = [];
        $sinDistancia = $splittersSinRelacion = 0;
        $cortes = [];
        foreach ($nodos as $n) {
            if (! empty($n['caja_id'])) {
                $cajas[(int) $n['caja_id']] = true;
            }
            if ($n['tipo'] === 'tramo' && ! empty($n['sin_distancia'])) {
                $sinDistancia++;
            }
            if ($n['tipo'] === 'splitter' && empty($n['relacion'])) {
                $splittersSinRelacion++;
            }
            if (! isset($conHijos[$n['id']]) && ! in_array($n['tipo'], ['puerto_cliente', 'olt_pon'], true)) {
                $cortes[] = $this->corte($n, $porId);
            }
        }
        $clientes = (int) ($arbol['total_clientes'] ?? 0);
        $truncado = (bool) ($arbol['truncado'] ?? false);
        $sinSalida = count($nodos) <= 1;
        $estado = $sinSalida ? 'sin_salida' : ($clientes > 0 && ! $truncado ? 'completa' : 'parcial');
        $o = $arbol['origen'] ?? null;

        return [
            'puerto_id' => (int) ($arbol['puerto_id'] ?? 0),
            'olt' => $o['olt'] ?? null,
            'tarjeta' => $o['tarjeta'] ?? null,
            'puerto' => $o['puerto'] ?? null,
            'estado' => $estado,
            'cajas' => count($cajas),
            'clientes' => $clientes,
            'tramos_sin_distancia' => $sinDistancia,
            'splitters_sin_relacion' => $splittersSinRelacion,
            'hojas_sin_cliente' => count($cortes),
            'cortes' => array_slice($cortes, 0, 5),
            'truncado' => $truncado,
        ];
    }

    /** Último nodo al que llega la luz y su caja (la propia o la del ancestro más cercano que la tenga). */
    private function corte(array $hoja, array $porId): array
    {
        $caja = null;
        for ($x = $hoja; $x !== null; $x = isset($x['padre']) ? ($porId[$x['padre']] ?? null) : null) {
            if (! empty($x['caja_id'])) {
                $caja = (int) $x['caja_id'];
                break;
            }
        }

        // Un «equipo» genérico se rotula con el nombre guardado del equipo, que en el modelo viejo puede ser el de
        // una persona: no se guarda (el JSON queda en storage y se muestra en pantalla). Tipo y caja bastan.
        $etiqueta = $hoja['tipo'] === 'equipo' ? null : ($hoja['etiqueta'] ?? null);

        return ['tipo' => $hoja['tipo'], 'etiqueta' => $etiqueta, 'caja_id' => $caja];
    }

    private function siteDeOlt(int $oltId): ?string
    {
        $layer = DB::table('mapared_devices')->where('id', $oltId)->value('layer_id');

        return $layer ? DB::table('mapared_layers')->where('id', $layer)->value('text') : null;
    }

    /** Totales por estado de las filas auditadas. */
    public function totales(array $filas): array
    {
        $t = ['completa' => 0, 'parcial' => 0, 'sin_salida' => 0, 'total' => count($filas)];
        foreach ($filas as $f) {
            $t[$f['estado']]++;
        }

        return $t;
    }
}
