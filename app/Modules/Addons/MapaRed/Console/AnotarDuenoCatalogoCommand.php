<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\AnotarDuenoCatalogoService;
use App\Modules\Addons\MapaRed\Services\RespaldoNomenclaturaService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;

/** #2392 — anota el dueño en el catálogo de quienes ya están unidos al puerto correcto. Simulación por defecto; solo dev. */
class AnotarDuenoCatalogoCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:anotar-dueno-catalogo
        {--aplicar : escribe (en producción exige el candado #2461) y deja registro revertible en mapared_ligado_registro}
        {--excluir= : clients.id a dejar fuera, separados por coma}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}
        {--respaldo-dir= : carpeta del respaldo previo (fuera del repo)}';

    protected $description = '#2392: anota el dueño en nomenclatures para los ya unidos correctamente; no toca el mapa (simulación por defecto).';

    public function tablasQueEscribe(): array
    {
        return ['nomenclatures', 'mapared_ligado_registro'];
    }

    public function handle(AnotarDuenoCatalogoService $svc, RespaldoNomenclaturaService $respaldo): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $excluir = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('excluir')))));
        $cand = array_filter($svc->candidatos(), fn ($c) => ! in_array($c['client_id'], $excluir, true));

        $this->line('Modo: '.($aplicar ? 'APLICAR' : 'SIMULACIÓN (no escribe)').' · por anotar: '.count($cand));
        foreach ($cand as $c) {
            $this->line("  fila {$c['fila']} · cliente {$c['client_id']} · caja {$c['caja']} · puerto {$c['puerto']}");
        }
        if (! $aplicar) {
            $this->line('Nada escrito. Para aplicar: --aplicar (con respaldo previo; en producción, el candado #2461).');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $resp = $respaldo->respaldar((string) ($this->option('respaldo-dir') ?: $respaldo->dirPorDefecto()));
        if (! $resp['ok']) {
            $this->error($resp['error'].' No se escribió nada.');

            return self::FAILURE;
        }
        $this->info('Respaldo previo: '.$resp['archivo']);
        $r = $svc->aplicar($cand);
        $this->info("Anotados: {$r['anotados']} · lote: {$r['lote']} (revertir: php artisan mapared:ligar-clientes-revertir {$r['lote']})");
        $this->bitacoraCandado(['lote' => $r['lote'], 'filas_tocadas' => $r['anotados'], 'reversa' => "php artisan mapared:ligar-clientes-revertir {$r['lote']}"]);

        return self::SUCCESS;
    }
}
