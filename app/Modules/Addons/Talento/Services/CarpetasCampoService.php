<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Controllers\TalentoMobileApiController;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoHallazgo;
use App\Modules\Addons\Talento\Models\TalentoHallazgoCategoria;
use App\Modules\Addons\Talento\Models\TalentoRecorrido;
use App\Modules\Addons\Talento\Support\PlantaExterna;
use App\Modules\Addons\Talento\Support\TrazaRecorrido;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Carpetas de pines desde la app (19-nov-2026, plática con el encargado de planta externa): el técnico
 * recorre la red, deja presionado en el mapa donde ve algo mal y escribe qué es; los pines se juntan en
 * una carpeta que envía al encargado, y él decide qué orden sale de cada uno (web, pantalla Recorridos).
 * Cada carpeta es un recorrido con fuente «app» (#1311): mismas tablas, misma revisión del encargado.
 * 26-nov-2026 (pedido del jefe de planta externa): varias carpetas con nombre a la vez («Revisión FO Tultitlán»,
 * «Troncal Zumpango»), cada una con la ruta que el jefe dibuja para su gente y lo que mide.
 * 27-nov-2026 (mismo jefe): una carpeta se archiva en vez de borrarse (se queda con sus pines, órdenes y evidencias,
 * en «Archivadas») y se le cambia el nombre; cada pin dice a quién se asignó su orden y quién la cerró.
 */
class CarpetasCampoService
{
    private const DIAS_ENVIADAS = 30;

    /** Las archivadas que se listan, de la más reciente a la más vieja. */
    private const MAX_ARCHIVADAS = 100;

    /** Carpetas de otros que se le muestran a quien es del área (2-dic-2026). */
    private const MAX_DEL_AREA = 60;

    /** Puntos de una ruta dibujada: de sobra para un tramo largo tocado punto por punto. */
    public const MAX_PUNTOS_RUTA = 500;

    public function __construct(
        private RecorridoImportService $import,
        private MapaCampoService $mapa,
        private EvaluacionHallazgosService $evaluacion,
    ) {}

    /** Borradores y lo enviado en los últimos días, lo más nuevo primero; las archivadas no. */
    public function lista(TalentoColaborador $colaborador): array
    {
        return TalentoRecorrido::where('colaborador_id', $colaborador->id)
            ->where('fuente', 'app')
            ->whereNull('archivada_at')
            ->where(fn ($q) => $q->where('estado', 'borrador')->orWhere('enviado_at', '>=', now()->subDays(self::DIAS_ENVIADAS)))
            ->with(['hallazgos.categoria', 'hallazgos.ordenes'])
            ->orderByRaw("estado = 'borrador' desc")
            ->orderByDesc('id')
            ->get()
            ->map(fn (TalentoRecorrido $c) => $this->resumen($c))
            ->all();
    }

    /**
     * 2-dic-2026 (jefe de planta externa: «no pueden ver mis carpetas»): las carpetas de otros que esta persona ve
     * sin poder cambiarlas. Quien es del área ve las de quien revisa las carpetas en el área (el jefe y el supervisor
     * del área); cualquiera ve además las carpetas de donde salieron órdenes que tiene asignadas. Sin las
     * archivadas, lo más nuevo primero.
     */
    public function delArea(TalentoColaborador $yo): array
    {
        $duenos = [];
        if (PlantaExterna::esDelArea($yo)) {
            $area = PlantaExterna::area();
            $duenos = TalentoColaborador::whereIn('id', PlantaExterna::colaboradorIds())->where('id', '!=', $yo->id)
                ->whereNotNull('user_id')->with('user')->get()
                ->filter(fn (TalentoColaborador $c) => (int) $c->id === (int) $area?->supervisor_colaborador_id
                    || ($c->user && $c->user->can(MapaCampoService::PERMISO_REVISAR)))
                ->pluck('id')->all();
        }
        $misTareas = DB::table('task_user')->where('user_id', $yo->user_id)->pluck('task_id');

        return TalentoRecorrido::where('fuente', 'app')
            ->whereNull('archivada_at')
            ->where('colaborador_id', '!=', $yo->id)
            ->where(fn ($q) => $q->whereIn('colaborador_id', $duenos ?: [0])
                ->orWhereHas('hallazgos.ordenes', fn ($o) => $o->whereIn('tarea_id', $misTareas))
                ->when(Schema::hasColumn('talento_recorridos', 'ruta_tarea_id'), fn ($q) => $q->orWhereIn('ruta_tarea_id', $misTareas)))
            ->with(['hallazgos.categoria', 'hallazgos.ordenes', 'colaborador.user'])
            ->orderByDesc('id')
            ->limit(self::MAX_DEL_AREA)
            ->get()
            ->map(fn (TalentoRecorrido $c) => $this->resumen($c) + [
                'de'       => $c->colaborador ? EquiposService::nombreDe($c->colaborador) : null,
                'solo_ver' => true,
            ])
            ->all();
    }

    /** Las archivadas, la última que se archivó primero. */
    public function archivadas(TalentoColaborador $colaborador): array
    {
        return TalentoRecorrido::where('colaborador_id', $colaborador->id)
            ->where('fuente', 'app')
            ->whereNotNull('archivada_at')
            ->with(['hallazgos.categoria', 'hallazgos.ordenes'])
            ->orderByDesc('archivada_at')
            ->orderByDesc('id')
            ->limit(self::MAX_ARCHIVADAS)
            ->get()
            ->map(fn (TalentoRecorrido $c) => $this->resumen($c))
            ->all();
    }

    public function renombrar(TalentoRecorrido $carpeta, string $titulo, User $por): void
    {
        $carpeta->update(['titulo' => trim($titulo), 'updated_by' => $por->id]);
    }

    /** Sale de «Mis carpetas» y del mapa sin borrar nada: los pines, sus órdenes y sus evidencias siguen ahí. */
    public function archivar(TalentoRecorrido $carpeta, User $por): void
    {
        if ($carpeta->archivada_at === null) {
            $carpeta->update(['archivada_at' => now(), 'archivada_por' => $por->id, 'updated_by' => $por->id]);
        }
    }

    public function desarchivar(TalentoRecorrido $carpeta, User $por): void
    {
        $carpeta->update(['archivada_at' => null, 'archivada_por' => null, 'updated_by' => $por->id]);
    }

    /**
     * 3-dic-2026 (jefe de planta externa: «no eliminar, pero que salgan como completadas»): se marca completada a mano
     * aunque le quede algo abierto (p. ej. el trabajo se terminó por otro lado). No recibe pines nuevos hasta reabrirla.
     */
    public function completar(TalentoRecorrido $carpeta, User $por): void
    {
        if (Schema::hasColumn('talento_recorridos', 'completada_at') && $carpeta->completada_at === null) {
            $carpeta->update(['completada_at' => now(), 'completada_por' => $por->id, 'updated_by' => $por->id]);
        }
    }

    public function reabrir(TalentoRecorrido $carpeta, User $por): void
    {
        if (Schema::hasColumn('talento_recorridos', 'completada_at')) {
            $carpeta->update(['completada_at' => null, 'completada_por' => null, 'updated_by' => $por->id]);
        }
    }

    /**
     * Todo cerrado: tiene pines o la orden de su ruta, y cada pin está hecho, descartado o con su orden validada (o
     * eliminada), igual que la orden de la ruta. Es lo que la app pinta como «cerrado».
     */
    public static function todoCerrado(array $resumen): bool
    {
        $cerrada = fn (?array $orden) => $orden !== null && (($orden['validada'] ?? false) || ($orden['estado'] ?? null) === 'Eliminada');
        $pines = $resumen['pines'] ?? [];
        if (! $pines && ($resumen['ruta_orden'] ?? null) === null) {
            return false;
        }
        foreach ($pines as $p) {
            if (! in_array($p['estado'] ?? null, ['hecho', 'descartado'], true) && ! $cerrada($p['orden'] ?? null)) {
                return false;
            }
        }

        return ($resumen['ruta_orden'] ?? null) === null || $cerrada($resumen['ruta_orden']);
    }

    public function carpetaDe(TalentoColaborador $colaborador, int $id): ?TalentoRecorrido
    {
        return TalentoRecorrido::where('colaborador_id', $colaborador->id)->where('fuente', 'app')->find($id);
    }

    /** $cuando: la hora del teléfono si se creó sin señal y sube después (HechoEn). */
    public function crear(TalentoColaborador $colaborador, ?string $titulo, User $por, ?Carbon $cuando = null): TalentoRecorrido
    {
        $cuando ??= now();

        return TalentoRecorrido::create([
            'colaborador_id' => $colaborador->id,
            'titulo'         => trim((string) $titulo) !== '' ? trim($titulo) : 'Recorrido del ' . $cuando->format('d/m H:i'),
            'iniciado_por'   => 'colaborador',
            'modo'           => 'a_pie',
            'fuente'         => 'app',
            'estado'         => 'borrador',
            'iniciado_at'    => $cuando,
            'created_by'     => $por->id,
            'updated_by'     => $por->id,
        ]);
    }

    /**
     * @param  array{lat: float, lng: float, precision_m?: ?int, categoria_id: int, descripcion: string, capturado_at?: ?Carbon}  $datos
     */
    public function agregarPin(TalentoRecorrido $carpeta, array $datos, ?UploadedFile $foto, User $por): TalentoHallazgo
    {
        $pin = DB::transaction(function () use ($carpeta, $datos, $por) {
            return TalentoHallazgo::create([
                'recorrido_id'     => $carpeta->id,
                'categoria_id'     => $datos['categoria_id'],
                'severidad'        => TalentoHallazgoCategoria::whereKey($datos['categoria_id'])->value('severidad_sugerida') ?: 'media',
                'descripcion'      => trim($datos['descripcion']),
                'lat'              => $datos['lat'],
                'lng'              => $datos['lng'],
                'precision_m'      => isset($datos['precision_m']) ? (int) round($datos['precision_m']) : null,
                'fuente_ubicacion' => 'gps',
                'capturado_at'     => $datos['capturado_at'] ?? now(),
                'orden'            => (int) TalentoHallazgo::where('recorrido_id', $carpeta->id)->withTrashed()->max('orden') + 1,
                'estado'           => 'pendiente',
                'created_by'       => $por->id,
                'updated_by'       => $por->id,
            ]);
        });

        if ($foto) {
            $this->import->agregarFotoAHallazgo($pin, $foto, $por);
        }
        $carpeta->fill(['updated_by' => $por->id])->touch();

        return $pin;
    }

    /**
     * La ruta que el jefe dibuja en la carpeta (26-nov-2026): puntos [lat, lng] en orden; vacía la quita.
     *
     * @param  array<int, array{0: float, 1: float}>  $puntos
     */
    public function trazarRuta(TalentoRecorrido $carpeta, array $puntos, User $por): void
    {
        $puntos = array_values(array_map(fn ($p) => [round((float) $p[0], 6), round((float) $p[1], 6)], $puntos));
        $conRuta = count($puntos) >= 2;

        $carpeta->fill([
            'ruta_trazada'   => $conRuta ? $puntos : null,
            'ruta_trazada_m' => $conRuta ? (int) round(TrazaRecorrido::distancia($puntos)) : null,
            'updated_by'     => $por->id,
        ])->save();
    }

    /** @return string|null mensaje si no se pudo enviar */
    public function enviar(TalentoRecorrido $carpeta, User $por): ?string
    {
        $pines = $carpeta->hallazgos()->get();
        // 23-nov-2026 (#1313): un recorrido grabado sin pines también se envía (dice qué tramo ya se revisó).
        if ($pines->isEmpty() && ! $carpeta->puntos_total) {
            return 'La carpeta no tiene pines ni ruta grabada.';
        }
        if ($pines->contains(fn (TalentoHallazgo $h) => $h->faltantes() !== [])) {
            return 'Hay pines sin categoría o sin descripción.';
        }

        $carpeta->fill([
            'estado' => 'enviado', 'terminado_at' => $carpeta->grabacion ? ($carpeta->terminado_at ?? now()) : now(), 'enviado_at' => now(),
            'enviado_por' => $por->id, 'updated_by' => $por->id,
        ])->save();
        $this->avisarEncargados($carpeta, $pines->count(), $por);

        return null;
    }

    /**
     * Aviso al teléfono de quien revisa la carpeta (20-nov-2026): el supervisor del área Planta externa y el jefe
     * directo del técnico, si tienen el permiso de Recorridos. Sin ninguno configurado, la pestaña Mapa del
     * encargado igual marca los pines que esperan.
     */
    private function avisarEncargados(TalentoRecorrido $carpeta, int $pines, User $por): void
    {
        $colaborador = $carpeta->colaborador()->first();
        $fichas = array_filter([$this->mapa->area()?->supervisor_colaborador_id, $colaborador?->supervisor_id]);
        $encargados = User::whereIn('id', TalentoColaborador::whereIn('id', $fichas)->pluck('user_id'))->get()
            ->filter(fn (User $u) => $u->id !== $por->id && $u->can(MapaCampoService::PERMISO_REVISAR));
        $quien = EquiposService::nombreDe($colaborador);

        foreach ($encargados as $encargado) {
            try {
                TalentoMobileApiController::sendPushToUser(
                    $encargado->id,
                    'Pines por revisar',
                    "{$quien} te mandó «{$carpeta->titulo}» con {$pines} " . ($pines === 1 ? 'pin.' : 'pines.'),
                    ['type' => 'carpeta_enviada', 'carpeta_id' => (string) $carpeta->id]
                );
            } catch (\Throwable $e) {
                Log::warning('Talento carpetas: no salió el aviso al encargado', ['carpeta_id' => $carpeta->id, 'error' => $e->getMessage()]);
            }
        }
    }

    public function resumen(TalentoRecorrido $carpeta): array
    {
        $carpeta->loadMissing(['hallazgos.categoria', 'hallazgos.ordenes']);
        $fotos = DB::table('talento_hallazgo_fotos')->whereIn('hallazgo_id', $carpeta->hallazgos->pluck('id'))
            ->selectRaw('hallazgo_id, COUNT(*) n')->groupBy('hallazgo_id')->pluck('n', 'hallazgo_id');
        $tareaIds = $carpeta->hallazgos->flatMap->ordenes->pluck('tarea_id')->unique()->values();
        $tareas = DB::table('tasks')->whereIn('id', $tareaIds)
            ->get(['id', 'status', 'priority', 'validated_at', 'deleted_at', 'completed_by',
                ...(Schema::hasColumn('tasks', 'estimado_minutos') ? ['estimado_minutos'] : [])])->keyBy('id');
        // 27-nov-2026: a quién se asignó cada orden y quién la cerró, con nombre.
        $asignados = DB::table('task_user')->whereIn('task_id', $tareaIds)->get(['task_id', 'user_id'])->groupBy('task_id')
            ->map(fn ($filas) => $filas->pluck('user_id')->all());
        $nombres = DB::table('users')
            ->whereIn('id', $asignados->flatten()->merge($tareas->pluck('completed_by'))->filter()->unique()->values())
            ->get(['id', 'name', 'father_last_name'])
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->name . ' ' . $u->father_last_name)]);

        $resumen = [
            'id'         => $carpeta->id,
            'titulo'     => $carpeta->titulo,
            'estado'     => $carpeta->estado,
            'enviada_at' => $carpeta->enviado_at?->format('Y-m-d H:i'),
            'archivada_at' => $carpeta->archivada_at?->format('Y-m-d H:i'),
            // 3-dic-2026: completada a mano (fecha) o sola, cuando ya tiene todo cerrado (ver abajo).
            'completada_at' => $carpeta->completada_at?->format('Y-m-d H:i'),
            // 23-nov-2026 (#1313): la ruta grabada en el teléfono (línea simplificada) y sus paradas.
            'grabacion'   => $carpeta->grabacion,
            'distancia_m' => (int) $carpeta->distancia_m,
            'ruta'        => $carpeta->geometria ?? [],
            'paradas'     => $carpeta->paradas ?? [],
            // 26-nov-2026: la ruta que el jefe dibujó para su gente y lo que mide.
            'ruta_trazada'   => $carpeta->ruta_trazada ?? [],
            'ruta_trazada_m' => (int) $carpeta->ruta_trazada_m,
            // 2-dic-2026: la orden que salió de esa ruta (null = todavía no).
            'ruta_orden'     => $this->rutaOrden($carpeta),
            'pines'      => $carpeta->hallazgos->sortBy('orden')->values()->map(fn (TalentoHallazgo $h) => [
                'id'          => $h->id,
                'lat'         => $h->lat,
                'lng'         => $h->lng,
                'categoria'   => $h->categoria?->nombre,
                // 26-nov-2026: la familia de tipos de orden de su carpeta, para que la orden salga ya en ella.
                'familia'     => $this->evaluacion->familiaDe($h->categoria?->grupo),
                'descripcion' => $h->descripcion,
                'estado'      => $h->estado,
                'fotos'       => (int) ($fotos[$h->id] ?? 0),
                'ordenes'     => $h->ordenes->pluck('tarea_id')->values()->all(),
                // 25-nov-2026: el pin toma el color de su orden; antes salía verde en cuanto tenía una, aunque no se hiciera.
                'orden'       => $this->estadoOrden($h->ordenes->pluck('tarea_id')->map(fn ($id) => $tareas->get($id))->filter(), $asignados, $nombres),
            ])->all(),
        ];
        $resumen['todo_cerrado'] = self::todoCerrado($resumen);
        $resumen['completada'] = $resumen['completada_at'] !== null || $resumen['todo_cerrado'];

        return $resumen;
    }

    /**
     * Cómo va la orden del pin: «Done» solo si todas sus órdenes están hechas (o archivadas), «InProgress» si alguna
     * ya empezó, si no «ToDo». «Eliminada» si las borraron todas. Null si el pin no tiene orden. Con `asignados` (a
     * quién se mandó) y `cerro` (quién la cerró, aunque se le haya mandado a otro).
     *
     * @param  Collection<int, list<int>>  $asignados  id de tarea → ids de usuario
     * @param  Collection<int, string>  $nombres  id de usuario → nombre
     * @return array{estado: string, prioridad: ?string, validada: bool, asignados: list<string>, cerro: list<string>}|null
     */
    /** La orden de la ruta dibujada de la carpeta, como la de un pin (estado, a quién, estimado), con su id. */
    private function rutaOrden(TalentoRecorrido $carpeta): ?array
    {
        if (! $carpeta->ruta_tarea_id) {
            return null;
        }
        $t = DB::table('tasks')->where('id', $carpeta->ruta_tarea_id)
            ->get(['id', 'status', 'priority', 'validated_at', 'deleted_at', 'completed_by', 'estimado_minutos'])->keyBy('id');
        $asignados = DB::table('task_user')->where('task_id', $carpeta->ruta_tarea_id)->pluck('user_id');
        $nombres = DB::table('users')->whereIn('id', $asignados->merge($t->pluck('completed_by'))->filter()->unique()->values())
            ->get(['id', 'name', 'father_last_name'])->mapWithKeys(fn ($u) => [$u->id => trim($u->name . ' ' . $u->father_last_name)]);
        $estado = $this->estadoOrden($t, collect([$carpeta->ruta_tarea_id => $asignados->all()]), $nombres);

        return $estado ? ['id' => (int) $carpeta->ruta_tarea_id] + $estado : null;
    }

    private function estadoOrden(Collection $tareas, Collection $asignados, Collection $nombres): ?array
    {
        if ($tareas->isEmpty()) {
            return null;
        }
        $vivas = $tareas->whereNull('deleted_at');
        if ($vivas->isEmpty()) {
            return ['estado' => 'Eliminada', 'prioridad' => null, 'validada' => false, 'asignados' => [], 'cerro' => []];
        }
        $hechas = $vivas->whereIn('status', ['Done', 'Archivado']);
        $nombresDe = fn (Collection $ids) => $ids->filter()->unique()->map(fn ($id) => $nombres->get($id))->filter()->values()->all();

        return [
            'estado'    => match (true) {
                $hechas->count() === $vivas->count() => 'Done',
                $vivas->contains('status', 'InProgress') || $hechas->isNotEmpty() => 'InProgress',
                default => 'ToDo',
            },
            'prioridad' => $vivas->first()->priority,
            'validada'  => $vivas->every(fn ($t) => $t->validated_at !== null),
            'asignados' => $nombresDe($vivas->flatMap(fn ($t) => $asignados->get($t->id, []))),
            'cerro'     => $nombresDe($hechas->pluck('completed_by')),
            // 2-dic-2026 (jefe de planta externa): al tocar el pin se ve el tiempo estimado (el mayor si son varias).
            'estimado_min' => $vivas->pluck('estimado_minutos')->filter()->max(),
        ];
    }
}
