<?php

namespace App\Modules\Addons\GestionRed\Olt;

use App\Modules\Addons\GestionRed\Models\Olt;
use App\Modules\Addons\GestionRed\Models\OltAccion;
use App\Modules\Addons\GestionRed\Models\OltInterruptionPon;
use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\GestionRed\Models\OltPonPort;
use App\Modules\Addons\GestionRed\Models\OltUnconfiguredOnu;
use App\Modules\Addons\GestionRed\Models\OltUplinkPort;
use App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt;
use App\Modules\Addons\GestionRed\Olt\Jobs\EjecutarAccionOlt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Interfaz única de OLTs de MegaISP. Las pantallas solo hablan con esta clase: lee la copia
 * local y manda al conector las sincronizaciones y las acciones.
 */
class ServicioOlt
{
    public const ACCIONES = ['autorizar', 'reiniciar', 'cambiar_perfil'];

    private const MENSAJE_SOLO_LECTURA = 'La red está en solo lectura: la acción quedó registrada y no se envió al equipo.';

    /** Filtro de MegaISP => columna de la copia local. */
    private const COLUMNAS_FILTRO = [
        'olt' => 'olt_id',
        'zona' => 'zone_id',
        'caja' => 'odb_name',
        'tipo' => 'onu_type_id',
        'tarjeta' => 'board',
        'puerto' => 'port',
        'tipo_pon' => 'pon_type',
        'perfil' => 'custom_template_name',
        'ip_gestion' => 'mgmt_ip_mode',
        'tr069' => 'tr069',
        'voz' => 'voip_service',
    ];

    /** Filtros que viven dentro del JSON de puertos de servicio. */
    private const FILTROS_PUERTO_SERVICIO = [
        'vlan' => ['vlan', 'svlan'],
        'subida' => ['upload_speed'],
        'bajada' => ['download_speed'],
    ];

    /** Columna cuyo texto acompaña a cada valor en las listas de filtros. */
    private const ETIQUETAS = ['olt' => 'olt_name', 'zona' => 'zone_name', 'tipo' => 'onu_type_name'];

    private const ORDEN = [
        'nombre' => 'name',
        'numero_serie' => 'sn',
        'id_externo' => 'unique_external_id',
        'olt' => 'olt_name',
        'tarjeta' => 'board',
        'puerto' => 'port',
        'posicion' => 'onu',
        'zona' => 'zone_name',
        'caja' => 'odb_name',
        'tipo' => 'onu_type_name',
        'tipo_pon' => 'pon_type',
        'estado' => 'status',
        'estado_admin' => 'administrative_status',
        'direccion' => 'address',
        'autorizada_en' => 'authorization_date',
        'ultimo_cambio' => 'last_status_change',
        'sincronizado_en' => 'last_synced_at',
    ];

    private const COLUMNAS_LISTADO = [
        'id', 'name', 'sn', 'unique_external_id', 'olt_id', 'olt_name', 'board', 'port', 'onu', 'pon_type',
        'onu_type_name', 'zone_name', 'odb_name', 'status', 'administrative_status', 'signal', 'signal_1490',
        'signal_1310', 'mode', 'wan_mode', 'service_ports', 'voip_service', 'catv', 'address',
        'authorization_date', 'last_status_change', 'last_synced_at',
    ];

    private const BUSCABLES = ['name', 'sn', 'unique_external_id', 'address'];

    public function __construct(private readonly ConectorOlt $conector) {}

    // ── Lecturas (copia local) ───────────────────────────────────────────────

    public function listarOnus(
        array $filtros = [],
        ?string $buscar = null,
        string $orden = 'nombre',
        bool $descendente = false,
        int $pagina = 1,
        int $porPagina = 20,
    ): array {
        $porPagina = max(10, min(100, $porPagina));
        $pagina = max(1, $pagina);
        $columna = self::ORDEN[$orden] ?? 'name';

        // El resumen ignora el filtro de estado: así las tarjetas siguen mostrando el reparto completo.
        $resumen = $this->resumen($this->consulta(array_diff_key($filtros, ['estado' => 1]), $buscar));

        $total = empty($filtros['estado'])
            ? $resumen['total']
            : $this->consulta($filtros, $buscar)->count();

        $filas = $this->consulta($filtros, $buscar)
            ->select(self::COLUMNAS_LISTADO)
            ->orderBy($columna, $descendente ? 'desc' : 'asc')
            ->orderBy('id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (OltOnu $onu) => $this->fila($onu))
            ->all();

        return [
            'filas' => $filas,
            'total' => $total,
            'resumen' => $resumen,
            'origen' => $this->conector->nombre(),
            'sincronizado_en' => $this->fecha(OltOnu::max('last_synced_at')),
        ];
    }

    /**
     * Cifras del tablero de OLTs. Con $oltId las tarjetas y los puertos son de esa OLT; la lista de
     * OLTs va siempre completa porque es el selector.
     */
    public function tablero(?int $oltId = null): array
    {
        $filtros = $oltId ? ['olt' => $oltId] : [];
        $v = $this->conector->vocabulario();

        $senales = array_fill_keys(Estados::SENAL, 0);
        foreach ($this->consulta($filtros)->toBase()->selectRaw('`signal`, COUNT(*) as total')->groupBy('signal')->get() as $g) {
            $senales[$v->senal($g->signal)] += (int) $g->total;
        }

        $porOlt = [];
        $grupos = OltOnu::query()->toBase()
            ->selectRaw('olt_id, status, administrative_status, COUNT(*) as total')
            ->groupBy('olt_id', 'status', 'administrative_status')
            ->get();
        foreach ($grupos as $g) {
            $porOlt[$g->olt_id] ??= ['total' => 0, 'en_linea' => 0];
            $porOlt[$g->olt_id]['total'] += (int) $g->total;
            if ($v->estado($g->status, $g->administrative_status) === Estados::EN_LINEA) {
                $porOlt[$g->olt_id]['en_linea'] += (int) $g->total;
            }
        }

        $olts = Olt::query()->orderBy('name')->get(['id', 'name', 'uptime', 'env_temp', 'last_synced_at']);

        return [
            'onus' => $this->resumen($this->consulta($filtros)),
            'senales' => $senales,
            'sin_configurar' => OltUnconfiguredOnu::when($oltId, fn ($q) => $q->where('olt_id', $oltId))->count(),
            'olts' => $olts->map(fn (Olt $olt) => [
                'id' => $olt->id,
                'nombre' => $olt->name,
                'encendida_segundos' => $v->tiempoEncendida($olt->uptime),
                'temperatura' => $v->temperatura($olt->env_temp),
                'onus' => $porOlt[$olt->id]['total'] ?? 0,
                'onus_en_linea' => $porOlt[$olt->id]['en_linea'] ?? 0,
                'sincronizado_en' => $this->fecha($olt->last_synced_at),
            ])->all(),
            'puertos_con_problemas' => $this->alarmas($oltId),
            'origen' => $this->conector->nombre(),
            'sincronizado_en' => $this->fecha($this->consulta($filtros)->max('last_synced_at')),
            'olts_sincronizado_en' => $this->fecha($olts->max('last_synced_at')),
        ];
    }

    /** @return array<int, array{valor: mixed, etiqueta: string, total: int}> */
    public function opcionesFiltro(string $lista, array $filtros = []): array
    {
        $otros = array_diff_key($filtros, [$lista => 1]);

        if (isset(self::FILTROS_PUERTO_SERVICIO[$lista])) {
            return $this->opcionesPuertoServicio($lista, $otros);
        }
        if (! isset(self::COLUMNAS_FILTRO[$lista])) {
            throw new \InvalidArgumentException("Filtro desconocido: {$lista}");
        }

        $columna = self::COLUMNAS_FILTRO[$lista];
        $etiqueta = self::ETIQUETAS[$lista] ?? $columna;

        return $this->consulta($otros)->toBase()
            ->selectRaw("`{$columna}` as valor, MAX(`{$etiqueta}`) as etiqueta, COUNT(*) as total")
            ->whereNotNull($columna)
            ->whereRaw("TRIM(`{$columna}`) != ''")
            ->groupBy($columna)
            ->orderBy('etiqueta')
            ->get()
            ->map(fn ($f) => ['valor' => $f->valor, 'etiqueta' => (string) $f->etiqueta, 'total' => (int) $f->total])
            ->all();
    }

    /** Registro completo de la copia local que usa el panel de administración de la ONU. */
    /**
     * ONUs que la OLT ve y todavía no están autorizadas, leídas de la copia local (#3484).
     * Las filas llevan los mismos campos que la pantalla anterior para conservar sus acciones.
     */
    public function desconfiguradas(?int $oltId = null, ?string $buscar = null): array
    {
        // V1.156: sin el filtro de OLTs de baja (#2127 no va en esta versión; main sí lo trae).
        $consulta = OltUnconfiguredOnu::with('olt')
            ->when($oltId, fn (Builder $q) => $q->where('olt_id', $oltId))
            ->when($buscar, function (Builder $q) use ($buscar) {
                $patron = '%'.addcslashes($buscar, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('sn', 'like', $patron)->orWhere('onu_type_name', 'like', $patron));
            });

        $filas = $consulta->orderBy('olt_id')->orderBy('board')->orderBy('port')->limit(1000)->get()
            ->map(fn (OltUnconfiguredOnu $o) => [
                'id' => $o->id,
                'olt_id' => $o->olt_id,
                'olt_str' => $o->olt?->name,
                'pon_type' => $o->pon_type,
                'board' => $o->board,
                'port' => $o->port,
                'onu' => $o->onu ?? null,
                'sn' => $o->sn,
                'onu_type_name' => $o->onu_type_name,
                'last_synced_at' => $this->fecha($o->last_synced_at),
                'last_synced_at_humans' => $o->last_synced_at?->diffForHumans(),
            ])->all();

        return [
            'filas' => $filas,
            'total' => count($filas),
            'origen' => $this->conector->nombre(),
            'sincronizado_en' => $this->fecha(OltUnconfiguredOnu::max('last_synced_at')),
        ];
    }

    public function ficha(int $onuId): OltOnu
    {
        return OltOnu::findOrFail($onuId);
    }

    public function senal(int $onuId): array
    {
        $onu = OltOnu::findOrFail($onuId);
        $v = $this->conector->vocabulario();

        return [
            'senal' => $v->senal($onu->signal),
            'rx_dbm' => $this->potencia($onu->signal_1490),
            'tx_dbm' => $this->potencia($onu->signal_1310),
            'origen' => $this->conector->nombre(),
            'sincronizado_en' => $this->fecha($onu->last_synced_at),
        ];
    }

    public function puertos(int $oltId): array
    {
        $pon = OltPonPort::where('olt_id', $oltId)->orderBy('board')->orderBy('pon_port')->get();
        $enlace = OltUplinkPort::where('olt_id', $oltId)->orderBy('name')->get();

        return [
            'pon' => $pon->map(fn ($p) => [
                'tarjeta' => $p->board, 'puerto' => $p->pon_port, 'tipo_pon' => $p->pon_type,
                'estado_admin' => $p->admin_status, 'estado' => $p->operational_status,
                'onus' => $p->onus_count, 'onus_en_linea' => $p->online_onus_count,
                'senal_promedio' => $p->average_signal, 'descripcion' => $p->description,
            ])->all(),
            'enlace' => $enlace->map(fn ($p) => [
                'nombre' => $p->name, 'tipo' => $p->type, 'estado_admin' => $p->admin_status,
                'estado' => $p->status, 'vlan' => $p->vlan_tag, 'temperatura' => $p->temperature,
                'descripcion' => $p->description,
            ])->all(),
            'origen' => $this->conector->nombre(),
            'sincronizado_en' => $this->fecha($pon->max('last_synced_at')),
        ];
    }

    public function alarmas(?int $oltId = null): array
    {
        $filas = OltInterruptionPon::when($oltId, fn ($q) => $q->where('olt_id', $oltId))
            ->orderByDesc('latest_status_change')->get();
        $nombres = Olt::pluck('name', 'id');

        return [
            'filas' => $filas->map(fn ($a) => [
                'olt' => $a->olt_id, 'olt_nombre' => $nombres[$a->olt_id] ?? null, 'tarjeta' => $a->board, 'puerto' => $a->port, 'causa' => $a->cause,
                'causa_estado' => $this->conector->vocabulario()->estado($a->cause, null),
                'onus' => $a->total_onus, 'en_corte' => $a->los_count, 'sin_energia' => $a->power_count,
                'desde' => $this->fecha($a->latest_status_change), 'descripcion' => $a->pon_description,
            ])->all(),
            'origen' => $this->conector->nombre(),
            'sincronizado_en' => $this->fecha($filas->max('last_synced_at')),
        ];
    }

    // ── Sincronización ───────────────────────────────────────────────────────

    public function sincronizar(string $parte, ?int $oltId = null): ResultadoOlt
    {
        return $this->conector->sincronizar($parte, $oltId);
    }

    // ── Acciones ─────────────────────────────────────────────────────────────

    /**
     * Registra la acción y la encola. Con la red en solo lectura queda como bloqueada y no se
     * encola. Una acción igual que siga pendiente sobre la misma ONU se devuelve sin duplicar.
     */
    public function solicitarAccion(string $tipo, ?OltOnu $onu, array $parametros = [], ?int $usuarioId = null): OltAccion
    {
        if (! in_array($tipo, self::ACCIONES, true)) {
            throw new \InvalidArgumentException("Acción desconocida: {$tipo}");
        }
        if ($tipo !== 'autorizar' && ! $onu) {
            throw new \InvalidArgumentException("La acción {$tipo} necesita una ONU.");
        }

        $serie = $onu?->sn ?? ($parametros['numero_serie'] ?? null);
        $pendiente = OltAccion::where('tipo', $tipo)->where('numero_serie', $serie)
            ->where('estado', OltAccion::PENDIENTE)
            ->where('created_at', '>=', now()->subMinutes(15))
            ->first();
        if ($pendiente) {
            return $pendiente;
        }

        $escribe = $this->conector->puedeEscribir();
        $accion = OltAccion::create([
            'tipo' => $tipo,
            'onu_id' => $onu?->id,
            'olt_id' => $onu?->olt_id ?? ($parametros['olt'] ?? null),
            'numero_serie' => $serie,
            'parametros' => $parametros,
            'estado' => $escribe ? OltAccion::PENDIENTE : OltAccion::BLOQUEADA,
            'mensaje' => $escribe ? null : self::MENSAJE_SOLO_LECTURA,
            'solicitada_por' => $usuarioId,
        ]);

        if ($escribe) {
            EjecutarAccionOlt::dispatch($accion->id);
        }

        return $accion->refresh();
    }

    /** Un intento. Deja la acción pendiente solo si el fallo es reintentable y quedan intentos. */
    public function ejecutarAccion(OltAccion $accion): ResultadoOlt
    {
        if (! $this->conector->puedeEscribir()) {
            $accion->update(['estado' => OltAccion::BLOQUEADA, 'mensaje' => self::MENSAJE_SOLO_LECTURA]);

            return ResultadoOlt::fallo(self::MENSAJE_SOLO_LECTURA);
        }

        $accion->increment('intentos');
        $parametros = $accion->parametros ?? [];
        $onu = $accion->onu_id ? OltOnu::find($accion->onu_id) : null;

        if ($accion->tipo !== 'autorizar' && ! $onu) {
            $resultado = ResultadoOlt::fallo('La ONU ya no está en la copia local.');
        } else {
            $resultado = match ($accion->tipo) {
                'reiniciar' => $this->conector->reiniciar($onu),
                'cambiar_perfil' => $this->conector->cambiarPerfil($onu, $parametros),
                'autorizar' => $this->conector->autorizar($parametros),
            };
        }

        if ($resultado->ok) {
            $this->actualizarCopia($accion, $onu, $parametros, $resultado);
            $accion->update(['estado' => OltAccion::COMPLETADA, 'mensaje' => $resultado->mensaje ?: null, 'ejecutada_at' => now()]);

            return $resultado;
        }

        $reintenta = $resultado->reintentable && $accion->intentos < (int) config('olts.acciones.intentos', 3);
        $accion->update([
            'estado' => $reintenta ? OltAccion::PENDIENTE : OltAccion::FALLIDA,
            'mensaje' => $resultado->mensaje,
            'ejecutada_at' => now(),
        ]);

        return $resultado;
    }

    private function actualizarCopia(OltAccion $accion, ?OltOnu $onu, array $parametros, ResultadoOlt $resultado): void
    {
        if ($accion->tipo === 'cambiar_perfil') {
            $puertos = $onu->service_ports ?? [];
            foreach ($puertos as &$puerto) {
                $puerto['upload_speed'] = $parametros['perfil_subida'];
                $puerto['download_speed'] = $parametros['perfil_bajada'];
            }
            unset($puerto);
            $onu->update(['service_ports' => $puertos]);

            return;
        }

        if ($accion->tipo === 'autorizar' && $resultado->copia !== []) {
            // upsert directo: la copia ya viene lista para la tabla (contraseña cifrada incluida).
            $copia = array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $resultado->copia);
            DB::transaction(function () use ($accion, $copia) {
                OltOnu::upsert([$copia], ['unique_external_id'], array_keys($copia));
                OltUnconfiguredOnu::where('sn', $copia['sn'])->delete();
                $accion->onu_id = OltOnu::where('unique_external_id', $copia['unique_external_id'])->value('id');
            });
        }
    }

    // ── Apoyo ────────────────────────────────────────────────────────────────

    private function consulta(array $filtros, ?string $buscar = null): Builder
    {
        $consulta = OltOnu::query();
        $v = $this->conector->vocabulario();

        foreach ($filtros as $filtro => $valor) {
            $valores = array_values(array_filter((array) $valor, fn ($x) => $x !== null && $x !== ''));
            if ($valores === []) {
                continue;
            }
            if (isset(self::COLUMNAS_FILTRO[$filtro])) {
                $consulta->whereIn(self::COLUMNAS_FILTRO[$filtro], $valores);
            } elseif (isset(self::FILTROS_PUERTO_SERVICIO[$filtro])) {
                $claves = self::FILTROS_PUERTO_SERVICIO[$filtro];
                $consulta->where(function (Builder $q) use ($claves, $valores) {
                    foreach ($valores as $x) {
                        foreach ($claves as $clave) {
                            $q->orWhereJsonContains('service_ports', [$clave => (string) $x]);
                        }
                    }
                });
            } elseif ($filtro === 'estado') {
                $v->filtrarEstados($consulta, $valores);
            } elseif ($filtro === 'senal') {
                $v->filtrarSenales($consulta, $valores);
            } elseif ($filtro === 'modo') {
                $v->filtrarModos($consulta, $valores);
            }
        }

        $buscar = trim((string) $buscar);
        if ($buscar !== '') {
            $patron = '%' . addcslashes($buscar, '%_\\') . '%';
            $consulta->where(function (Builder $q) use ($patron) {
                foreach (self::BUSCABLES as $columna) {
                    $q->orWhere($columna, 'like', $patron);
                }
            });
        }

        return $consulta;
    }

    private function resumen(Builder $consulta): array
    {
        $v = $this->conector->vocabulario();
        $conteo = array_fill_keys(Estados::ONU, 0);

        $grupos = $consulta->toBase()
            ->selectRaw('status, administrative_status, COUNT(*) as total')
            ->groupBy('status', 'administrative_status')
            ->get();
        foreach ($grupos as $g) {
            $conteo[$v->estado($g->status, $g->administrative_status)] += (int) $g->total;
        }

        return ['total' => array_sum($conteo), 'estados' => $conteo];
    }

    private function opcionesPuertoServicio(string $lista, array $filtros): array
    {
        $totales = [];
        $consulta = $this->consulta($filtros)->toBase()->select('service_ports')->whereNotNull('service_ports');
        foreach ($consulta->cursor() as $fila) {
            $valores = [];
            foreach (json_decode($fila->service_ports, true) ?: [] as $puerto) {
                foreach (self::FILTROS_PUERTO_SERVICIO[$lista] as $clave) {
                    if (! empty($puerto[$clave])) {
                        $valores[(string) $puerto[$clave]] = true;
                    }
                }
            }
            foreach (array_keys($valores) as $valor) {
                $totales[$valor] = ($totales[$valor] ?? 0) + 1;
            }
        }
        ksort($totales, SORT_NATURAL);

        $nombres = $lista === 'vlan'
            ? DB::table('olt_vlans')->whereIn('vlan', array_keys($totales))->pluck('description', 'vlan')->all()
            : [];

        $opciones = [];
        foreach ($totales as $valor => $total) {
            $nombre = $nombres[$valor] ?? '';
            $opciones[] = [
                'valor' => (string) $valor,
                'etiqueta' => $nombre !== '' && $nombre !== null ? "{$valor} - {$nombre}" : (string) $valor,
                'total' => $total,
            ];
        }

        return $opciones;
    }

    /** Fila de la tabla con nombres de MegaISP. No incluye credenciales de la ONU. */
    private function fila(OltOnu $onu): array
    {
        $v = $this->conector->vocabulario();
        $estado = $v->estado($onu->status, $onu->administrative_status);

        $vlans = [];
        foreach ($onu->service_ports ?? [] as $puerto) {
            foreach (['vlan', 'svlan'] as $clave) {
                if (! empty($puerto[$clave])) {
                    $vlans[] = (string) $puerto[$clave];
                }
            }
        }

        return [
            'id' => $onu->id,
            'nombre' => $onu->name,
            'numero_serie' => $onu->sn,
            'id_externo' => $onu->unique_external_id,
            'olt_id' => $onu->olt_id,
            'olt' => $onu->olt_name,
            'tarjeta' => $onu->board,
            'puerto' => $onu->port,
            'posicion' => $onu->onu,
            'tipo_pon' => $onu->pon_type,
            'tipo' => $onu->onu_type_name,
            'zona' => $onu->zone_name,
            'caja' => $onu->odb_name,
            'estado' => $estado,
            'estado_admin' => $estado === Estados::DESHABILITADA ? 'deshabilitada' : 'habilitada',
            'senal' => $v->senal($onu->signal),
            'rx_dbm' => $this->potencia($onu->signal_1490),
            'tx_dbm' => $this->potencia($onu->signal_1310),
            'modo' => $v->modo($onu->mode),
            'wan' => $onu->wan_mode,
            'vlans' => array_values(array_unique($vlans)),
            'voz' => $v->activado($onu->voip_service),
            'tv' => $v->activado($onu->catv),
            'direccion' => $onu->address,
            'autorizada_en' => $this->fecha($onu->authorization_date),
            'ultimo_cambio' => $this->fecha($onu->last_status_change),
            'sincronizado_en' => $this->fecha($onu->last_synced_at),
        ];
    }

    /** Una potencia óptica positiva es una lectura inválida (#1685). */
    private function potencia(mixed $valor): ?float
    {
        return is_numeric($valor) && (float) $valor <= 0 ? (float) $valor : null;
    }

    private function fecha(mixed $valor): ?string
    {
        return $valor ? Carbon::parse($valor)->toIso8601String() : null;
    }
}
