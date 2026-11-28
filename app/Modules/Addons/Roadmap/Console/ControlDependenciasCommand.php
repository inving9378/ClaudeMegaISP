<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Services\Control\DependenciasComponentes;
use Illuminate\Console\Command;

/** #2205 — sugiere dependencias leyendo el código. Simulación por defecto; todo queda «por confirmar». */
class ControlDependenciasCommand extends Command
{
    protected $signature = 'roadmap:control-dependencias
        {--aplicar : Escribe en la base (sin esta opción solo muestra lo que haría)}';

    protected $description = 'Sugiere dependencias entre componentes de Control de desarrollo por análisis estático (simulación por defecto).';

    public function handle(DependenciasComponentes $dependencias): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $plan = $dependencias->planearSugerencias();

        if ($plan['nuevas']) {
            $claves = DevctlComponent::query()->pluck('clave', 'id');
            $this->table(['componente', 'necesitaría'], array_map(
                fn ($n) => [$claves[$n['component_id']], $claves[$n['depende_de_id']]], $plan['nuevas']
            ));
        }
        if ($aplicar) {
            $dependencias->aplicarSugerencias($plan);
        }

        $this->line(sprintf(
            '%sHalladas en el código: %d · nuevas «por confirmar»: %d · evidencia actualizada: %d',
            $aplicar ? '' : '[simulación] ', $plan['halladas'], count($plan['nuevas']), count($plan['actualizadas'])
        ));
        if (! $aplicar) {
            $this->line('Nada se escribió. Corre con --aplicar para guardar.');
        }

        return self::SUCCESS;
    }
}
