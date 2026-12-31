<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * #2859 — pasa a Red lo que está en «Proyectos» del árbol del Mapa de red.
 *
 * En el árbol, «Red» y «Proyectos» no son carpetas: son la clasificación de cada elemento
 * (`mapared_layers.classification`: network / project). Las carpetas (`mapared_proyects`) se ven en los dos lados.
 * Pasar un elemento a Red solo cambia esa clasificación y conserva todo lo demás: carpeta, trazo, entradas, puertos y cables.
 *
 * Escribe solo `classification`, y sin Eloquent, para no disparar efectos del guardado (una caja sin equipos crearía
 * charolas). Deja un renglón por elemento en `mapared_historial` e invalida la caché del árbol.
 *
 * Por defecto deja en Proyectos cuatro grupos que conviene revisar antes. Cada uno se incluye con --incluir:
 *  - pendientes: el nombre lleva la palabra PEN, PEND o PENDIENTE (aún sin construir);
 *  - kmz: puntos importados de un KMZ sin convertir (la conversión solo existe en Proyectos);
 *  - iguales: ya hay uno igual en Red (misma carpeta, tipo y nombre; o caja de servicio con la misma clave Z#C#);
 *  - repetidas: cajas de servicio cuya clave Z#C# repite la de otra caja de Proyectos (en Red quedarían dos con la misma clave).
 */
class ProyectosARedService
{
    public const GRUPOS = ['pendientes', 'kmz', 'iguales', 'repetidas'];

    public const TIPO_RESPALDO = 'proyectos-a-red';

    private const LOTE = 500;

    /**
     * Solo lectura.
     *
     * @param  string[]  $incluir  grupos que también pasan (ver GRUPOS)
     */
    public function propuesta(array $incluir = []): array
    {
        $incluir = array_values(array_intersect(self::GRUPOS, $incluir));
        $proyecto = DB::table('mapared_layers')->where('classification', PasoARedService::PROYECTO)->orderBy('id')
            ->get(['id', 'project_id', 'dialog', 'type', 'label', 'data', 'nombre_gen', 'text']);
        $red = DB::table('mapared_layers')->where('classification', PasoARedService::RED)
            ->get(['id', 'project_id', 'dialog', 'label', 'data', 'nombre_gen']);

        $firmasRed = [];
        $clavesRed = [];
        foreach ($red as $c) {
            if (($n = self::nombre($c)) !== '') {
                $firmasRed[self::firma($c->project_id, $c->dialog, $n)] = true;
            }
            if ($c->dialog === 'service_box' && ($k = ReclasificarProyectosARedService::claveIdentidad($c->nombre_gen))) {
                $clavesRed[$k] = true;
            }
        }
        $clavesProyecto = [];
        foreach ($proyecto as $c) {
            if ($c->dialog === 'service_box' && ($k = ReclasificarProyectosARedService::claveIdentidad($c->nombre_gen))) {
                $clavesProyecto[$k] = ($clavesProyecto[$k] ?? 0) + 1;
            }
        }

        $r = [
            'incluir' => $incluir,
            'antes' => ['proyectos' => $proyecto->count(), 'red' => $red->count()],
            'carpetas' => DB::table('mapared_proyects')->count(),
            'mover' => [],
            'mover_por_tipo' => [],
            'quedan' => [],
            'quedan_por_grupo' => array_fill_keys(self::GRUPOS, 0),
            'quedan_por_grupo_y_tipo' => array_fill_keys(self::GRUPOS, []),
            'sin_carpeta' => 0,
            'repetidos_entre_si' => 0,
            'detalle' => [],
        ];
        $firmasMovidas = [];
        foreach ($proyecto as $c) {
            $nombre = self::nombre($c);
            $tipo = $c->dialog ?: ($c->type ?: 'sin tipo');
            $grupos = $this->grupos($c, $nombre, $firmasRed, $clavesRed, $clavesProyecto);
            $pendientes = array_values(array_diff($grupos, $incluir));
            if ($pendientes) {
                $r['quedan'][] = (int) $c->id;
                foreach ($pendientes as $g) {
                    $r['quedan_por_grupo'][$g]++;
                    $r['quedan_por_grupo_y_tipo'][$g][$tipo] = ($r['quedan_por_grupo_y_tipo'][$g][$tipo] ?? 0) + 1;
                }
                $r['detalle'][] = [(int) $c->id, $tipo, $c->project_id, 'se_queda:'.implode('+', $pendientes), $nombre];

                continue;
            }
            $r['mover'][] = (int) $c->id;
            $r['mover_por_tipo'][$tipo] = ($r['mover_por_tipo'][$tipo] ?? 0) + 1;
            if ($c->project_id === null) {
                $r['sin_carpeta']++;
            }
            if ($nombre !== '') {
                $f = self::firma($c->project_id, $c->dialog, $nombre);
                $firmasMovidas[$f] = ($firmasMovidas[$f] ?? 0) + 1;
            }
            $r['detalle'][] = [(int) $c->id, $tipo, $c->project_id, 'pasa_a_red', $nombre];
        }
        arsort($r['mover_por_tipo']);
        foreach ($firmasMovidas as $n) {
            $r['repetidos_entre_si'] += $n > 1 ? $n : 0;
        }
        $r['despues'] = ['proyectos' => $r['antes']['proyectos'] - count($r['mover']), 'red' => $r['antes']['red'] + count($r['mover'])];
        $r['nomenclaturas'] = $this->nomenclaturas($r['mover']);

        return $r;
    }

    /**
     * Escribe. Respaldo JSON antes de escribir, transacción y un renglón de historial por elemento.
     *
     * @param  int[]  $ids
     * @return array{archivo: ?string, movidas: int}
     */
    public function aplicar(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (! $ids) {
            return ['archivo' => null, 'movidas' => 0];
        }
        $dir = storage_path('app/mapared/respaldos');
        File::ensureDirectoryExists($dir);
        $archivo = $dir.'/proyectos-a-red-'.date('Ymd-His').'.json';
        $this->escribirRespaldo($archivo, 'en_curso', $ids);

        try {
            $movidos = DB::transaction(fn () => $this->cambiar($ids, PasoARedService::PROYECTO, PasoARedService::RED));
        } catch (\Throwable $e) {
            File::delete($archivo); // la transacción se deshizo: no quedó nada que regresar

            throw $e;
        }
        if (! $movidos) {
            File::delete($archivo); // ya estaba todo en Red: correrlo otra vez no deja nada

            return ['archivo' => null, 'movidas' => 0];
        }
        // El respaldo queda solo con lo que de verdad cambió (si alguien movió algo entre la vista previa y el aplicar).
        $this->escribirRespaldo($archivo, 'aplicado', $movidos);
        MapaRedProyectRepository::invalidateNodesCache();

        return ['archivo' => $archivo, 'movidas' => count($movidos)];
    }

    /**
     * Regresa a Proyectos exactamente lo que movió una corrida. Una caja que en Red ya recibió clientes no se regresa
     * (misma regla que «Pasar a proyectos» en el árbol).
     *
     * @return array{error: ?string, restauradas: int, con_clientes: int, sin_cambio: int}
     */
    public function deshacer(string $archivo): array
    {
        $vacio = ['restauradas' => 0, 'con_clientes' => 0, 'sin_cambio' => 0];
        if (! File::exists($archivo)) {
            return ['error' => "No existe el respaldo {$archivo}"] + $vacio;
        }
        $j = json_decode(File::get($archivo), true);
        if (! is_array($j) || ($j['tipo'] ?? null) !== self::TIPO_RESPALDO || ! is_array($j['ids'] ?? null)) {
            return ['error' => 'El archivo no es un respaldo de mapared:proyectos-a-red'] + $vacio;
        }
        $ids = array_values(array_unique(array_map('intval', $j['ids'])));
        $conClientes = $ids ? DB::table('nomenclatures')->whereIn('mapared_layer_id', $ids)->whereNotNull('client_id')
            ->distinct()->pluck('mapared_layer_id')->map(fn ($v) => (int) $v)->all() : [];
        $regresar = array_values(array_diff($ids, $conClientes));
        $regresados = DB::transaction(fn () => $this->cambiar($regresar, PasoARedService::RED, PasoARedService::PROYECTO));
        MapaRedProyectRepository::invalidateNodesCache();

        return ['error' => null, 'restauradas' => count($regresados), 'con_clientes' => count($conClientes),
            'sin_cambio' => count($regresar) - count($regresados)];
    }

    /** @return int[] ids que sí cambiaron (solo los que estaban en $de: correrlo dos veces no hace nada de más) */
    private function cambiar(array $ids, string $de, string $a): array
    {
        $cambiados = [];
        foreach (array_chunk($ids, self::LOTE) as $lote) {
            $vigentes = DB::table('mapared_layers')->whereIn('id', $lote)->where('classification', $de)
                ->lockForUpdate()->pluck('id')->map(fn ($v) => (int) $v)->all();
            if (! $vigentes) {
                continue;
            }
            DB::table('mapared_layers')->whereIn('id', $vigentes)->update(['classification' => $a, 'updated_at' => now()]);
            foreach ($vigentes as $id) {
                MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $id, 'classification', $de, $a);
            }
            array_push($cambiados, ...$vigentes);
        }

        return $cambiados;
    }

    private function escribirRespaldo(string $archivo, string $estado, array $ids): void
    {
        File::put($archivo, json_encode([
            'tipo' => self::TIPO_RESPALDO,
            'estado' => $estado,
            'fecha' => now()->toIso8601String(),
            'base' => DB::connection()->getDatabaseName(),
            'clasificacion_anterior' => PasoARedService::PROYECTO,
            'ids' => array_values($ids),
        ]));
    }

    /** @return string[] grupos de revisión a los que pertenece el elemento (vacío = pasa sin más) */
    private function grupos(object $c, string $nombre, array $firmasRed, array $clavesRed, array $clavesProyecto): array
    {
        $g = [];
        $datos = json_decode((string) $c->data, true);
        if (ReclasificarProyectosARedService::esPendiente($c->nombre_gen, $c->text, is_array($datos) ? ($datos['name'] ?? null) : null, $nombre)) {
            $g[] = 'pendientes';
        }
        if ($c->dialog === 'kmz') {
            $g[] = 'kmz';
        }
        $clave = $c->dialog === 'service_box' ? ReclasificarProyectosARedService::claveIdentidad($c->nombre_gen) : null;
        if (($nombre !== '' && isset($firmasRed[self::firma($c->project_id, $c->dialog, $nombre)])) || ($clave && isset($clavesRed[$clave]))) {
            $g[] = 'iguales';
        }
        if ($clave && ($clavesProyecto[$clave] ?? 0) > 1) {
            $g[] = 'repetidas';
        }

        return $g;
    }

    /** Nombre visible en el árbol: data[label], como lo arma MapaRedProyectRepository. Normalizado para comparar. */
    private static function nombre(object $c): string
    {
        $datos = json_decode((string) $c->data, true);
        $campo = (string) ($c->label ?? '');
        $valor = is_array($datos) && $campo !== '' ? ($datos[$campo] ?? null) : null;

        return is_scalar($valor) ? mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $valor))) : '';
    }

    private static function firma(mixed $carpeta, ?string $dialog, string $nombre): string
    {
        return ($carpeta ?? 'raiz').'|'.($dialog ?? '').'|'.$nombre;
    }

    /** Nomenclaturas ligadas a las cajas que pasan (en Red quedan asignables). */
    private function nomenclaturas(array $ids): array
    {
        $r = ['cajas' => 0, 'nomenclaturas' => 0, 'con_cliente' => 0];
        foreach (array_chunk($ids, 2000) as $lote) {
            $q = DB::table('nomenclatures')->whereIn('mapared_layer_id', $lote);
            $r['nomenclaturas'] += (clone $q)->count();
            $r['con_cliente'] += (clone $q)->whereNotNull('client_id')->count();
            $r['cajas'] += (clone $q)->distinct()->count('mapared_layer_id');
        }

        return $r;
    }
}
