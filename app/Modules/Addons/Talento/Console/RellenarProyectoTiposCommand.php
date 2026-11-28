<?php

namespace App\Modules\Addons\Talento\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Item #2270 (decisiones de #1997): rellena talento_work_order_types.project_id de los tipos viejos
 * emparejando por NOMBRE (nunca por id: dev y prod no coinciden).
 *
 * Sin banderas solo simula. --aplicar respalda en JSON las filas a tocar y luego escribe, solo donde
 * project_id es NULL. --revertir=<json> regresa a NULL lo que ese respaldo escribió. Lo que no tenga
 * coincidencia única queda en NULL y sale en el reporte; no crea proyectos ni usa uno por defecto.
 */
class RellenarProyectoTiposCommand extends Command
{
    protected $signature = 'talento:rellenar-proyecto-tipos
        {--aplicar : Escribe los cambios (por defecto solo simula)}
        {--revertir= : Ruta del JSON de respaldo a revertir}
        {--dir= : Carpeta del respaldo (por defecto storage/app/talento/respaldos)}';

    protected $description = 'Rellena el proyecto de los tipos de orden viejos por nombre (simula por defecto).';

    /** Nombre del tipo → título del proyecto (la correspondencia de TYPE_PROJECT_MAP, sin ids). */
    private const CORRESPONDENCIA = [
        'Instalación nueva'            => 'INSTALACIONES',
        'Soporte/reparación (garantía)' => 'REPARACION',
        'Cambio de equipo'             => 'ORDEN DE SERVICIO',
        'Reubicación'                  => 'CAMBIO DE DOMICILIO',
        'Baja/retiro'                  => 'Planta Externa Garantias',
    ];

    public function handle(): int
    {
        if ($ruta = $this->option('revertir')) {
            return $this->revertir($ruta);
        }

        [$cambios, $pendientes] = $this->planear();

        $this->info('Base de datos: ' . DB::connection()->getDatabaseName());
        $this->info('Tipos sin proyecto: ' . (count($cambios) + count($pendientes)));

        if ($cambios) {
            $this->table(
                ['Tipo (id)', 'Nombre', 'Antes', 'Proyecto (id)', 'Título'],
                array_map(fn ($c) => [$c['id'], $c['tipo'], 'NULL', $c['valor_nuevo'], $c['proyecto']], $cambios)
            );
        }
        if ($pendientes) {
            $this->warn('Quedan en NULL (revisar a mano):');
            $this->table(['Tipo (id)', 'Nombre', 'Motivo'], $pendientes);
        }

        if (! $this->option('aplicar')) {
            $this->line('Simulación: no se escribió nada. Usa --aplicar para escribir.');
            return self::SUCCESS;
        }
        if (! $cambios) {
            $this->line('Nada que escribir.');
            return self::SUCCESS;
        }

        $dir = rtrim($this->option('dir') ?: storage_path('app/talento/respaldos'), '/');
        $ruta = $dir . '/proyecto-tipos-' . now()->format('Ymd-His-u') . '.json';
        $json = json_encode(
            ['base' => DB::connection()->getDatabaseName(), 'fecha' => now()->toIso8601String(), 'filas' => $cambios],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        if ((! is_dir($dir) && ! @mkdir($dir, 0775, true)) || @file_put_contents($ruta, $json) === false) {
            $this->error('No se puede escribir el respaldo en ' . $dir . '; no se cambió nada.');
            return self::FAILURE;
        }

        $n = DB::transaction(function () use ($cambios) {
            $n = 0;
            foreach ($cambios as $c) {
                $n += DB::table('talento_work_order_types')
                    ->where('id', $c['id'])->whereNull('project_id')
                    ->update(['project_id' => $c['valor_nuevo']]);
            }
            return $n;
        });

        $this->info("Actualizados: {$n}. Respaldo: {$ruta}");
        $this->line("Para revertir: php artisan talento:rellenar-proyecto-tipos --revertir={$ruta}");

        return self::SUCCESS;
    }

    /** @return array{0: array<int, array>, 1: array<int, array>} [cambios, pendientes] */
    private function planear(): array
    {
        $correspondencia = [];
        foreach (self::CORRESPONDENCIA as $tipo => $proyecto) {
            $correspondencia[$this->normalizar($tipo)] = $this->normalizar($proyecto);
        }

        $proyectos = DB::table('projects')->whereNull('deleted_at')->get(['id', 'title'])
            ->groupBy(fn ($p) => $this->normalizar($p->title));
        $tipos = DB::table('talento_work_order_types')->orderBy('id')->get(['id', 'name', 'project_id']);
        // Un nombre de tipo repetido (con o sin proyecto) es ambiguo.
        $repetidos = $tipos->countBy(fn ($t) => $this->normalizar($t->name));

        $cambios = $pendientes = [];
        foreach ($tipos->whereNull('project_id') as $t) {
            $clave = $this->normalizar($t->name);
            $destino = $correspondencia[$clave] ?? null;
            $hallados = $destino === null ? collect() : $proyectos->get($destino, collect());

            $motivo = match (true) {
                $destino === null       => 'sin correspondencia para este nombre',
                $repetidos[$clave] > 1  => 'ambiguo: hay varios tipos con este nombre',
                $hallados->isEmpty()    => 'sin proyecto con ese título',
                $hallados->count() > 1  => 'ambiguo: proyectos ' . $hallados->pluck('id')->implode(', '),
                default                 => null,
            };

            if ($motivo !== null) {
                $pendientes[] = [(int) $t->id, $t->name, $motivo];
                continue;
            }

            $cambios[] = [
                'id'             => (int) $t->id,
                'tipo'           => $t->name,
                'valor_anterior' => null,
                'valor_nuevo'    => (int) $hallados->first()->id,
                'proyecto'       => $hallados->first()->title,
            ];
        }

        return [$cambios, $pendientes];
    }

    private function normalizar(?string $texto): string
    {
        return mb_strtolower(trim(Str::ascii((string) $texto)));
    }

    private function revertir(string $ruta): int
    {
        $respaldo = json_decode((string) @file_get_contents($ruta), true);
        if (! is_array($respaldo['filas'] ?? null)) {
            $this->error('Respaldo ilegible: ' . $ruta);
            return self::FAILURE;
        }
        if (($respaldo['base'] ?? null) !== DB::connection()->getDatabaseName()) {
            $this->error('El respaldo es de otra base de datos (' . ($respaldo['base'] ?? '?') . '); no se cambió nada.');
            return self::FAILURE;
        }

        // Solo regresa lo que sigue como lo dejó el comando: un cambio posterior a mano no se pisa.
        $n = DB::transaction(function () use ($respaldo) {
            $n = 0;
            foreach ($respaldo['filas'] as $f) {
                $n += DB::table('talento_work_order_types')
                    ->where('id', $f['id'])->where('project_id', $f['valor_nuevo'])
                    ->update(['project_id' => null]);
            }
            return $n;
        });

        $this->info("Revertidos: {$n} de " . count($respaldo['filas']) . '.');

        return self::SUCCESS;
    }
}
