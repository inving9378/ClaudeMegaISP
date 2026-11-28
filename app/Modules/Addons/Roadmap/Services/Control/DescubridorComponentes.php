<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * #2199 — descubre componentes desde las carpetas y manifiestos de `app/Modules`, la tabla
 * `module_registry` (solo lectura) y `config/roadmap_control.php`. La tabla legacy `modules` no se usa.
 *
 * `planear()` no escribe nada; `aplicar()` escribe exactamente ese plan. Reglas:
 *  - todo componente nuevo nace `candidato`;
 *  - nunca cambia clasificación, estados, criticidad, responsables, fechas, padre, área ni entornos;
 *  - nombre y tipo solo se actualizan mientras nadie lo haya revisado (`revisado_at` vacío);
 *  - lo que deja de existir en las fuentes se marca (`desaparecido_at`), no se borra;
 *  - los vínculos con items solo se agregan como sugeridos; los existentes no se tocan.
 */
class DescubridorComponentes
{
    private string $raiz;

    public function __construct(?string $raiz = null)
    {
        $this->raiz = rtrim($raiz ?? base_path(), '/');
    }

    /**
     * @return array{nuevos: array, cambios: array, desaparecidos: array, reaparecidos: array, vinculos: array, avisos: string[], descubiertos: int}
     */
    public function planear(): array
    {
        $avisos = [];
        $descubiertos = $this->descubrir($avisos);
        $existentes = DevctlComponent::query()->get();

        $plan = ['nuevos' => [], 'cambios' => [], 'desaparecidos' => [], 'reaparecidos' => [], 'vinculos' => []];

        // 1) por id estable; 2) lo que quede, por ruta (un manifiesto nuevo o renombrado no cambia el id).
        $porClave = $existentes->keyBy('clave');
        $parejas = [];
        $usados = [];
        foreach ($descubiertos as $clave => $d) {
            if ($c = $porClave->get($clave)) {
                $parejas[$clave] = $c;
                $usados[$c->id] = true;
            }
        }
        foreach ($descubiertos as $clave => $d) {
            if (isset($parejas[$clave]) || $d['ruta'] === null) {
                continue;
            }
            $c = $existentes->first(fn ($e) => $e->ruta === $d['ruta'] && ! isset($usados[$e->id]));
            if ($c) {
                $parejas[$clave] = $c;
                $usados[$c->id] = true;
            }
        }

        $claveDeSlug = [];
        foreach ($descubiertos as $clave => $d) {
            $c = $parejas[$clave] ?? null;
            $claveFinal = $c->clave ?? $clave;
            $claveDeSlug[$claveFinal] = $claveFinal;
            if ($slug = $d['datos_descubiertos']['slug'] ?? null) {
                $claveDeSlug[$slug] = $claveFinal;
            }

            if (! $c) {
                $plan['nuevos'][] = ['clave' => $clave] + $d;
                continue;
            }

            $campos = ['origen', 'ruta', 'datos_descubiertos'];
            if ($c->revisado_at === null) {
                array_push($campos, 'nombre', 'tipo');
            }
            $cambios = [];
            foreach ($campos as $campo) {
                if ($this->normalizar($c->{$campo}) !== $this->normalizar($d[$campo])) {
                    $cambios[$campo] = [$c->{$campo}, $d[$campo]];
                }
            }
            if ($cambios) {
                $plan['cambios'][] = ['id' => $c->id, 'clave' => $c->clave, 'cambios' => $cambios];
            }
            if ($c->desaparecido_at !== null) {
                $plan['reaparecidos'][] = ['id' => $c->id, 'clave' => $c->clave];
            }
        }

        foreach ($existentes as $c) {
            if (isset($usados[$c->id])) {
                continue;
            }
            if ($c->desaparecido_at === null && in_array($c->origen, ['manifiesto', 'carpeta', 'registro', 'config'], true)) {
                $plan['desaparecidos'][] = ['id' => $c->id, 'clave' => $c->clave];
            }
        }

        $plan['vinculos'] = $this->sugerirVinculos($claveDeSlug);
        $plan['avisos'] = $avisos;
        $plan['descubiertos'] = count($descubiertos);

        return $plan;
    }

    /** Escribe el plan completo en una transacción. */
    public function aplicar(array $plan): void
    {
        DB::transaction(function () use ($plan) {
            $ahora = now();

            foreach ($plan['nuevos'] as $n) {
                $c = DevctlComponent::create($n + ['clasificacion' => 'candidato', 'descubierto_at' => $ahora]);
                $this->historial($c->id, 'creado', [
                    'clave' => [null, $c->clave], 'nombre' => [null, $c->nombre], 'tipo' => [null, $c->tipo],
                    'clasificacion' => [null, 'candidato'],
                ]);
            }

            foreach ($plan['cambios'] as $cambio) {
                $c = DevctlComponent::findOrFail($cambio['id']);
                foreach ($cambio['cambios'] as $campo => [, $despues]) {
                    // Revisado entre el plan y la escritura: nombre y tipo ya son de la persona.
                    if ($c->revisado_at !== null && in_array($campo, ['nombre', 'tipo'], true)) {
                        unset($cambio['cambios'][$campo]);
                        continue;
                    }
                    $c->{$campo} = $despues;
                }
                if ($cambio['cambios']) {
                    $c->save();
                    $this->historial($c->id, 'actualizado', $cambio['cambios']);
                }
            }

            foreach (['desaparecidos' => ['desaparecido', $ahora], 'reaparecidos' => ['reaparecido', null]] as $lista => [$evento, $valor]) {
                foreach ($plan[$lista] as $fila) {
                    $c = DevctlComponent::findOrFail($fila['id']);
                    $antes = $c->desaparecido_at?->toIso8601String();
                    $c->desaparecido_at = $valor;
                    $c->save();
                    $this->historial($c->id, $evento, ['desaparecido_at' => [$antes, $valor?->toIso8601String()]]);
                }
            }

            if ($plan['vinculos']) {
                $ids = DevctlComponent::query()->pluck('id', 'clave');
                foreach (array_chunk($plan['vinculos'], 500) as $bloque) {
                    DB::table('devctl_component_items')->insertOrIgnore(array_map(fn ($v) => [
                        'component_id'    => $ids[$v['clave']],
                        'roadmap_item_id' => $v['roadmap_item_id'],
                        'estado'          => 'sugerido',
                        'created_at'      => $ahora,
                        'updated_at'      => $ahora,
                    ], $bloque));
                }
            }
        });
    }

    private function historial(int $componentId, string $evento, array $cambios): void
    {
        DevctlComponentHistory::create([
            'component_id' => $componentId,
            'evento'       => $evento,
            'cambios'      => $cambios,
            'origen'       => 'descubrimiento',
        ]);
    }

    /** @return array<string, array> componentes presentes en las fuentes, por id estable */
    private function descubrir(array &$avisos): array
    {
        $carpetas = [];
        foreach (['Core' => 'core', 'Addons' => 'addon'] as $dir => $capa) {
            foreach (glob("{$this->raiz}/app/Modules/{$dir}/*", GLOB_ONLYDIR) ?: [] as $ruta) {
                $carpetas[] = [$dir, $capa, basename($ruta), $ruta];
            }
        }
        // Una raíz equivocada marcaría todo el inventario como desaparecido.
        if ($carpetas === []) {
            throw new RuntimeException("No hay carpetas de módulos en {$this->raiz}/app/Modules; no se descubre nada.");
        }

        $registro = DB::table('module_registry')->orderBy('slug')->get(['slug', 'name', 'type', 'active'])->keyBy('slug');
        $descubiertos = [];
        $slugsConCarpeta = [];

        foreach ($carpetas as [$dir, $capa, $nombre, $ruta]) {
            $relativa = "app/Modules/{$dir}/{$nombre}";
            $manifiesto = null;
            if (is_file("{$ruta}/module.json")) {
                $manifiesto = json_decode((string) file_get_contents("{$ruta}/module.json"), true);
                if (! is_array($manifiesto) || empty($manifiesto['slug'])) {
                    $avisos[] = "Manifiesto ilegible o sin slug: {$relativa}/module.json";
                    $manifiesto = null;
                }
            }

            $slug = $manifiesto['slug'] ?? null;
            $clave = $slug;
            if ($slug !== null && isset($descubiertos[$slug])) {
                $avisos[] = "Slug repetido «{$slug}» en {$relativa}: se identifica por carpeta.";
                $slug = $clave = null;
            }
            $clave ??= "dir:{$capa}-" . Str::kebab($nombre);
            // Sin manifiesto, el registro se reconoce por el slug convencional de la carpeta.
            $slugRegistro = $slug ?? "{$capa}-" . Str::kebab($nombre);
            $fila = $registro->get($slugRegistro);
            if ($fila) {
                $slugsConCarpeta[$slugRegistro] = true;
            }
            $tipo = $manifiesto['type'] ?? $capa;

            $descubiertos[$clave] = [
                'nombre' => (string) ($manifiesto['name'] ?? $fila->name ?? $nombre),
                'tipo'   => in_array($tipo, DevctlComponent::TIPOS, true) ? $tipo : $capa,
                'origen' => $manifiesto ? 'manifiesto' : 'carpeta',
                'ruta'   => $relativa,
                'datos_descubiertos' => [
                    'slug'                => $fila ? $slugRegistro : $slug,
                    'version_manifiesto'  => $manifiesto['version'] ?? null,
                    'registrado'          => $fila !== null,
                    'activo'              => $fila ? (bool) $fila->active : null,
                ],
            ];
        }

        foreach ($registro as $slug => $fila) {
            if (isset($slugsConCarpeta[$slug]) || isset($descubiertos[$slug])) {
                continue;
            }
            $descubiertos[$slug] = [
                'nombre' => (string) $fila->name,
                'tipo'   => in_array($fila->type, DevctlComponent::TIPOS, true) ? $fila->type : 'modulo',
                'origen' => 'registro',
                'ruta'   => null,
                'datos_descubiertos' => [
                    'slug' => $slug, 'registrado' => true, 'activo' => (bool) $fila->active, 'sin_carpeta' => true,
                ],
            ];
        }

        foreach ((array) config('roadmap_control.ext', []) as $clave => $def) {
            $rutas = array_values((array) ($def['rutas'] ?? []));
            $presentes = array_values(array_filter($rutas, fn ($r) => file_exists("{$this->raiz}/{$r}")));
            if ($rutas !== [] && $presentes === []) {
                $avisos[] = "Área {$clave}: ninguna de sus rutas existe.";
                continue;
            }
            $descubiertos[$clave] = [
                'nombre' => (string) $def['nombre'],
                'tipo'   => in_array($def['tipo'] ?? null, DevctlComponent::TIPOS, true) ? $def['tipo'] : 'servicio',
                'origen' => 'config',
                'ruta'   => null,
                'datos_descubiertos' => [
                    'rutas'            => $presentes,
                    'rutas_faltantes'  => array_values(array_diff($rutas, $presentes)),
                ],
            ];
        }

        return $descubiertos;
    }

    /**
     * Vínculos sugeridos que aún no existen: item cuyo `modulo_slug` (o su etiqueta, traducida con
     * config/roadmap_modulos.php) es un componente descubierto. Solo lee roadmap_items.
     *
     * @param  array<string, string>  $claveDeSlug
     * @return array<int, array{clave: string, roadmap_item_id: int}>
     */
    private function sugerirVinculos(array $claveDeSlug): array
    {
        $ya = [];
        $pares = DB::table('devctl_component_items as v')
            ->join('devctl_components as c', 'c.id', '=', 'v.component_id')
            ->select('c.clave', 'v.roadmap_item_id')->cursor();
        foreach ($pares as $p) {
            $ya["{$p->clave}|{$p->roadmap_item_id}"] = true;
        }

        $vinculos = [];
        foreach (DB::table('roadmap_items')->select('id', 'title', 'modulo', 'modulo_slug')->orderBy('id')->cursor() as $i) {
            $slug = $i->modulo_slug ?: RoadmapItem::slugDeModulo($i->modulo, $i->title);
            $clave = $slug !== null ? ($claveDeSlug[$slug] ?? null) : null;
            if ($clave !== null && ! isset($ya["{$clave}|{$i->id}"])) {
                $vinculos[] = ['clave' => $clave, 'roadmap_item_id' => (int) $i->id];
            }
        }

        return $vinculos;
    }

    /** Compara sin depender del orden de llaves (MySQL reordena las de una columna JSON). */
    private function normalizar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }
        $valor = array_map(fn ($v) => $this->normalizar($v), $valor);
        if (! array_is_list($valor)) {
            ksort($valor);
        }

        return $valor;
    }
}
