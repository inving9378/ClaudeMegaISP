<?php

namespace App\Modules\Addons\Seguridad\Services;

use App\Modules\Addons\Seguridad\Models\Bloqueo;
use App\Modules\Addons\Seguridad\Models\Confiable;
use App\Modules\Addons\Seguridad\Models\Regla;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lo que muestra la pantalla de Seguridad. */
class Consultas
{
    public const PERIODOS = ['24h', '7d', '30d'];

    public function __construct(private Agente $agente, private Bloqueador $bloqueador, private Protegidas $protegidas)
    {
    }

    /** @return array{desde: Carbon, por: string} */
    public static function periodo(string $p): array
    {
        return match ($p) {
            '7d'    => ['desde' => now()->subDays(6)->startOfDay(), 'por' => 'dia'],
            '30d'   => ['desde' => now()->subDays(29)->startOfDay(), 'por' => 'dia'],
            default => ['desde' => now()->subHours(23)->startOfHour(), 'por' => 'hora'],
        };
    }

    public function resumen(string $periodo): array
    {
        ['desde' => $desde, 'por' => $por] = self::periodo($periodo);
        $base = DB::table('seguridad_actividad')->where('hora', '>=', $desde);

        $porServicio = (clone $base)->where('intentos', '>', 0)->groupBy('servicio')
            ->selectRaw('servicio, SUM(intentos) AS intentos, COUNT(DISTINCT ip) AS ips')->orderByDesc('intentos')->get();

        $cubeta = $por === 'hora' ? 'hora' : 'DATE(hora)';
        $filas = (clone $base)->where('intentos', '>', 0)->groupByRaw("$cubeta, servicio")
            ->selectRaw("$cubeta AS cubeta, servicio, SUM(intentos) AS intentos")->get();
        $serie = [];
        $cursor = $desde->copy();
        while ($cursor <= now()) {
            $clave = $por === 'hora' ? $cursor->format('Y-m-d H:00:00') : $cursor->format('Y-m-d');
            $serie[$clave] = ['cubeta' => $clave, 'etiqueta' => $por === 'hora' ? $cursor->format('H:00') : $cursor->format('d/m'), 'valores' => []];
            $por === 'hora' ? $cursor->addHour() : $cursor->addDay();
        }
        foreach ($filas as $f) {
            $k = $por === 'hora' ? Carbon::parse($f->cubeta)->format('Y-m-d H:00:00') : Carbon::parse($f->cubeta)->format('Y-m-d');
            if (isset($serie[$k])) {
                $serie[$k]['valores'][$f->servicio] = (int) $f->intentos;
            }
        }

        $activos = Bloqueo::activos()->get(['tipo', 'origen']);
        $top = (clone $base)->where('intentos', '>', 0)->groupBy('ip')->selectRaw('ip, SUM(intentos) AS intentos')
            ->orderByDesc('intentos')->limit(5)->get();

        return [
            'periodo'       => $periodo,
            'intentos'      => (int) $porServicio->sum('intentos'),
            'ips'           => (int) (clone $base)->where('intentos', '>', 0)->distinct()->count('ip'),
            'ahora'         => (int) DB::table('seguridad_minutos')->where('minuto', '>=', now()->subMinutes(5)->format('Y-m-d H:i:00'))->distinct()->count('ip'),
            'por_servicio'  => $porServicio->map(fn ($s) => ['servicio' => $s->servicio, 'nombre' => Servicios::nombre($s->servicio), 'intentos' => (int) $s->intentos, 'ips' => (int) $s->ips])->values(),
            'serie'         => array_values($serie),
            'servicios'     => collect(Servicios::CATALOGO)->map(fn ($s, $k) => ['clave' => $k] + $s)->values(),
            'bloqueos'      => [
                'temporales'  => $activos->where('tipo', Bloqueo::TEMPORAL)->where('origen', '!=', Bloqueo::FAIL2BAN)->count(),
                'permanentes' => $activos->where('tipo', Bloqueo::PERMANENTE)->count(),
                'fail2ban'    => $activos->where('origen', Bloqueo::FAIL2BAN)->count(),
                'hoy'         => Bloqueo::where('desde', '>=', now()->startOfDay())->count(),
            ],
            'top'           => $top->map(fn ($t) => ['ip' => $t->ip, 'intentos' => (int) $t->intentos])->values(),
            'agente'        => $this->agente->resumen(),
            'recolector'    => $this->recolector(),
        ];
    }

    private function recolector(): ?array
    {
        $r = Recolector::ultimaPasada();
        if (! $r) {
            return null;
        }

        return [
            't'           => $r['t'] ?? null,
            'hace'        => isset($r['t']) ? time() - (int) $r['t'] : null,
            'duracion_ms' => $r['duracion_ms'] ?? null,
            'fuentes'     => $r['fuentes'] ?? [],
            'trafico'     => $r['trafico'] ?? null,
        ];
    }

    public function ips(array $f): array
    {
        ['desde' => $desde] = self::periodo($f['periodo'] ?? '24h');
        $q = DB::table('seguridad_actividad as a')->where('a.hora', '>=', $desde)
            ->groupBy('a.ip')
            ->selectRaw("a.ip, SUM(a.intentos) AS intentos, SUM(a.peticiones) AS peticiones, SUM(a.paquetes) AS paquetes, SUM(a.bytes) AS bytes,
                GROUP_CONCAT(DISTINCT CASE WHEN a.intentos > 0 THEN a.servicio END) AS servicios, MAX(a.hora) AS ultima_hora")
            ->havingRaw('SUM(a.intentos) > 0');
        if (! empty($f['servicio'])) {
            $q->where('a.servicio', $f['servicio']);
        }
        if (! empty($f['buscar'])) {
            $q->where('a.ip', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $f['buscar']) . '%');
        }
        $activo = fn ($w) => $w->selectRaw('1')->from('seguridad_bloqueos as b')->whereColumn('b.ip', 'a.ip')->whereNull('b.quitado_en')
            ->where(fn ($x) => $x->where('b.tipo', Bloqueo::PERMANENTE)->orWhere('b.hasta', '>', now()));
        match ($f['estado'] ?? '') {
            'bloqueadas' => $q->whereExists($activo),
            'libres'     => $q->whereNotExists($activo),
            default      => null,
        };
        $total = DB::query()->fromSub($q, 't')->count();
        $orden = match ($f['orden'] ?? 'intentos') {
            'ultima'  => 'ultima_hora',
            'trafico' => 'paquetes',
            default   => 'intentos',
        };
        $porPagina = 50;
        $pagina = max(1, (int) ($f['pagina'] ?? 1));
        $filas = $q->orderByDesc($orden)->orderBy('a.ip')->offset(($pagina - 1) * $porPagina)->limit($porPagina)->get();

        return [
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'filas'      => $this->hidratar($filas),
        ];
    }

    /** Hora con su zona: el navegador la muestra bien aunque esté en otra zona horaria. */
    private function iso(?string $v): ?string
    {
        return $v ? Carbon::parse($v)->toIso8601String() : null;
    }

    private function hidratar(Collection $filas): array
    {
        $ips = $filas->pluck('ip')->all();
        $resumen = DB::table('seguridad_ips')->whereIn('ip', $ips)->get()->keyBy('ip');
        $activos = Bloqueo::activos()->get();
        $semana = Bloqueo::whereIn('ip', $ips)->where('desde', '>=', now()->subDays(7))->groupBy('ip')->selectRaw('ip, COUNT(*) AS n')->pluck('n', 'ip');

        return $filas->map(function ($f) use ($resumen, $activos, $semana) {
            $r = $resumen[$f->ip] ?? null;
            $usuarios = $r ? (json_decode((string) $r->usuarios, true) ?: []) : [];
            $bloqueo = $this->bloqueador->activoPara($f->ip, $activos);
            $red = Red::parsear($f->ip);

            return [
                'ip'            => $f->ip,
                'intentos'      => (int) $f->intentos,
                'peticiones'    => (int) $f->peticiones,
                'paquetes'      => (int) $f->paquetes,
                'bytes'         => (int) $f->bytes,
                'servicios'     => array_values(array_filter(explode(',', (string) $f->servicios))),
                'primera_vez'   => $this->iso($r?->primera_vez),
                'ultima_vez'    => $this->iso($r?->ultima_vez ?? $f->ultima_hora),
                'usuarios'      => array_slice(array_map('strval', array_keys($usuarios)), 0, 3),
                'entradas_ssh'  => (int) ($r->entradas_ssh ?? 0),
                'bloqueos_7d'   => (int) ($semana[$f->ip] ?? 0),
                'bloqueo'       => $bloqueo ? $this->bloqueoJson($bloqueo) : null,
                'protegida'     => $red ? $this->protegidas->motivo($red) : null,
                'privada'       => $red ? Red::esPrivada($red) : false,
            ];
        })->values()->all();
    }

    public function ip(string $ip, string $periodo): array
    {
        $red = Red::parsear($ip);
        ['desde' => $desde, 'por' => $por] = self::periodo($periodo);
        $ip = $red['texto'];
        $r = DB::table('seguridad_ips')->where('ip', $ip)->first();
        $filas = DB::table('seguridad_actividad')->where('ip', $ip)->where('hora', '>=', $desde)->orderBy('hora')->get();

        $detalle = [];
        $porServicio = [];
        $puertos = [];
        $serie = [];
        foreach ($filas as $f) {
            $k = $por === 'hora' ? Carbon::parse($f->hora)->format('Y-m-d H:00:00') : Carbon::parse($f->hora)->format('Y-m-d');
            if ($f->intentos > 0) {
                $serie[$k][$f->servicio] = ($serie[$k][$f->servicio] ?? 0) + (int) $f->intentos;
                $porServicio[$f->servicio] = ($porServicio[$f->servicio] ?? 0) + (int) $f->intentos;
            }
            if ($f->detalle) {
                $detalle = Acumulador::juntarDetalle($detalle, json_decode((string) $f->detalle, true) ?: []);
            }
            if ($f->proto !== '') {
                $kp = "{$f->proto}/{$f->puerto}";
                $puertos[$kp] ??= ['proto' => $f->proto, 'puerto' => (int) $f->puerto, 'servicio' => $f->servicio, 'nombre' => Servicios::nombre($f->servicio), 'paquetes' => 0, 'bytes' => 0];
                $puertos[$kp]['paquetes'] += (int) $f->paquetes;
                $puertos[$kp]['bytes'] += (int) $f->bytes;
            }
        }
        $serieLista = [];
        $cursor = $desde->copy();
        while ($cursor <= now()) {
            $k = $por === 'hora' ? $cursor->format('Y-m-d H:00:00') : $cursor->format('Y-m-d');
            $serieLista[] = ['cubeta' => $k, 'etiqueta' => $por === 'hora' ? $cursor->format('H:00') : $cursor->format('d/m'), 'valores' => $serie[$k] ?? []];
            $por === 'hora' ? $cursor->addHour() : $cursor->addDay();
        }
        usort($puertos, fn ($a, $b) => $b['paquetes'] <=> $a['paquetes']);

        // Sus bloqueos y los de las redes que la contienen.
        $bloqueos = Bloqueo::where('ip', $ip)->orWhere('ip', 'like', '%/%')->orderByDesc('desde')->limit(500)->get()
            ->filter(fn (Bloqueo $b) => ($br = Red::parsear($b->ip)) && Red::contiene($br, $red))->take(100);
        $usuarios = $this->nombresUsuarios($bloqueos);
        $activo = $this->bloqueador->activoPara($ip);

        $lista = fn (array $m) => collect($m)->map(fn ($n, $k) => ['valor' => (string) $k, 'n' => (int) $n])->sortByDesc('n')->values()->all();

        return [
            'ip'           => $ip,
            'periodo'      => $periodo,
            'primera_vez'  => $this->iso($r?->primera_vez),
            'ultima_vez'   => $this->iso($r?->ultima_vez),
            'intentos_total' => (int) ($r->intentos ?? 0),
            'entradas_ssh' => (int) ($r->entradas_ssh ?? 0),
            'intentos'     => array_sum($porServicio),
            'por_servicio' => collect($porServicio)->map(fn ($n, $s) => ['servicio' => $s, 'nombre' => Servicios::nombre($s), 'intentos' => $n])->values(),
            'serie'        => $serieLista,
            'usuarios'     => $lista($detalle['usuarios'] ?? []),
            'tipos'        => $lista($detalle['tipos'] ?? []),
            'motivos'      => $lista($detalle['motivos'] ?? []),
            'rutas'        => $lista($detalle['rutas'] ?? []),
            'estados'      => $lista($detalle['estados'] ?? []),
            'entradas'     => array_reverse($detalle['entradas'] ?? []),
            'puertos'      => array_values($puertos),
            'muestras'     => array_reverse($r ? (json_decode((string) $r->muestras, true) ?: []) : []),
            'bloqueo'      => $activo ? $this->bloqueoJson($activo) : null,
            'bloqueos'     => $bloqueos->map(fn ($b) => $this->bloqueoJson($b, $usuarios))->values(),
            'protegida'    => $this->protegidas->motivo($red),
            'privada'      => Red::esPrivada($red),
        ];
    }

    public function bloqueos(string $estado, int $pagina, ?string $buscar): array
    {
        $q = $estado === 'historial' ? Bloqueo::query() : Bloqueo::activos();
        if ($buscar) {
            $q->where('ip', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $buscar) . '%');
        }
        $total = (clone $q)->count();
        $porPagina = 50;
        $filas = $q->orderByDesc('desde')->offset((max(1, $pagina) - 1) * $porPagina)->limit($porPagina)->get();
        $usuarios = $this->nombresUsuarios($filas);
        $rechazadas = collect($this->agente->resumen()['rechazadas'])->keyBy('ip');

        return [
            'total'      => $total,
            'pagina'     => max(1, $pagina),
            'por_pagina' => $porPagina,
            'filas'      => $filas->map(fn ($b) => $this->bloqueoJson($b, $usuarios) + ['rechazado' => $rechazadas[$b->ip]['motivo'] ?? null])->values(),
        ];
    }

    public function bloqueoJson(Bloqueo $b, ?array $usuarios = null): array
    {
        $usuarios ??= $this->nombresUsuarios(collect([$b]));
        $aplicadoEn = $this->agente->vivo() ? ($this->agente->estado()['nft']['aplicado_en'] ?? null) : null;

        return [
            'id'             => $b->id,
            'ip'             => $b->ip,
            'tipo'           => $b->tipo,
            'origen'         => $b->origen,
            'servicio'       => $b->servicio,
            'servicio_nombre'=> $b->servicio ? Servicios::nombre($b->servicio) : null,
            'jaula'          => $b->jaula,
            'motivo'         => $b->motivo,
            'desde'          => $b->desde?->toIso8601String(),
            'hasta'          => $b->hasta?->toIso8601String(),
            'activo'         => $b->activo(),
            'creado_por'     => $b->creado_por ? ($usuarios[$b->creado_por] ?? "usuario #{$b->creado_por}") : null,
            'quitado_en'     => $b->quitado_en?->toIso8601String(),
            'quitado_por'    => $b->quitado_por ? ($usuarios[$b->quitado_por] ?? "usuario #{$b->quitado_por}") : null,
            'quitado_motivo' => $b->quitado_motivo,
            // ¿Ya lo tiene puesto el servicio de protección? (los de fail2ban los pone fail2ban)
            'aplicado'       => $b->origen === Bloqueo::FAIL2BAN || ($aplicadoEn !== null && $b->updated_at && $aplicadoEn >= $b->updated_at->getTimestamp()),
        ];
    }

    private function nombresUsuarios(Collection $bloqueos): array
    {
        $ids = $bloqueos->pluck('creado_por')->merge($bloqueos->pluck('quitado_por'))->filter()->unique()->values()->all();
        if (! $ids) {
            return [];
        }

        return DB::table('users')->whereIn('id', $ids)->get(['id', 'name', 'login_user'])
            ->mapWithKeys(fn ($u) => [$u->id => $u->name ?: $u->login_user])->all();
    }

    public function puertos(string $periodo): array
    {
        ['desde' => $desde] = self::periodo($periodo);
        $estado = $this->agente->estado();
        $stats = DB::table('seguridad_actividad')->where('hora', '>=', $desde)->where('proto', '!=', '')
            ->groupBy('proto', 'puerto')
            ->selectRaw('proto, puerto, MAX(servicio) AS servicio, SUM(paquetes) AS paquetes, SUM(bytes) AS bytes, COUNT(DISTINCT ip) AS ips')
            ->get()->keyBy(fn ($s) => "{$s->proto}/{$s->puerto}");
        $porIp = DB::table('seguridad_actividad')->where('hora', '>=', $desde)->where('proto', '!=', '')
            ->groupBy('proto', 'puerto', 'ip')
            ->selectRaw('proto, puerto, ip, SUM(paquetes) AS paquetes, SUM(bytes) AS bytes')
            ->orderByDesc('paquetes')->limit(5000)->get()->groupBy(fn ($s) => "{$s->proto}/{$s->puerto}");

        $out = [];
        foreach ((array) ($estado['puertos'] ?? []) as $p) {
            $k = "{$p['proto']}/{$p['puerto']}";
            $out[$k] = ['proto' => $p['proto'], 'puerto' => (int) $p['puerto'], 'proceso' => $p['proceso'] ?? null,
                'direcciones' => $p['direcciones'] ?? [], 'escucha' => true];
        }
        foreach ($stats as $k => $s) {
            $out[$k] ??= ['proto' => $s->proto, 'puerto' => (int) $s->puerto, 'proceso' => null, 'direcciones' => [], 'escucha' => false];
        }
        foreach ($out as $k => &$p) {
            $s = $stats[$k] ?? null;
            $servicio = Servicios::dePuerto($p['proto'], $p['puerto'], $p['proceso']);
            $p['servicio'] = $servicio;
            $p['nombre'] = Servicios::nombre($servicio);
            $p['paquetes'] = (int) ($s->paquetes ?? 0);
            $p['bytes'] = (int) ($s->bytes ?? 0);
            $p['ips'] = (int) ($s->ips ?? 0);
            $p['top'] = collect($porIp[$k] ?? [])->take(5)->map(fn ($x) => ['ip' => $x->ip, 'paquetes' => (int) $x->paquetes, 'bytes' => (int) $x->bytes])->values();
            $p['publico'] = $this->escuchaAfuera($p['direcciones']);
        }
        unset($p);
        $out = array_values($out);
        usort($out, fn ($a, $b) => [$b['paquetes'], $a['puerto']] <=> [$a['paquetes'], $b['puerto']]);

        return ['periodo' => $periodo, 'puertos' => $out, 'leido' => $estado !== null];
    }

    /** ¿Escucha en todas las interfaces o en una IP que no es privada? */
    private function escuchaAfuera(array $direcciones): bool
    {
        foreach ($direcciones as $d) {
            if (in_array($d, ['*', '0.0.0.0', '::'], true)) {
                return true;
            }
            $r = Red::parsear($d);
            if ($r && ! Red::esPrivada($r)) {
                return true;
            }
        }

        return false;
    }

    public function reglas(): array
    {
        $protegidas = collect($this->protegidas->lista())->filter(fn ($p) => in_array($p['tipo'], ['servidor', 'voip'], true))
            ->map(fn ($p) => ['red' => $p['red']['texto'], 'nombre' => $p['nombre'], 'tipo' => $p['tipo']])->values();
        $confiables = Confiable::orderBy('ip')->get();
        $usuarios = DB::table('users')->whereIn('id', $confiables->pluck('creado_por')->filter()->all())->pluck('name', 'id');

        return [
            'reglas'     => Regla::orderByRaw("FIELD(clave, 'voip', 'ssh', 'web', 'reincidentes')")->get()->map(fn (Regla $r) => [
                'clave'        => $r->clave,
                'nombre'       => $r->clave === Regla::REINCIDENTES ? 'Reincidentes' : Servicios::nombre($r->clave),
                'activa'       => $r->activa,
                'umbral'       => $r->umbral,
                'ventana_seg'  => $r->ventana_seg,
                'duracion_seg' => $r->duracion_seg,
                'texto'        => $r->clave === Regla::REINCIDENTES
                    ? sprintf('Bloqueo permanente a la IP bloqueada %d veces en %s.', $r->umbral, Recolector::duracion($r->ventana_seg))
                    : sprintf('Bloquear %s a la IP con %d intentos fallidos en %s.', Recolector::duracion($r->duracion_seg ?: 86400), $r->umbral, Recolector::duracion($r->ventana_seg)),
            ])->values(),
            'confiables' => $confiables->map(fn ($c) => ['id' => $c->id, 'ip' => $c->ip, 'nota' => $c->nota, 'creado_por' => $usuarios[$c->creado_por] ?? null,
                'fecha' => $c->created_at?->toIso8601String()])->values(),
            'protegidas' => $protegidas,
        ];
    }
}
