<?php

namespace Tests\Feature\Roadmap;

/**
 * #2562 — las pruebas MergeRunner* usan candados temporales propios en vez de los reales
 * (`/home/meganet/circuito/merge.lock` y `rebuild-post-merge.lock`). Antes fallaban cada vez
 * que una mezcla, una compilación del 80 o el merge-runner del circuito tenía tomado el candado.
 * Llamar a usarCandadosMergeTemporales() en setUp(), después de parent::setUp().
 *
 * solicitudDePersona(): estas pruebas corren contra un repo git TEMPORAL, pero la «fase 1» de la
 * mezcla automática (#1724) lee el diff con RoadmapCircuitoService en el repo real → la rama de
 * prueba no existe ahí → «No se pudo leer el diff de la rama: fail-closed». Las pruebas mezclan
 * como lo hace el botón de la Torre (persona), que no pasa por la fase 1; la fase 1 tiene sus
 * propias pruebas.
 */
trait CandadosMergeTemporales
{
    protected function solicitudDePersona(): array
    {
        return ['trigger' => 'boton', 'by' => 'irving:prueba'];
    }

    protected function usarCandadosMergeTemporales(): void
    {
        $dir = sys_get_temp_dir() . '/mergerunner-test-' . getmypid() . '-' . bin2hex(random_bytes(4));
        @mkdir($dir, 0775, true);

        config([
            'circuito.merge_lock'   => $dir . '/merge.lock',
            'circuito.rebuild_lock' => $dir . '/rebuild-post-merge.lock',
        ]);

        $this->beforeApplicationDestroyed(function () use ($dir) {
            @unlink($dir . '/merge.lock');
            @unlink($dir . '/rebuild-post-merge.lock');
            @rmdir($dir);
        });
    }
}
