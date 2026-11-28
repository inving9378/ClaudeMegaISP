<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * #1668 (S2 de #1666) — «reconfigurar disposición» en modo SOLO REDIBUJAR.
 *
 * Calcula la configuración sugerida de dibujo de un equipo (ODF, router/switch; OLT solo se informa) y, si se pide,
 * la escribe SOLO en claves de mapared_devices.data. Nunca renombra ni renumera puertos, no toca conexiones, hilos,
 * zonas, mediciones ni rack_u; el alto_u solo crece (opción ajustar_u, #1761) hacia U libres contiguas debajo; si no alcanzan, avisa. Antes de escribir guarda un respaldo
 * (storage/app/mapared/respaldos) y registra antes/después en MapaRedHistorial; `deshacer()` lo restaura.
 */
class ReconfigurarDisposicionService
{
    /** Únicas claves de data que este servicio escribe o restaura. */
    public const CLAVES = ['cuadricula', 'columns', 'rows', 'buffer12', 'colores_hilo', 'fibras_abajo', 'disposicion', 'disposicion_supuesta', 'primera_tarjeta', 'primera_tarjeta_supuesta'];

    public const TIPOS = ['organizer', 'router', 'switch', 'olt'];

    /**
     * Máximo de puertos de datos con 1 sola fila en router/switch. Con 12 por fila el puerto mide ~45 px en un rack de
     * 640 px; con 24 en una fila quedaría en ~20 px (bajo el mínimo de 36), por eso arriba de 12 se sugieren 2 filas.
     */
    public const MAX_UNA_FILA = 12;

    /**
     * @return array{id:int,tipo:string,estado:string,cambios:array,u_necesarias:?int,u_actuales:?int,aviso_u:?string,motivo:?string,info:?string}
     *  estado: cambia | sin_cambio | omitido | informativo
     */
    public function propuesta(MapaRedDevice $equipo, array $opciones = []): array
    {
        $res = ['alto_nuevo' => null, 'id' => (int) $equipo->id, 'tipo' => (string) $equipo->type, 'estado' => 'sin_cambio', 'cambios' => [],
            'nuevo' => [], 'u_necesarias' => null, 'u_actuales' => null, 'aviso_u' => null, 'motivo' => null, 'info' => null];
        $data = $equipo->data;
        if (! is_array($data) && $data !== null) {
            return $this->omitir($res, 'data ilegible');
        }
        $data = (array) $data;

        $nuevo = match ((string) $equipo->type) {
            'organizer' => $this->propuestaOdf($equipo, $data, $res, ! empty($opciones['ajustar_u'])),
            'router', 'switch' => $this->propuestaSwitch($equipo, $data, $res),
            'olt' => $this->infoOlt($data, $res),
            default => (function () use (&$res) { $res = $this->omitir($res, 'tipo sin disposición configurable'); return []; })(),
        };
        if ($res['estado'] === 'omitido' || $res['estado'] === 'informativo') {
            return $res;
        }

        foreach ($nuevo as $k => $v) {
            if (! array_key_exists($k, $data) || $data[$k] !== $v) {
                $res['cambios'][$k] = ['antes' => $data[$k] ?? null, 'despues' => $v];
            }
        }
        $res['nuevo'] = $nuevo;
        $res['estado'] = $res['cambios'] ? 'cambia' : 'sin_cambio';

        $res['u_actuales'] = (int) DisposicionRack::alto($equipo);
        if ($res['alto_nuevo'] !== null) {
            $res['cambios']['alto_u'] = ['antes' => $equipo->alto_u, 'despues' => $res['alto_nuevo']];
            $res['estado'] = 'cambia';
        }
        if ($res['u_necesarias'] !== null && $res['u_necesarias'] > $res['u_actuales'] && $res['alto_nuevo'] === null) {
            $res['aviso_u'] = "Pide {$res['u_necesarias']}U y el equipo tiene {$res['u_actuales']}U (no se cambia: ajustarlo a mano).";
        }

        return $res;
    }

    private function omitir(array $res, string $motivo): array
    {
        $res['estado'] = 'omitido';
        $res['motivo'] = $motivo;

        return $res;
    }

    private function puertosPorLado(MapaRedDevice $e): int
    {
        $c = MapaRedDevicePort::where('device_id', $e->id)->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');

        return (int) max($c['in'] ?? 0, $c['out'] ?? 0);
    }

    /**
     * #1761: U libres contiguas DEBAJO del equipo en su rack (0 si no se puede saber: sin rack, sin rack_u guardado
     * o con algún hermano sin U guardada, que la pantalla acomoda sola). Nunca mueve a nadie.
     */
    private function uLibresDebajo(MapaRedDevice $e): int
    {
        if (! $e->parent_id || $e->rack_u === null) {
            return 0;
        }
        $rack = MapaRedDevice::find($e->parent_id);
        if (! $rack || $rack->type !== 'rack') {
            return 0;
        }
        $hermanos = MapaRedDevice::where('parent_id', $rack->id)->where('id', '!=', $e->id)->get(['id', 'rack_u', 'alto_u', 'type', 'data']);
        $fin = (int) $e->rack_u + (int) DisposicionRack::alto($e) - 1;
        $limite = DisposicionRack::capacidad($rack);
        foreach ($hermanos as $h) {
            if ($h->rack_u === null) {
                return 0;
            }
            if ((int) $h->rack_u > $fin) {
                $limite = min($limite, (int) $h->rack_u - 1);
            }
        }

        return max(0, $limite - $fin);
    }

    private function propuestaOdf(MapaRedDevice $e, array $data, array &$res, bool $ajustarU = false): array
    {
        $porLado = $this->puertosPorLado($e);
        $columnas = (int) ($data['columns'] ?? 0);
        $filas = (int) ($data['rows'] ?? 0);
        if ($porLado < 1 || $columnas < 1 || $filas < 1) {
            $res = $this->omitir($res, 'sin columnas/filas legibles o sin puertos');

            return [];
        }
        if ($filas * $columnas < $porLado) {
            $res = $this->omitir($res, "filas×columnas ({$filas}×{$columnas}) menor que los puertos por lado ({$porLado})");

            return [];
        }
        $nuevo = ['cuadricula' => true, 'columns' => $columnas, 'rows' => $filas];
        $buffer = $columnas === 12;
        if ($buffer) {
            $nuevo += ['buffer12' => true, 'colores_hilo' => 'tia598_12', 'fibras_abajo' => true];
        }
        $res['u_necesarias'] = DisposicionRack::uParaCuadricula($filas, $columnas, $buffer);

        // #1761 (decisión de Irving): sin mover a otros equipos. 1.º crecer hacia U libres contiguas debajo; 2.º versión compacta
        // (sin la franja de colores de abajo) si así cabe en las U actuales. Si ninguna cabe, solo se avisa.
        $actuales = (int) DisposicionRack::alto($e);
        if ($ajustarU && $res['u_necesarias'] > $actuales) {
            if ($actuales + $this->uLibresDebajo($e) >= $res['u_necesarias']) {
                $res['alto_nuevo'] = $res['u_necesarias'];
            } elseif ($buffer && DisposicionRack::uParaCuadricula($filas, $columnas, true, false) <= $actuales) {
                $nuevo['fibras_abajo'] = false;
                $res['u_necesarias'] = DisposicionRack::uParaCuadricula($filas, $columnas, true, false);
                $res['info'] = 'Versión compacta (sin franja de colores abajo): no hay U libres debajo.';
            }
        }

        return $nuevo;
    }

    private function propuestaSwitch(MapaRedDevice $e, array $data, array &$res): array
    {
        $datos = (int) MapaRedDevicePort::where('device_id', $e->id)->where('type', '!=', 'console')->count();
        if ($datos < 1) {
            $res = $this->omitir($res, 'sin puertos de datos');

            return [];
        }
        // #1790: un sentido ya capturado por una persona (sin marca de supuesto) no se pisa.
        if (! empty($data['disposicion']) && is_array($data['disposicion']) && empty($data['disposicion_supuesta'])) {
            return [];
        }
        $disp = DisposicionRack::normalizarDisposicion(
            $datos > self::MAX_UNA_FILA ? ['filas' => 2, 'origen' => 'izq', 'orden' => 'impares_arriba'] : ['filas' => 1, 'origen' => 'izq']
        );
        $res['u_necesarias'] = DisposicionRack::uMinimasDisposicion($disp);

        // #1790: sin dato físico el sentido es un SUPUESTO (se marca y se corrige desde el formulario del equipo).
        return ['disposicion' => $disp, 'disposicion_supuesta' => true];
    }

    private function infoOlt(array $data, array &$res): array
    {
        $res['estado'] = 'informativo';
        // El sentido vive en data.service_cards[i].order (#1614) y el primer número de tarjeta en data.primera_tarjeta (#1615).
        $tarjetas = (array) ($data['service_cards'] ?? []);
        $desc = count(array_filter($tarjetas, fn ($t) => is_array($t) && ($t['order'] ?? 'asc') === 'desc'));
        $res['info'] = 'OLT sin cambio. Tarjetas: '.count($tarjetas).($desc ? " ({$desc} con sentido «15 ← 0»)" : ' (todas «0 → 15»)').
            '; primera tarjeta: '.(isset($data['primera_tarjeta']) ? (int) $data['primera_tarjeta'] : 'por defecto (1)').'.';

        // #2029: «2 tarjetas → 0, 5 → 1» es solo el valor por defecto y queda marcado como SUPUESTO (se corrige con la liga
        // de OLT o el formulario). Un valor confirmado (sin la marca) no se pisa. El sentido (izq→der / der→izq) NO se toca.
        if (! array_key_exists('primera_tarjeta', $data) || ! empty($data['primera_tarjeta_supuesta'])) {
            $primera = count($tarjetas) === 2 ? 0 : 1;
            $res['estado'] = 'sin_cambio';
            $res['info'] .= " Valor por defecto: primera_tarjeta={$primera}, SUPUESTO (2 tarjetas → 0, las demás → 1); confirmar con la liga de OLT.";

            return ['primera_tarjeta' => $primera, 'primera_tarjeta_supuesta' => true];
        }

        return [];
    }

    /** Huella de los puertos del equipo y de sus conexiones (para comprobar que nada cambió). */
    public function huella(int $equipoId): string
    {
        $puertos = MapaRedDevicePort::where('device_id', $equipoId)->orderBy('id')->get(['id', 'name', 'type'])
            ->map(fn ($p) => [$p->id, $p->name, $p->type])->all();
        $ids = array_column($puertos, 0);
        $conex = $ids ? DB::table('mapared_devices_ports_connections')
            ->where(fn ($q) => $q->whereIn('from_id', $ids)->where('from_type', MapaRedDevicePort::class))
            ->orWhere(fn ($q) => $q->whereIn('to_id', $ids)->where('to_type', MapaRedDevicePort::class))
            ->orderBy('id')->get(['id', 'from_id', 'from_type', 'to_id', 'to_type'])->map(fn ($c) => (array) $c)->all() : [];

        return md5(json_encode([$puertos, $conex]));
    }

    /**
     * Aplica las propuestas. NUNCA toca puertos ni U. Devuelve ['archivo' => ruta|null, 'equipos' => [id => 'aplicado'|motivo]].
     *
     * @param  iterable<MapaRedDevice>  $equipos
     */
    public function aplicar(iterable $equipos, ?callable $confirmar = null, array $opciones = []): array
    {
        $resultado = ['archivo' => null, 'equipos' => []];
        $lista = [];
        foreach ($equipos as $e) {
            $p = $this->propuesta($e, $opciones);
            if ($p['estado'] === 'omitido') {
                $resultado['equipos'][$e->id] = 'omitido: '.$p['motivo'];
            } elseif ($p['estado'] !== 'cambia') {
                $resultado['equipos'][$e->id] = 'sin cambio';
            } elseif ($confirmar && ! $confirmar($e, $p)) {
                $resultado['equipos'][$e->id] = 'omitido: no confirmado';
            } else {
                $lista[] = [$e, $p];
            }
        }
        if (! $lista) {
            return $resultado;
        }

        $dir = storage_path('app/mapared/respaldos');
        File::ensureDirectoryExists($dir);
        $archivo = $dir.'/disposicion-'.now()->format('Ymd-His').'.json';
        $n = 1;
        while (File::exists($archivo)) {
            $archivo = $dir.'/disposicion-'.now()->format('Ymd-His').'-'.(++$n).'.json';
        }
        File::put($archivo, json_encode([
            'creado' => now()->toDateTimeString(),
            'claves' => self::CLAVES,
            'equipos' => array_map(fn ($x) => ['id' => (int) $x[0]->id, 'data_anterior' => $x[0]->data, 'alto_u_anterior' => $x[0]->alto_u], $lista),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $resultado['archivo'] = $archivo;

        foreach ($lista as [$e, $p]) {
            $antes = $this->huella($e->id);
            $anterior = $this->soloClaves((array) $e->data);
            DB::transaction(function () use ($e, $p, $anterior) {
                $e->data = array_merge((array) $e->data, $p['nuevo']);
                if ($p['alto_nuevo'] !== null) {
                    $e->alto_u = $p['alto_nuevo'];
                }
                $e->save();
                MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $e->id, 'data', $anterior, $this->soloClaves((array) $e->data));
            });
            if ($this->huella($e->id) !== $antes) {
                $resultado['equipos'][$e->id] = 'ALERTA: la huella de puertos/conexiones cambió; restaurar con --deshacer';
                continue;
            }
            $resultado['equipos'][$e->id] = 'aplicado';
        }

        return $resultado;
    }

    /** Restaura (solo las claves de disposición) lo guardado en un respaldo. */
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
        foreach ($json['equipos'] as $r) {
            $e = MapaRedDevice::find($r['id'] ?? 0);
            if (! $e) {
                $res[$r['id'] ?? 0] = 'omitido: el equipo ya no existe';
                continue;
            }
            $antes = $this->soloClaves((array) $e->data);
            $orig = (array) ($r['data_anterior'] ?? []);
            $data = (array) $e->data;
            foreach (self::CLAVES as $k) {
                if (array_key_exists($k, $orig)) {
                    $data[$k] = $orig[$k];
                } else {
                    unset($data[$k]);
                }
            }
            DB::transaction(function () use ($e, $data, $antes, $r) {
                $e->data = $data;
                if (array_key_exists('alto_u_anterior', $r)) {
                    $e->alto_u = $r['alto_u_anterior'];
                }
                $e->save();
                MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $e->id, 'data', $antes, $this->soloClaves($data));
            });
            $res[$e->id] = 'restaurado';
        }

        return ['error' => null, 'equipos' => $res];
    }

    private function soloClaves(array $data): array
    {
        return array_intersect_key($data, array_flip(self::CLAVES));
    }
}
