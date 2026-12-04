<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Support\PermisosApp;
use App\Modules\Addons\Talento\Support\PlantaExterna;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * 4-dic-2026 (David: «haz el import para que vaya en la V1.117»): pasa las carpetas de planta externa de un servidor a
 * otro. El jefe de planta externa trabajó del 23-nov al 4-dic con el teléfono en el servidor de pruebas y sus técnicos
 * en producción, así que nunca vieron sus pines ni sus órdenes.
 *
 * exportar() arma un .zip con las carpetas elegidas: pines, fotos, rutas, el camino grabado, y las órdenes que salieron
 * de ellas con a quién se asignaron, su lista de material, los datos de su plantilla, sus evidencias, tiempos, alertas
 * y eventos.
 *
 * importar() lo mete en otra base en una sola transacción:
 * - las personas se buscan por `login_user` y los catálogos por su nombre (los ids de cada servidor no coinciden);
 * - se detiene si falta alguien o algo obligatorio, o si las carpetas ya se importaron;
 * - sin $aplicar deshace todo al final y solo informa.
 *
 * Toda columna con forma de id (`_id`, `_by`, `_por`, `_to`) debe estar declarada en TABLAS. Una nueva sin declarar
 * detiene la exportación: así nunca se copia tal cual un id que en el otro servidor es otra cosa.
 */
class TrasladoCarpetasService
{
    public const VERSION = 1;

    public const DISCO = 'local';

    public const CARPETA_SALIDA = 'traslados';

    /**
     * En el orden en que se importan. `refs`: columna → qué es.
     * - usuario: users.id (viaja como login_user);
     * - colaborador: talento_colaboradores.id (viaja como el login_user de su usuario);
     * - fila:<tabla>: una fila de esta misma exportación (si no viene, queda vacía);
     * - catalogo:<nombre>: ver CATALOGOS;
     * - archivo: ruta en el disco local (el archivo viaja en el .zip);
     * - nulo: no se puede traducir; debe venir vacía o la exportación se detiene;
     * - valor: parece id pero es un dato (se copia).
     */
    public const TABLAS = [
        'talento_recorridos' => ['colaborador_id' => 'colaborador', 'tarea_id' => 'fila:tasks', 'ruta_tarea_id' => 'fila:tasks',
            'iniciado_por' => 'valor', 'archivo_ruta' => 'archivo', 'enviado_por' => 'usuario', 'evaluado_por' => 'usuario',
            'archivada_por' => 'usuario', 'completada_por' => 'usuario', 'created_by' => 'usuario', 'updated_by' => 'usuario'],
        'talento_recorrido_puntos' => ['recorrido_id' => 'fila:talento_recorridos'],
        'tasks' => ['template_id' => 'nulo', 'olt_onu_id' => 'nulo', 'caja_id' => 'nulo', 'ticket_id' => 'nulo',
            'talento_type_id' => 'catalogo:tipo_orden', 'client_main_information_id' => 'nulo', 'crm_lead_id' => 'nulo',
            'client_service_id' => 'nulo', 'partner_id' => 'nulo', 'project_id' => 'catalogo:proyecto', 'assigned_to' => 'usuario',
            'location_id' => 'nulo', 'created_by' => 'usuario', 'updated_by' => 'usuario', 'archived_by' => 'usuario',
            'assigned_by' => 'usuario', 'completed_by' => 'usuario', 'validated_by' => 'usuario', 'eliminada_por' => 'usuario',
            'garantia_de_tarea_id' => 'fila:tasks'],
        'task_user' => ['task_id' => 'fila:tasks', 'user_id' => 'usuario'],
        'talento_order_participants' => ['orden_id' => 'fila:tasks', 'user_id' => 'usuario', 'equipo_id' => 'nulo', 'asignado_por' => 'usuario'],
        'task_notifications' => ['task_id' => 'fila:tasks', 'created_id' => 'usuario'],
        'talento_hallazgos' => ['recorrido_id' => 'fila:talento_recorridos', 'categoria_id' => 'catalogo:categoria_pin',
            'evaluado_por' => 'usuario', 'created_by' => 'usuario', 'updated_by' => 'usuario'],
        'talento_hallazgo_fotos' => ['hallazgo_id' => 'fila:talento_hallazgos', 'ruta' => 'archivo', 'created_by' => 'usuario', 'updated_by' => 'usuario'],
        'talento_hallazgo_ordenes' => ['hallazgo_id' => 'fila:talento_hallazgos', 'tarea_id' => 'fila:tasks', 'created_by' => 'usuario'],
        'talento_carpeta_rutas' => ['recorrido_id' => 'fila:talento_recorridos', 'tarea_id' => 'fila:tasks', 'created_by' => 'usuario', 'updated_by' => 'usuario'],
        'talento_work_order_checklist_items' => ['tarea_id' => 'fila:tasks', 'inventory_item_id' => 'catalogo:inventario',
            'custodia_user_id' => 'usuario', 'custodia_movimiento_id' => 'nulo', 'checked_by' => 'usuario'],
        'talento_work_order_data' => ['tarea_id' => 'fila:tasks', 'template_id' => 'catalogo:plantilla', 'created_by' => 'usuario', 'updated_by' => 'usuario'],
        'talento_work_order_media' => ['work_order_id' => 'nulo', 'evidence_type_id' => 'catalogo:evidencia', 'file_path' => 'archivo',
            'created_by' => 'usuario', 'tarea_id' => 'fila:tasks', 'correccion_id' => 'nulo'],
        'talento_orden_tiempos' => ['tarea_id' => 'fila:tasks', 'user_id' => 'usuario'],
        'talento_evidencia_alertas' => ['orden_id' => 'fila:tasks', 'media_id' => 'fila:talento_work_order_media', 'resuelta_por' => 'usuario'],
        'talento_order_events' => ['orden_id' => 'fila:tasks', 'actor_id' => 'usuario'],
    ];

    /** Catálogo → [tabla, columnas de su nombre, obligatorio]. Sin el obligatorio la importación se detiene. */
    public const CATALOGOS = [
        'tipo_orden'    => ['talento_work_order_types', ['name'], true],
        'categoria_pin' => ['talento_hallazgo_categorias', ['grupo', 'nombre'], true],
        'evidencia'     => ['talento_evidence_types', ['name'], true],
        'plantilla'     => ['talento_work_order_templates', ['name'], false],
        'proyecto'      => ['projects', ['title'], false],
        'inventario'    => ['inventory_items', ['name'], false],
    ];

    /** Estados de orden que la app avisa como «órdenes nuevas» (TalentoAvisosController::tareas). */
    private const ABIERTAS = ['ToDo', 'InProgress'];

    // ── Exportar ─────────────────────────────────────────────────────────────────────────────────────

    /**
     * @param  int[]  $carpetas  ids de talento_recorridos del jefe; vacío = todas las suyas sin borrar
     * @return array{archivo: string, resumen: array<string, int>, carpetas: array}
     */
    public function exportar(string $loginJefe, array $carpetas = [], ?string $salida = null): array
    {
        $jefe = $this->usuarioPorLogin($loginJefe);
        $colaborador = TalentoColaborador::where('user_id', $jefe->id)->first()
            ?? throw new RuntimeException("«{$loginJefe}» no tiene ficha de colaborador: no tiene carpetas.");

        $q = DB::table('talento_recorridos')->where('colaborador_id', $colaborador->id)->whereNull('deleted_at');
        if ($carpetas) {
            $q->whereIn('id', $carpetas);
        }
        $filas['talento_recorridos'] = $q->orderBy('id')->get();
        if ($carpetas && $filas['talento_recorridos']->count() !== count(array_unique($carpetas))) {
            $faltan = array_diff($carpetas, $filas['talento_recorridos']->pluck('id')->all());
            throw new RuntimeException('Estas carpetas no son de «' . $loginJefe . '» o están borradas: ' . implode(', ', $faltan));
        }
        if ($filas['talento_recorridos']->isEmpty()) {
            throw new RuntimeException("«{$loginJefe}» no tiene carpetas que pasar.");
        }
        $cids = $filas['talento_recorridos']->pluck('id')->all();

        $filas['talento_hallazgos'] = DB::table('talento_hallazgos')->whereIn('recorrido_id', $cids)->whereNull('deleted_at')->orderBy('id')->get();
        $pids = $filas['talento_hallazgos']->pluck('id')->all();
        $filas['talento_carpeta_rutas'] = DB::table('talento_carpeta_rutas')->whereIn('recorrido_id', $cids)->whereNull('deleted_at')->orderBy('id')->get();

        // Las órdenes que salieron de sus pines y de sus rutas (sin las borradas).
        $tids = DB::table('talento_hallazgo_ordenes')->whereIn('hallazgo_id', $pids)->pluck('tarea_id')
            ->merge($filas['talento_carpeta_rutas']->pluck('tarea_id'))->filter()->unique()->all();
        $filas['tasks'] = DB::table('tasks')->whereIn('id', $tids)->whereNull('deleted_at')->orderBy('id')->get();
        $tids = $filas['tasks']->pluck('id')->all();

        $filas['talento_recorrido_puntos'] = DB::table('talento_recorrido_puntos')->whereIn('recorrido_id', $cids)->orderBy('id')->get();
        $filas['task_user'] = DB::table('task_user')->whereIn('task_id', $tids)->orderBy('id')->get();
        $filas['talento_order_participants'] = DB::table('talento_order_participants')->where('origen', 'task')->whereIn('orden_id', $tids)->orderBy('id')->get();
        $filas['task_notifications'] = DB::table('task_notifications')->whereIn('task_id', $tids)->orderBy('id')->get();
        $filas['talento_hallazgo_fotos'] = DB::table('talento_hallazgo_fotos')->whereIn('hallazgo_id', $pids)->orderBy('id')->get();
        $filas['talento_hallazgo_ordenes'] = DB::table('talento_hallazgo_ordenes')->whereIn('hallazgo_id', $pids)->whereIn('tarea_id', $tids)->orderBy('id')->get();
        $filas['talento_work_order_checklist_items'] = DB::table('talento_work_order_checklist_items')->whereIn('tarea_id', $tids)->orderBy('id')->get();
        $filas['talento_work_order_data'] = DB::table('talento_work_order_data')->whereIn('tarea_id', $tids)->orderBy('id')->get();
        $filas['talento_work_order_media'] = DB::table('talento_work_order_media')->whereIn('tarea_id', $tids)->orderBy('id')->get();
        $filas['talento_orden_tiempos'] = DB::table('talento_orden_tiempos')->whereIn('tarea_id', $tids)->orderBy('id')->get();
        $filas['talento_evidencia_alertas'] = DB::table('talento_evidencia_alertas')->where('origen', 'task')->whereIn('orden_id', $tids)->orderBy('id')->get();
        $filas['talento_order_events'] = DB::table('talento_order_events')->where('origen', 'task')->whereIn('orden_id', $tids)->orderBy('id')->get();

        // Toda columna con forma de id tiene que estar declarada; la «nulo» tiene que venir vacía.
        $usuarios = $colaboradores = $archivos = [];
        $catalogos = array_fill_keys(array_keys(self::CATALOGOS), []);
        foreach (self::TABLAS as $tabla => $refs) {
            $filas[$tabla] = collect($filas[$tabla])->map(fn ($f) => (array) $f)->values();
            foreach ($filas[$tabla] as $fila) {
                foreach ($fila as $col => $valor) {
                    if ($col === 'id' || $valor === null || $valor === '') {
                        continue;
                    }
                    $tipo = $refs[$col] ?? null;
                    if ($tipo === null && preg_match('/(_id|_by|_por|_to)$/', $col)) {
                        throw new RuntimeException("La columna {$tabla}.{$col} parece un id y no está declarada en TrasladoCarpetasService::TABLAS.");
                    }
                    match (true) {
                        $tipo === 'nulo'        => throw new RuntimeException("{$tabla}.{$col} trae un valor ({$valor}) que no se puede pasar a otro servidor (fila {$fila['id']})."),
                        $tipo === 'usuario'     => $usuarios[(int) $valor] = true,
                        $tipo === 'colaborador' => $colaboradores[(int) $valor] = true,
                        $tipo === 'archivo'     => $archivos[(string) $valor] = true,
                        is_string($tipo) && str_starts_with($tipo, 'catalogo:') => $catalogos[substr($tipo, 9)][(int) $valor] = true,
                        default => null,
                    };
                }
            }
        }

        $manifiesto = [
            'version'       => self::VERSION,
            'generado_at'   => now()->toIso8601String(),
            'origen'        => ['base' => DB::connection()->getDatabaseName(), 'url' => config('app.url')],
            'jefe'          => $jefe->login_user,
            'usuarios'      => $this->loginsDe(array_keys($usuarios)),
            'colaboradores' => $this->loginsDeColaboradores(array_keys($colaboradores)),
            'catalogos'     => collect($catalogos)->map(fn ($ids, $cat) => $this->nombresDe($cat, array_keys($ids)))->all(),
            'archivos'      => [],
            'tablas'        => collect($filas)->map(fn ($c) => $c->all())->all(),
        ];

        $salida ??= Storage::disk(self::DISCO)->path(self::CARPETA_SALIDA . '/carpetas-' . $jefe->login_user . '-' . now()->format('Ymd-His') . '.zip');
        @mkdir(dirname($salida), 0775, true);
        $zip = new ZipArchive();
        if ($zip->open($salida, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("No se pudo crear {$salida}.");
        }
        foreach (array_keys($archivos) as $i => $ruta) {
            if (! Storage::disk(self::DISCO)->exists($ruta)) {
                $zip->close();
                @unlink($salida);
                throw new RuntimeException("Falta el archivo {$ruta} en el disco: no se exporta a medias.");
            }
            $entrada = sprintf('archivos/%04d-%s', $i + 1, basename($ruta));
            $zip->addFile(Storage::disk(self::DISCO)->path($ruta), $entrada);
            $manifiesto['archivos'][$ruta] = $entrada;
        }
        $zip->addFromString('manifiesto.json', json_encode($manifiesto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $zip->close();

        return [
            'archivo'  => $salida,
            'resumen'  => collect($filas)->map->count()->all() + ['archivos' => count($archivos)],
            'carpetas' => $filas['talento_recorridos']->map(fn ($c) => ['id' => $c['id'], 'titulo' => $c['titulo']])->all(),
        ];
    }

    // ── Importar ─────────────────────────────────────────────────────────────────────────────────────

    /**
     * $ensayo: solo con la simulación; no revisa si las carpetas ya están, para ensayar en el mismo servidor del que
     * salieron (con datos reales, sin borrar nada: todo se deshace).
     *
     * @return array{aplicado: bool, resumen: array<string, int>, avisos: string[], personas: array, carpetas: array}
     */
    public function importar(string $archivo, bool $aplicar = false, bool $ensayo = false): array
    {
        if ($ensayo && $aplicar) {
            throw new RuntimeException('El ensayo solo simula: no se puede usar con --aplicar.');
        }
        $zip = new ZipArchive();
        if (! is_file($archivo) || $zip->open($archivo) !== true) {
            throw new RuntimeException("No se pudo abrir {$archivo}.");
        }
        $m = json_decode((string) $zip->getFromName('manifiesto.json'), true);
        if (! is_array($m) || ($m['version'] ?? null) !== self::VERSION) {
            $zip->close();
            throw new RuntimeException('El archivo no es una exportación de carpetas de esta versión.');
        }

        $avisos = [];
        $escritos = [];
        DB::beginTransaction();
        try {
            $usuarios = $this->resolverUsuarios($m['usuarios']);
            $colaboradores = $this->resolverColaboradores($m['colaboradores'], $avisos);
            $catalogos = $this->resolverCatalogos($m['catalogos'], $avisos);
            if (! $ensayo) {
                $this->verificarNoImportadas($m['tablas']['talento_recorridos'], $colaboradores);
            }

            $nuevos = [];  // tabla → [id viejo → id nuevo]
            $columnas = [];
            $pendientes = []; // [tabla, id nuevo, col, tabla destino, id viejo]: referencias a filas que se insertan después
            foreach (self::TABLAS as $tabla => $refs) {
                $columnas[$tabla] = array_flip(Schema::getColumnListing($tabla));
                foreach ($m['tablas'][$tabla] ?? [] as $fila) {
                    $viejo = $fila['id'];
                    unset($fila['id']);
                    $tarde = [];
                    foreach ($fila as $col => $valor) {
                        if (! isset($columnas[$tabla][$col])) {
                            $avisos["col:{$tabla}.{$col}"] = "Este servidor no tiene {$tabla}.{$col}: ese dato no se pasa.";
                            unset($fila[$col]);
                            continue;
                        }
                        if ($valor === null || $valor === '' || ! isset($refs[$col])) {
                            continue;
                        }
                        $tipo = $refs[$col];
                        $fila[$col] = match (true) {
                            $tipo === 'usuario'     => $usuarios[(int) $valor]->id,
                            $tipo === 'colaborador' => $colaboradores[(int) $valor]->id,
                            $tipo === 'archivo'     => $valor, // se reescribe abajo, con los ids nuevos
                            $tipo === 'valor'       => $valor,
                            str_starts_with($tipo, 'catalogo:') => $catalogos[substr($tipo, 9)][(int) $valor] ?? null,
                            str_starts_with($tipo, 'fila:') => $nuevos[substr($tipo, 5)][(int) $valor] ?? null,
                            default => null,
                        };
                        // Una fila de una tabla que todavía no se inserta (p. ej. la orden de la ruta de una carpeta).
                        if (str_starts_with($tipo, 'fila:') && $fila[$col] === null && collect($m['tablas'][substr($tipo, 5)] ?? [])->contains('id', $valor)) {
                            $tarde[] = [$col, substr($tipo, 5), (int) $valor];
                        }
                    }
                    if ($tabla === 'talento_order_events' && isset($fila['datos'])) {
                        $fila['datos'] = $this->reescribirDatosEvento($fila['datos'], $nuevos['talento_evidencia_alertas'] ?? []);
                    }
                    foreach ($refs as $col => $tipo) {
                        if ($tipo === 'archivo' && ! empty($fila[$col])) {
                            $fila[$col] = $this->copiarArchivo($zip, $m['archivos'], (string) $fila[$col], $nuevos, $m['tablas'], $tabla, $viejo, $aplicar, $escritos);
                        }
                    }
                    $nuevos[$tabla][(int) $viejo] = $nuevo = DB::table($tabla)->insertGetId($fila);
                    foreach ($tarde as [$col, $destino, $idViejo]) {
                        $pendientes[] = [$tabla, $nuevo, $col, $destino, $idViejo];
                    }
                }
            }
            foreach ($pendientes as [$tabla, $id, $col, $destino, $idViejo]) {
                DB::table($tabla)->where('id', $id)->update([$col => $nuevos[$destino][$idViejo] ?? null]);
            }

            $personas = $this->quienLasVe($nuevos['tasks'] ?? []);
            $resumen = collect(self::TABLAS)->keys()->mapWithKeys(fn ($t) => [$t => count($nuevos[$t] ?? [])])->all()
                + ['archivos' => count($m['archivos'] ?? [])];
            $carpetas = collect($m['tablas']['talento_recorridos'])->map(fn ($c) => [
                'titulo' => $c['titulo'], 'id_nuevo' => $nuevos['talento_recorridos'][(int) $c['id']] ?? null,
            ])->all();

            if ($aplicar) {
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            foreach ($escritos as $ruta) {
                Storage::disk(self::DISCO)->delete($ruta);
            }
            $zip->close();
            throw $e;
        }
        $zip->close();

        return ['aplicado' => $aplicar, 'resumen' => $resumen, 'avisos' => array_values($avisos), 'personas' => $personas,
            'carpetas' => $aplicar ? $carpetas : array_map(fn ($c) => ['titulo' => $c['titulo'], 'id_nuevo' => null], $carpetas)];
    }

    // ── Piezas ───────────────────────────────────────────────────────────────────────────────────────

    private function usuarioPorLogin(string $login): User
    {
        $u = User::where('login_user', $login)->get();
        if ($u->count() !== 1) {
            throw new RuntimeException($u->isEmpty() ? "No hay usuario con login «{$login}»." : "Hay {$u->count()} usuarios con login «{$login}».");
        }

        return $u->first();
    }

    /** @return array<int, string> id → login_user */
    private function loginsDe(array $ids): array
    {
        $logins = DB::table('users')->whereIn('id', $ids)->pluck('login_user', 'id');
        foreach ($ids as $id) {
            if (blank($logins[$id] ?? null)) {
                throw new RuntimeException("El usuario {$id} no tiene login_user: no se puede encontrar en el otro servidor.");
            }
        }

        return $logins->all();
    }

    private function loginsDeColaboradores(array $ids): array
    {
        $usuarios = DB::table('talento_colaboradores')->whereIn('id', $ids)->pluck('user_id', 'id');
        $logins = $this->loginsDe($usuarios->values()->filter()->unique()->all());

        return collect($ids)->mapWithKeys(fn ($id) => [$id => $logins[$usuarios[$id] ?? 0] ?? throw new RuntimeException("La ficha {$id} no tiene usuario.")])->all();
    }

    private function nombresDe(string $catalogo, array $ids): array
    {
        [$tabla, $cols] = self::CATALOGOS[$catalogo];

        return DB::table($tabla)->whereIn('id', $ids)->get(['id', ...$cols])
            ->mapWithKeys(fn ($r) => [$r->id => implode(' | ', array_map(fn ($c) => trim((string) $r->{$c}), $cols))])->all();
    }

    /** @return array<int, User> id del otro servidor → usuario de este */
    private function resolverUsuarios(array $logins): array
    {
        $faltan = [];
        $out = [];
        foreach ($logins as $id => $login) {
            try {
                $out[(int) $id] = $this->usuarioPorLogin($login);
            } catch (RuntimeException $e) {
                $faltan[] = $e->getMessage();
            }
        }
        if ($faltan) {
            throw new RuntimeException("No se puede importar, faltan personas en este servidor:\n- " . implode("\n- ", array_unique($faltan)));
        }

        return $out;
    }

    /** @return array<int, TalentoColaborador> La ficha que falte se crea como al entrar a la app (asegurarFicha). */
    private function resolverColaboradores(array $logins, array &$avisos): array
    {
        $out = [];
        foreach ($logins as $id => $login) {
            $u = $this->usuarioPorLogin($login);
            $c = TalentoColaborador::where('user_id', $u->id)->first();
            if (! $c) {
                $c = app(TalentoColaboradorSyncService::class)->asegurarFicha($u)
                    ?? throw new RuntimeException("«{$login}» no tiene ficha de colaborador y no se le puede crear (¿usuario inactivo?).");
                $avisos[] = "Se le crea su ficha de colaborador a «{$login}», como al entrar a la app.";
            }
            $out[(int) $id] = $c;
        }

        return $out;
    }

    /** @return array<string, array<int, ?int>> catálogo → [id del otro servidor → id de este] */
    private function resolverCatalogos(array $nombres, array &$avisos): array
    {
        $out = [];
        $faltan = [];
        foreach ($nombres as $catalogo => $porId) {
            [$tabla, $cols, $obligatorio] = self::CATALOGOS[$catalogo];
            foreach ($porId as $id => $nombre) {
                $partes = explode(' | ', $nombre);
                $q = DB::table($tabla);
                foreach ($cols as $i => $c) {
                    $q->where($c, $partes[$i] ?? '');
                }
                if (Schema::hasColumn($tabla, 'deleted_at')) {
                    $q->whereNull('deleted_at');
                }
                $ids = $q->pluck('id');
                // Varios con el mismo nombre: el activo, si solo uno lo está.
                if ($ids->count() > 1 && ($activo = collect(['active', 'activo'])->first(fn ($c) => Schema::hasColumn($tabla, $c)))) {
                    $activos = DB::table($tabla)->whereIn('id', $ids)->where($activo, true)->pluck('id');
                    $ids = $activos->count() === 1 ? $activos : $ids;
                }
                $out[$catalogo][(int) $id] = $ids->count() === 1 ? (int) $ids->first() : null;
                if ($ids->count() !== 1) {
                    $porque = $ids->isEmpty() ? 'no existe' : "hay {$ids->count()} con ese nombre";
                    if ($obligatorio) {
                        $faltan[] = "{$catalogo} «{$nombre}»: {$porque}";
                    } else {
                        $avisos[] = "{$catalogo} «{$nombre}»: {$porque}; se deja vacío.";
                    }
                }
            }
        }
        if ($faltan) {
            throw new RuntimeException("No se puede importar, faltan catálogos en este servidor:\n- " . implode("\n- ", $faltan));
        }

        return $out;
    }

    /** La misma carpeta (dueño, título y fecha de creación) ya está aquí, aunque la hayan borrado: no se duplica. */
    private function verificarNoImportadas(array $carpetas, array $colaboradores): void
    {
        $ya = [];
        foreach ($carpetas as $c) {
            $existe = DB::table('talento_recorridos')
                ->where('colaborador_id', $colaboradores[(int) $c['colaborador_id']]->id ?? 0)
                ->where('titulo', $c['titulo'])
                ->where('created_at', $c['created_at'])
                ->exists();
            if ($existe) {
                $ya[] = "«{$c['titulo']}»";
            }
        }
        if ($ya) {
            throw new RuntimeException('Estas carpetas ya están en este servidor (¿ya se importaron?): ' . implode(', ', $ya) . '. No se importa nada.');
        }
    }

    /** El alerta_id que va dentro de los datos del evento apunta a la alerta nueva. */
    private function reescribirDatosEvento(string $datos, array $alertas): string
    {
        $d = json_decode($datos, true);
        if (! is_array($d) || ! isset($d['alerta_id'])) {
            return $datos;
        }
        $d['alerta_id'] = $alertas[(int) $d['alerta_id']] ?? null;

        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Copia el archivo del .zip a la ruta que le toca con los ids de este servidor (talento/recorridos/{carpeta}/…,
     * talento/media/t_{orden}/…). Sin $aplicar no escribe nada, solo comprueba que el archivo viene en el .zip.
     */
    private function copiarArchivo(ZipArchive $zip, array $archivos, string $ruta, array $nuevos, array $tablas, string $tabla, int $viejo, bool $aplicar, array &$escritos): string
    {
        $entrada = $archivos[$ruta] ?? null;
        $contenido = $entrada !== null ? $zip->getFromName($entrada) : false;
        if ($contenido === false) {
            throw new RuntimeException("El .zip no trae el archivo de {$tabla} {$viejo} ({$ruta}).");
        }
        $nueva = preg_replace_callback('#recorridos/(\d+)/#', fn ($x) => 'recorridos/' . ($nuevos['talento_recorridos'][(int) $x[1]] ?? $x[1]) . '/', $ruta);
        $nueva = preg_replace_callback('#/t_(\d+)/#', fn ($x) => '/t_' . ($nuevos['tasks'][(int) $x[1]] ?? $x[1]) . '/', $nueva);
        if ($nueva === $ruta) {
            $nueva = 'talento/traslados/' . $ruta;
        }
        $disco = Storage::disk(self::DISCO);
        if ($disco->exists($nueva)) {
            $nueva = preg_replace('/(\.[^.\/]+)?$/', '-importada$1', $nueva, 1);
        }
        if ($aplicar) {
            $disco->put($nueva, $contenido);
            $escritos[] = $nueva;
        }

        return $nueva;
    }

    /**
     * Quién va a ver las órdenes importadas y quién recibe el aviso «Tienes N órdenes nuevas» (la app avisa de las
     * abiertas asignadas a la persona; las del área sin asignar se ven en el mapa, sin aviso).
     */
    private function quienLasVe(array $tareas): array
    {
        $ids = array_values($tareas);
        $asignadas = DB::table('task_user as tu')->join('tasks as t', 't.id', '=', 'tu.task_id')
            ->whereIn('tu.task_id', $ids)->whereIn('t.status', self::ABIERTAS)
            ->groupBy('tu.user_id')->selectRaw('tu.user_id, count(*) n')->pluck('n', 'user_id');
        $asignados = DB::table('task_user')->whereIn('task_id', $ids)->distinct()->pluck('user_id');
        $delArea = PlantaExterna::colaboradorIds();
        $userIds = $asignados->merge(TalentoColaborador::whereIn('id', $delArea)->pluck('user_id'))->filter()->unique();

        return User::whereIn('id', $userIds)->get()->map(function (User $u) use ($asignadas, $delArea) {
            $c = TalentoColaborador::where('user_id', $u->id)->first();
            $app = PermisosApp::de($u, $c);

            return [
                'nombre'         => trim($u->name . ' ' . $u->father_last_name),
                'login'          => $u->login_user,
                'activo'         => ! $u->isNotActive() && $c?->status === 'active',
                'del_area'       => $c && in_array($c->id, $delArea, true),
                'app_ordenes'    => $app['ordenes'],
                'app_mapa'       => $app['mapa'],
                'asignadas'      => (int) ($asignadas[$u->id] ?? 0),
            ];
        })->sortByDesc('asignadas')->values()->all();
    }
}
