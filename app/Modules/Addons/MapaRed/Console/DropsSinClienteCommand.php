<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\DropDomicilioService;
use Illuminate\Console\Command;

/** #3106 — SOLO LECTURA: cables instalados sin cliente, por zona y caja (códigos y conteos, sin datos personales). */
class DropsSinClienteCommand extends Command
{
    protected $signature = 'mapared:drops-sin-cliente {--json : salida en JSON}';

    protected $description = '#3106: lista (solo lectura) los drops «dejado» (instalados sin cliente) por zona y caja, con conteo y metros estimados.';

    public function handle(DropDomicilioService $svc): int
    {
        $filas = $svc->reporteDejados();
        if ($this->option('json')) {
            $this->line(json_encode($filas, JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->table(['Zona', 'Caja', 'Drops', 'Metros estimados', 'Sin medida', 'Folios'], array_map(
            fn ($f) => [$f['zona'], $f['caja'], $f['drops'], $f['metros'], $f['sin_medida'], implode(', ', $f['folios'])],
            $filas));
        $this->info('Total: '.array_sum(array_column($filas, 'drops')).' drops · '.array_sum(array_column($filas, 'metros')).' m estimados');

        return self::SUCCESS;
    }
}
