<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\LigadoClientesLotesService;
use App\Modules\Addons\MapaRed\Services\RespaldoNomenclaturaService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;

/** #2390 — liga por lotes a los clientes con asignación limpia. Simulación por defecto; escribe solo con --aplicar (solo dev). */
class LigarClientesLotesCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:ligar-clientes-lotes
        {--aplicar : escribe (en producción exige el candado #2461) y deja registro en mapared_ligado_registro}
        {--lote-tamano=10 : clientes por lote (tope 50)}
        {--lote-numero=1 : número de lote, desde 1}
        {--excluir= : clients.id a dejar fuera, separados por coma}
        {--poner-en-caja : al aplicar, crea el equipo de cliente en la bandeja de la caja si falta (#2399)}
        {--incluir-bloqueados : incluye clientes Bloqueados}
        {--incluir-inactivos : incluye clientes Inactivos}
        {--sin-tope : permite un lote mayor a 50}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}
        {--respaldo-dir= : carpeta del respaldo previo (fuera del repo; defecto config mapared.nomenclatura_respaldo_dir)}';

    protected $description = '#2390: une por lotes a los clientes con asignación limpia con su puerto de caja (simulación por defecto).';

    public function tablasQueEscribe(): array
    {
        return ['mapared_devices', 'mapared_devices_ports', 'mapared_devices_ports_connections', 'nomenclatures', 'mapared_ligado_registro'];
    }

    public function handle(LigadoClientesLotesService $svc, RespaldoNomenclaturaService $respaldo): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $excluir = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('excluir')))));
        $sel = $svc->seleccionar($svc->limpios(), (int) $this->option('lote-tamano'), (int) $this->option('lote-numero'), $excluir,
            (bool) $this->option('incluir-bloqueados'), (bool) $this->option('incluir-inactivos'), (bool) $this->option('sin-tope'));

        $this->line('Modo: '.($aplicar ? 'APLICAR' : 'SIMULACIÓN (no escribe)'));
        $this->line("Elegibles: {$sel['total']} · lote de {$sel['tamano']} · lotes: {$sel['lotes']} · en este lote: ".count($sel['lote']));
        foreach ($sel['lote'] as $c) {
            $this->line("  fila {$c['fila']} · cliente {$c['client_id']} · caja {$c['caja']} · puerto {$c['puerto']} · {$c['estado']}".($c['dueno'] ? ' · anota dueño' : '').($c['en_caja'] ? '' : ($this->option('poner-en-caja') ? ' · lo pone en la caja' : ' · sin equipo en la caja (se omitirá)')));
        }
        if (! $aplicar) {
            $this->line('Nada escrito. Para aplicar: --aplicar (con respaldo previo; en producción, el candado #2461).');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $dir = (string) ($this->option('respaldo-dir') ?: $respaldo->dirPorDefecto());
        $resp = $respaldo->respaldar($dir);
        if (! $resp['ok']) {
            $this->error($resp['error'].' No se escribió nada.');

            return self::FAILURE;
        }
        $this->info('Respaldo previo: '.$resp['archivo']);
        $r = $svc->aplicar($sel['lote'], (bool) $this->option('poner-en-caja'));
        $this->info("Unidos: {$r['unidos']} · puestos en caja: {$r['puestos']} · lote de registro: {$r['lote']} (revertir: php artisan mapared:ligar-clientes-revertir {$r['lote']})");
        // Reporte con ids, junto al respaldo (fuera del repo).
        @file_put_contents($dir.'/reporte-'.$r['lote'].'.json', json_encode(['generado' => date('c'), 'respaldo' => $resp['archivo'],
            'lote' => $r['lote'], 'unidos' => $r['unidos'], 'omitidos' => $r['omitidos'],
            'filas' => array_map(fn ($c) => ['fila' => $c['fila'], 'client_id' => $c['client_id'], 'caja' => $c['caja'], 'puerto' => $c['puerto']], $sel['lote'])], JSON_PRETTY_PRINT));
        foreach ($r['omitidos'] as $fila => $motivo) {
            $this->line("  omitida fila {$fila}: {$motivo}");
        }

        $rc = self::SUCCESS;
        $v = LigadoClientesLotesService::veredictoOmitidos(count($sel['lote']), count($r['omitidos']));
        $integridad = $svc->integridadLote($r['lote'], $sel['lote']);
        $reversa = "php artisan mapared:ligar-clientes-revertir {$r['lote']}";
        if (! $v['pasa']) {
            $this->error("PARAR: {$v['pct']} % del lote quedó omitido (umbral 5 %). No sigas con el siguiente lote hasta revisar.");
            $rc = self::FAILURE;
        }
        if ($integridad) {
            $this->error('REVERTIR el lote (no se revierte solo). Comando exacto: '.$reversa);
            foreach ($integridad as $m) {
                $this->line('  · '.$m);
            }
            $rc = self::FAILURE;
        }
        $this->bitacoraCandado(['lote' => $r['lote'], 'filas_tocadas' => $r['unidos'] + $r['puestos'], 'omitidos' => count($r['omitidos']),
            'omitidos_pct' => $v['pct'], 'integridad' => $integridad, 'reversa' => $reversa]);

        return $rc;
    }
}
