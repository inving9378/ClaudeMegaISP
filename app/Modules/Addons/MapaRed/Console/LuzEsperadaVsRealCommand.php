<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\LuzEsperadaVsRealService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** #1647 (luz F5) — SOLO LECTURA: potencia esperada vs reportada por cliente. Salida: conteos e ids (cliente/ONU), nunca datos personales. */
class LuzEsperadaVsRealCommand extends Command
{
    protected $signature = 'mapared:luz-esperada-vs-real {--olt= : id de la OLT para filtrar} {--limite=200 : máximo de clientes con puerto ligado a evaluar} {--ids=20 : máximo de ids de desvío a listar}';

    protected $description = '#1647: compara (solo lectura) la potencia esperada por el mapa con la reportada por la ONU (última sincronización).';

    public function handle(LuzEsperadaVsRealService $svc): int
    {
        $limite = max(1, (int) $this->option('limite'));
        $ids = max(0, (int) $this->option('ids'));
        $olt = $this->option('olt');
        $olt = $olt !== null && $olt !== '' ? (int) $olt : null;

        $clientes = DB::table('mapared_devices_ports')->whereNotNull('client_id')->where('client_id', '>', 0)
            ->orderBy('client_id')->limit($limite)->distinct()->pluck('client_id')->map(fn ($i) => (int) $i)->all();
        $filas = $svc->evaluar($clientes, $olt);

        $porEstado = ['ok' => 0, 'desvio' => 0, 'sin_dato' => 0];
        $motivos = [];
        $desvios = [];
        foreach ($filas as $f) {
            $porEstado[$f['estado']]++;
            if ($f['motivo']) {
                $motivos[$f['motivo']] = ($motivos[$f['motivo']] ?? 0) + 1;
            }
            if ($f['estado'] === 'desvio') {
                $desvios[] = $f;
            }
        }

        $this->info('== Luz esperada vs reportada (#1647, solo lectura; señal de la última sincronización, no en vivo) — evaluados: '.count($filas).' ==');
        $this->line("ok: {$porEstado['ok']} · desvío: {$porEstado['desvio']} · sin dato: {$porEstado['sin_dato']}");
        foreach ($motivos as $m => $n) {
            $this->line("  sin dato por {$m}: {$n}");
        }
        foreach (array_slice($desvios, 0, $ids) as $f) {
            $this->line("  desvío cliente {$f['cliente_id']} ONU {$f['onu_sn']}: esperada {$f['esperada_dbm']} dBm, real {$f['real_dbm']} dBm, dif {$f['diferencia_db']} dB");
        }

        return self::SUCCESS;
    }
}
