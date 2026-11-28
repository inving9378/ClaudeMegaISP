<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\CadenaLuzAuditoriaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** #1655 — SOLO LECTURA sobre el mapa: audita dónde se corta la cadena de luz por puerto PON. Pesado (~1 s por PON). */
class CadenaLuzAuditarCommand extends Command
{
    public const ARCHIVO = 'mapared/cadena-luz.json';

    protected $signature = 'mapared:cadena-luz-auditar {--olt= : id del equipo OLT} {--limite= : máximo de puertos PON} {--json : guarda el resultado en storage/app/mapared/cadena-luz.json}';

    protected $description = '#1655: audita (solo lectura) la cadena de luz por puerto PON: completa / parcial / sin salida y dónde se corta.';

    public function handle(CadenaLuzAuditoriaService $svc): int
    {
        $olt = $this->option('olt') !== null && $this->option('olt') !== '' ? (int) $this->option('olt') : null;
        $limite = $this->option('limite') !== null && $this->option('limite') !== '' ? max(1, (int) $this->option('limite')) : null;
        $puertos = $svc->puertosPon($olt, $limite);
        $this->info('Auditando '.count($puertos).' puertos PON (≈1 s por PON)…');
        $filas = $svc->auditar($puertos);
        $t = $svc->totales($filas);

        $this->table(
            ['PON', 'OLT', 'Tarj.', 'Puerto', 'Estado', 'Cajas', 'Clientes', 'Sin dist.', 'Spl. s/rel.', 'Hojas'],
            array_map(fn ($f) => [$f['puerto_id'], $f['olt'], $f['tarjeta'], $f['puerto'], $f['estado'], $f['cajas'], $f['clientes'], $f['tramos_sin_distancia'], $f['splitters_sin_relacion'], $f['hojas_sin_cliente']], $filas)
        );
        $this->line("Totales: completa {$t['completa']} · parcial {$t['parcial']} · sin salida {$t['sin_salida']} · de {$t['total']}");

        if ($this->option('json')) {
            Storage::disk('local')->put(self::ARCHIVO, json_encode([
                'calculado_en' => now()->toIso8601String(),
                'totales' => $t,
                'filas' => $filas,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $this->info('Guardado en storage/app/'.self::ARCHIVO);
        }

        return self::SUCCESS;
    }
}
