<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\Control\DescubridorComponentes;
use Illuminate\Console\Command;

/** #2199 — descubre el inventario de Control de desarrollo. Simulación por defecto. */
class ControlDescubrirCommand extends Command
{
    protected $signature = 'roadmap:control-descubrir
        {--aplicar : Escribe en la base (sin esta opción solo muestra lo que haría)}';

    protected $description = 'Descubre componentes (manifiestos, module_registry y áreas externas) para Control de desarrollo (simulación por defecto).';

    public function handle(DescubridorComponentes $descubridor): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $plan = $descubridor->planear();

        foreach ($plan['avisos'] as $aviso) {
            $this->warn($aviso);
        }
        $filas = [];
        foreach ($plan['nuevos'] as $n) {
            $filas[] = ['nuevo (candidato)', $n['clave'], $n['tipo']];
        }
        foreach ($plan['cambios'] as $c) {
            $filas[] = ['actualiza', $c['clave'], implode(', ', array_keys($c['cambios']))];
        }
        foreach (['desaparecidos' => 'desaparece', 'reaparecidos' => 'reaparece'] as $lista => $texto) {
            foreach ($plan[$lista] as $f) {
                $filas[] = [$texto, $f['clave'], ''];
            }
        }
        if ($filas) {
            $this->table(['acción', 'componente', 'detalle'], $filas);
        }

        if ($aplicar) {
            $descubridor->aplicar($plan);
        }

        $this->line(sprintf(
            '%sEn las fuentes: %d · nuevos: %d · actualizados: %d · desaparecidos: %d · reaparecidos: %d · vínculos sugeridos nuevos: %d',
            $aplicar ? '' : '[simulación] ',
            $plan['descubiertos'], count($plan['nuevos']), count($plan['cambios']),
            count($plan['desaparecidos']), count($plan['reaparecidos']), count($plan['vinculos'])
        ));
        if (! $aplicar) {
            $this->line('Nada se escribió. Corre con --aplicar para guardar.');
        }

        return self::SUCCESS;
    }
}
