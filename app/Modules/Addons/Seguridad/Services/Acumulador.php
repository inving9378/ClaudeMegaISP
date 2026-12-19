<?php

namespace App\Modules\Addons\Seguridad\Services;

use Illuminate\Support\Facades\DB;

/**
 * Junta los eventos de una recolección en conteos por hora, por minuto y por IP, y los guarda
 * sumándolos a lo que ya hay. Va evento por evento para no tener en memoria millones de líneas
 * cuando un ataque llena el log.
 */
class Acumulador
{
    private const TOPE_DETALLE = 40;

    private const MUESTRAS = 15;

    /** «hora|ip|servicio|proto|puerto» => fila */
    private array $horas = [];

    /** «minuto|ip|servicio» => intentos */
    private array $minutos = [];

    /** ip => resumen */
    private array $ips = [];

    public int $eventos = 0;

    public function evento(array $e): void
    {
        $this->eventos++;
        $relevante = $e['fallo'] || $e['exito'];
        $fila = &$this->fila(date('Y-m-d H:00:00', $e['t']), $e['ip'], $e['servicio'], '', 0);
        if ($e['fallo']) {
            $fila['intentos']++;
            $km = date('Y-m-d H:i:00', $e['t']) . '|' . $e['ip'] . '|' . $e['servicio'];
            $this->minutos[$km] = ($this->minutos[$km] ?? 0) + 1;
        }
        if ($e['peticion']) {
            $fila['peticiones']++;
        }
        if (! $relevante) {
            return;
        }
        foreach (['usuarios' => 'usuario', 'tipos' => 'tipo', 'motivos' => 'motivo', 'rutas' => 'ruta'] as $campo => $de) {
            if ($e[$de] !== null && $e[$de] !== '') {
                $fila['detalle'][$campo][$e[$de]] = ($fila['detalle'][$campo][$e[$de]] ?? 0) + 1;
            }
        }
        if ($e['estado'] !== null) {
            $fila['detalle']['estados'][(string) $e['estado']] = ($fila['detalle']['estados'][(string) $e['estado']] ?? 0) + 1;
        }
        if ($e['exito']) {
            $fila['detalle']['entradas'][] = ['t' => $e['t'], 'usuario' => $e['usuario'], 'tipo' => $e['tipo']];
        }

        $ip = &$this->ips[$e['ip']];
        $ip ??= ['primera' => $e['t'], 'ultima' => $e['t'], 'intentos' => 0, 'entradas_ssh' => 0, 'servicios' => [], 'usuarios' => [], 'muestras' => []];
        $ip['primera'] = min($ip['primera'], $e['t']);
        $ip['ultima'] = max($ip['ultima'], $e['t']);
        $ip['intentos'] += $e['fallo'] ? 1 : 0;
        $ip['entradas_ssh'] += $e['exito'] ? 1 : 0;
        $ip['servicios'][$e['servicio']] = true;
        if ($e['usuario'] !== null) {
            $ip['usuarios'][$e['usuario']] = ($ip['usuarios'][$e['usuario']] ?? 0) + 1;
        }
        $ip['muestras'][] = ['t' => $e['t'], 'servicio' => $e['servicio'], 'linea' => $e['linea']];
        if (count($ip['muestras']) > self::MUESTRAS * 2) {
            $ip['muestras'] = array_slice($ip['muestras'], -self::MUESTRAS);
        }
    }

    public function trafico(int $t, string $ip, string $proto, int $puerto, string $servicio, int $paquetes, int $bytes): void
    {
        $fila = &$this->fila(date('Y-m-d H:00:00', $t), $ip, $servicio, $proto, $puerto);
        $fila['paquetes'] += $paquetes;
        $fila['bytes'] += $bytes;
    }

    private function &fila(string $hora, string $ip, string $servicio, string $proto, int $puerto): array
    {
        $k = "$hora|$ip|$servicio|$proto|$puerto";
        if (! isset($this->horas[$k])) {
            $this->horas[$k] = ['hora' => $hora, 'ip' => $ip, 'servicio' => $servicio, 'proto' => $proto, 'puerto' => $puerto,
                'intentos' => 0, 'peticiones' => 0, 'paquetes' => 0, 'bytes' => 0, 'detalle' => []];
        }

        return $this->horas[$k];
    }

    /** @return list<string> IPs con intentos o entradas en esta recolección */
    public function ipsRelevantes(): array
    {
        return array_keys($this->ips);
    }

    public function guardar(): array
    {
        $this->guardarHoras();
        $this->guardarMinutos();
        $this->guardarIps();

        return ['filas_hora' => count($this->horas), 'filas_minuto' => count($this->minutos), 'ips' => count($this->ips)];
    }

    private function guardarHoras(): void
    {
        $filas = array_values($this->horas);
        // El detalle (usuarios, rutas…) se junta con el que ya tenía la hora.
        $conDetalle = array_filter($filas, fn ($f) => $f['detalle'] !== []);
        $previos = [];
        foreach (array_chunk($conDetalle, 300) as $trozo) {
            $q = DB::table('seguridad_actividad')->select(['hora', 'ip', 'servicio', 'detalle'])->where('proto', '')->where('puerto', 0)
                ->where(function ($w) use ($trozo) {
                    foreach ($trozo as $f) {
                        $w->orWhere(fn ($x) => $x->where('hora', $f['hora'])->where('ip', $f['ip'])->where('servicio', $f['servicio']));
                    }
                });
            foreach ($q->get() as $p) {
                $previos["{$p->hora}|{$p->ip}|{$p->servicio}"] = json_decode((string) $p->detalle, true) ?: [];
            }
        }
        $out = [];
        foreach ($filas as $f) {
            $detalle = $f['detalle'];
            if ($detalle !== []) {
                $detalle = self::juntarDetalle($previos["{$f['hora']}|{$f['ip']}|{$f['servicio']}"] ?? [], $detalle);
            }
            $out[] = [
                'hora' => $f['hora'], 'ip' => $f['ip'], 'servicio' => $f['servicio'], 'proto' => $f['proto'], 'puerto' => $f['puerto'],
                'intentos' => $f['intentos'], 'peticiones' => $f['peticiones'], 'paquetes' => $f['paquetes'], 'bytes' => $f['bytes'],
                'detalle' => $detalle !== [] ? json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            ];
        }
        foreach (array_chunk($out, 500) as $trozo) {
            DB::table('seguridad_actividad')->upsert($trozo, ['hora', 'ip', 'servicio', 'proto', 'puerto'], [
                'intentos'   => DB::raw('intentos + VALUES(intentos)'),
                'peticiones' => DB::raw('peticiones + VALUES(peticiones)'),
                'paquetes'   => DB::raw('paquetes + VALUES(paquetes)'),
                'bytes'      => DB::raw('bytes + VALUES(bytes)'),
                'detalle'    => DB::raw('COALESCE(VALUES(detalle), detalle)'),
            ]);
        }
    }

    private function guardarMinutos(): void
    {
        $out = [];
        foreach ($this->minutos as $k => $n) {
            [$minuto, $ip, $servicio] = explode('|', $k, 3);
            $out[] = ['minuto' => $minuto, 'ip' => $ip, 'servicio' => $servicio, 'intentos' => $n];
        }
        foreach (array_chunk($out, 500) as $trozo) {
            DB::table('seguridad_minutos')->upsert($trozo, ['minuto', 'ip', 'servicio'], ['intentos' => DB::raw('intentos + VALUES(intentos)')]);
        }
    }

    private function guardarIps(): void
    {
        $ahora = now();
        foreach (array_chunk($this->ips, 300, true) as $trozo) {
            $previos = DB::table('seguridad_ips')->whereIn('ip', array_keys($trozo))->get()->keyBy('ip');
            $out = [];
            foreach ($trozo as $ip => $n) {
                $p = $previos[$ip] ?? null;
                $usuarios = self::juntarConteos($p ? (json_decode((string) $p->usuarios, true) ?: []) : [], $n['usuarios']);
                $servicios = array_values(array_unique(array_merge($p ? (json_decode((string) $p->servicios, true) ?: []) : [], array_keys($n['servicios']))));
                $muestras = array_slice(array_merge($p ? (json_decode((string) $p->muestras, true) ?: []) : [], $n['muestras']), -self::MUESTRAS);
                $out[] = [
                    'ip'           => $ip,
                    'primera_vez'  => $p ? min((string) $p->primera_vez, date('Y-m-d H:i:s', $n['primera'])) : date('Y-m-d H:i:s', $n['primera']),
                    'ultima_vez'   => $p ? max((string) $p->ultima_vez, date('Y-m-d H:i:s', $n['ultima'])) : date('Y-m-d H:i:s', $n['ultima']),
                    'intentos'     => ($p ? (int) $p->intentos : 0) + $n['intentos'],
                    'entradas_ssh' => ($p ? (int) $p->entradas_ssh : 0) + $n['entradas_ssh'],
                    'servicios'    => json_encode($servicios),
                    'usuarios'     => json_encode($usuarios, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'muestras'     => json_encode($muestras, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'created_at'   => $p->created_at ?? $ahora,
                    'updated_at'   => $ahora,
                ];
            }
            DB::table('seguridad_ips')->upsert($out, ['ip'], ['primera_vez', 'ultima_vez', 'intentos', 'entradas_ssh', 'servicios', 'usuarios', 'muestras', 'updated_at']);
        }
    }

    public static function juntarDetalle(array $a, array $b): array
    {
        $out = $a;
        foreach ($b as $campo => $valores) {
            if ($campo === 'entradas') {
                $out['entradas'] = array_slice(array_merge($out['entradas'] ?? [], $valores), -20);
                continue;
            }
            $out[$campo] = self::juntarConteos($out[$campo] ?? [], $valores);
        }

        return $out;
    }

    /** Suma conteos y deja los más frecuentes. */
    public static function juntarConteos(array $a, array $b): array
    {
        foreach ($b as $k => $n) {
            $a[$k] = ($a[$k] ?? 0) + $n;
        }
        arsort($a);

        return array_slice($a, 0, self::TOPE_DETALLE, true);
    }
}
