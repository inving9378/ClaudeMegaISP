<?php

namespace App\Console\Commands\Concerns;

use App\Services\MigrationGuardService;

/**
 * Item #2553 — `migrate`, `migrate:rollback`, `migrate:refresh`, `migrate:reset` y `migrate:fresh`
 * se niegan en el entorno `testing` si la base resuelta no termina en `_test`.
 *
 * En los slots del circuito la terminal hereda las DB_* del `.env` principal y ganan sobre
 * `.env.testing` (Dotenv inmutable): `--env=testing` caía en la base de dev. La regla vive en
 * MigrationGuardService::bloqueoEntornoDePruebas(); aquí solo se aplica.
 *
 * (No se usa el evento CommandStarting: Laravel no lo dispara cuando el entorno es `testing`.)
 */
trait NiegaBaseDeDevEnPruebas
{
    /** Código de salida 1 si se niega; null si puede seguir. */
    protected function negadoEnEntornoDePruebas(): ?int
    {
        $conexion = $this->option('database') ?: config('database.default');
        $motivo = MigrationGuardService::bloqueoEntornoDePruebas(
            (string) $this->getName(),
            (string) $this->laravel->environment(),
            config("database.connections.{$conexion}.driver"),
            config("database.connections.{$conexion}.database")
        );

        if ($motivo === null) {
            return null;
        }

        $this->components->error($motivo);

        return 1;
    }
}
