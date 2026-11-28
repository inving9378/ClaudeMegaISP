<?php

namespace App\Console\Commands\Active;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * #1780 — reporte SOLO LECTURA de cuánto ocupa cada tipo de foto por mes (MB y cantidad).
 * Usa la columna `bytes` si existe y está llena; si no, el tamaño del archivo en disco.
 * No borra ni mueve nada y no imprime nombres, rutas ni datos de clientes.
 *
 *   php artisan fotos:reporte-ocupacion [--json]
 */
class FotosReporteOcupacionCommand extends Command
{
    protected $signature = 'fotos:reporte-ocupacion {--json : Salida en JSON}';

    protected $description = 'Reporte de solo lectura: MB y número de fotos por tipo y por mes';

    /** @var array<string, array<string, array{n:int,bytes:int}>> */
    private array $acum = [];

    public function handle(): int
    {
        // Evidencia de orden: se separa INE e identificación, fachada y el resto por tipo de evidencia.
        $tipos = DB::table('talento_evidence_types')->pluck('name', 'id');
        DB::table('talento_work_order_media')->orderBy('id')->each(function ($m) use ($tipos) {
            $nombre = (string) ($tipos[$m->evidence_type_id] ?? '');
            if (in_array($m->type, ['ine_front', 'ine_back'], true)) {
                $cat = 'Identificación (INE)';
            } elseif (stripos($nombre, 'fachada') !== false) {
                $cat = 'Fachada';
            } else {
                $cat = 'Evidencia de orden: ' . ($nombre !== '' ? $nombre : $m->type);
            }
            $this->sumar($cat, $m->created_at, $m->bytes, 'local', $m->file_path);
        });

        DB::table('talento_caja_inspections')->orderBy('id')->each(
            fn ($r) => $this->sumar('Inspección de caja', $r->created_at, $r->bytes, 'local', $r->photo_path)
        );
        DB::table('talento_hallazgo_fotos')->orderBy('id')->each(
            fn ($r) => $this->sumar('Hallazgo de recorrido', $r->created_at ?? null, $r->bytes, 'local', $r->path ?? ($r->file_path ?? null))
        );
        DB::table('mapared_fotos')->orderBy('id')->each(
            fn ($r) => $this->sumar('Mapa de red', $r->created_at, $r->bytes, $r->disk ?: 'public', $r->path)
        );
        DB::table('task_closures')->whereNotNull('photo_path')->orderBy('id')->each(
            fn ($r) => $this->sumar('Cierres de la app vieja', $r->created_at, null, 'public', $r->photo_path)
        );

        ksort($this->acum);
        $filas = [];
        foreach ($this->acum as $cat => $meses) {
            ksort($meses);
            foreach ($meses as $mes => $v) {
                $filas[] = ['tipo' => $cat, 'mes' => $mes, 'fotos' => $v['n'], 'mb' => round($v['bytes'] / 1048576, 2)];
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode($filas, JSON_UNESCAPED_UNICODE));
        } elseif (! $filas) {
            $this->info('Sin fotos registradas.');
        } else {
            $this->table(['Tipo', 'Mes', 'Fotos', 'MB'], $filas);
            $this->info('Total: ' . array_sum(array_column($filas, 'fotos')) . ' fotos, ' . round(array_sum(array_column($filas, 'mb')), 2) . ' MB');
        }

        return self::SUCCESS;
    }

    private function sumar(string $cat, $fecha, $bytes, string $disco, ?string $ruta): void
    {
        $b = (int) $bytes;
        if ($b <= 0 && $ruta) {
            try {
                $d = Storage::disk($disco);
                $b = $d->exists($ruta) ? (int) $d->size($ruta) : 0;
            } catch (\Throwable $e) {
                $b = 0;
            }
        }
        $mes = $fecha ? substr((string) $fecha, 0, 7) : 'sin fecha';
        $this->acum[$cat][$mes]['n'] = ($this->acum[$cat][$mes]['n'] ?? 0) + 1;
        $this->acum[$cat][$mes]['bytes'] = ($this->acum[$cat][$mes]['bytes'] ?? 0) + $b;
    }
}
