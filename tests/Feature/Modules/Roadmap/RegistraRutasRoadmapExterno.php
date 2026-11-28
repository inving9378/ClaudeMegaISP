<?php

namespace Tests\Feature\Modules\Roadmap;

/**
 * Las rutas de `api/roadmap-externo` solo se registran en `local`/`dev` (guardrail CIRC-05 PASO 6),
 * así que en `testing` responden 404. Aquí se registran para la prueba sin tocar el guardrail.
 */
trait RegistraRutasRoadmapExterno
{
    private function registrarRutasExternas(): void
    {
        $entorno = $this->app['env'];
        $this->app['env'] = 'local';
        require base_path('app/Modules/Addons/Roadmap/routes.php');
        $this->app['env'] = $entorno;
    }
}
