<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\CajasZonaAuditoriaService;
use Illuminate\Console\Command;

/** #1625 — auditoría de SOLO LECTURA del número de caja por zona. Salida: conteos e ids de capa. */
class CajasAuditarCommand extends Command
{
    protected $signature = 'mapared:cajas-auditar {--site= : id del site para validar zonas contra él} {--ids=20 : máximo de ids a listar por tipo}';

    protected $description = '#1625: audita (solo lectura) el número de caja por zona: sin patrón, repetidos y zona inexistente.';

    public function handle(CajasZonaAuditoriaService $svc): int
    {
        $site = $this->option('site');
        $r = $svc->auditar($site !== null && $site !== '' ? (int) $site : null, max(0, (int) $this->option('ids')));

        $this->info("== Auditoría de cajas por zona (#1625, solo lectura) — cajas recorridas: {$r['total']} ==");
        $this->line("Sin patrón zona+caja: {$r['sin_patron']['n']}");
        $this->listar($r['sin_patron']['ids']);
        $this->line("Números repetidos por zona: {$r['repetidos']['n']}");
        foreach ($r['repetidos']['grupos'] as $g) {
            $this->line("  zona {$g['zona']} caja {$g['caja']}: ids " . implode(', ', $g['ids']));
        }
        if ($r['zona_inexistente']['determinado']) {
            $this->line("Zona inexistente en el site: {$r['zona_inexistente']['n']}");
            $this->listar($r['zona_inexistente']['ids']);
        } else {
            $this->line('Zona inexistente: sin determinar (no hay zonas PON configuradas).');
        }

        return self::SUCCESS;
    }

    private function listar(array $ids): void
    {
        if ($ids) {
            $this->line('  ids: ' . implode(', ', $ids));
        }
    }
}
