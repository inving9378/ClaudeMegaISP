<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\FronterasService;
use Illuminate\Console\Command;

/**
 * #4248 (seguimiento de #3135) — verificación MECÁNICA de la frontera dura para el ejecutor.
 *
 * La regla de "respuesta por omisión" deja avanzar a la terminal salvo que la acción caiga en la
 * lista de excepciones (dinero, credenciales, seguridad, permisos, datos de clientes reales,
 * irreversible, producción). Decisión de Irving: esa lista NO la juzga cada terminal; es la
 * oficial de `FronterasService` (la de la Torre) y este comando solo la consulta.
 *
 * Exit 0 = ninguna categoría activa dispara: procede con la opción reversible.
 * Exit 1 = dispara una: detente y consulta a Thomas (`circuito:consultar`). Ante duda, exit 1.
 * Solo lee; no escribe nada.
 */
class FronteraVerificarCommand extends Command
{
    protected $signature = 'circuito:frontera
        {texto* : descripción de la acción/decisión a verificar (rutas, términos, comandos)}';

    protected $description = '#4248 — ¿esta acción cae en la frontera dura? (exit 1 = sí, consulta a Thomas).';

    public function handle(FronterasService $fronteras): int
    {
        $texto = trim(implode(' ', (array) $this->argument('texto')));
        $r = $fronteras->detectar($texto);

        if ($r['categoria'] === null) {
            $this->info('LIBRE: ninguna categoría de frontera dura dispara — procede con la opción reversible.');

            return self::SUCCESS;
        }

        $this->warn(sprintf(
            'FRONTERA [%s] por «%s» (efecto: %s) — detente y consulta a Thomas (circuito:consultar).',
            $r['categoria'], $r['termino'], $r['efecto']
        ));

        return self::FAILURE;
    }
}
