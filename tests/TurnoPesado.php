<?php

namespace Tests;

/**
 * Turno de "trabajo pesado" del modo revisión (#3162, deploy/circuito/modo-revision.sh).
 *
 * Con el modo activo, las corridas de pruebas y las compilaciones comparten un candado y van de una
 * en una. Con el modo apagado no hace nada. Es una cortesía de CPU/disco: si no hay archivo o la
 * espera pasa del tope, la corrida sigue igual.
 */
final class TurnoPesado
{
    /** Mismo tope que npm-build.sh: una vuelta del circuito no puede quedarse esperando sin fin. */
    public const ESPERA_MAXIMA_SEGUNDOS = 600;

    public static function modoActivo(string $runtime): bool
    {
        // El del botón de la Torre (#3170) vive en storage porque la web no escribe en $runtime.
        $web = getenv('MEGAISP_MODO_REVISION_WEB') ?: '/var/www/megaisp/storage/app/circuito/modo-revision';

        return max((int) @file_get_contents("{$runtime}/modo-revision"), (int) @file_get_contents($web)) > time();
    }

    /**
     * @return resource|null El candado tomado (se suelta al cerrarlo o al terminar el proceso), o
     *                       null si no hizo falta o no se consiguió.
     */
    public static function tomar(string $runtime, int $esperaMaxima = self::ESPERA_MAXIMA_SEGUNDOS)
    {
        // Un subproceso de quien ya tiene el turno no lo vuelve a pedir: se esperaría a sí mismo.
        if (getenv('MEGAISP_TURNO_PESADO') || ! self::modoActivo($runtime)) {
            return null;
        }

        $candado = @fopen("{$runtime}/pesado.lock", 'c');
        if ($candado === false) {
            return null;
        }

        $limite = time() + $esperaMaxima;
        $avisado = false;
        while (! flock($candado, LOCK_EX | LOCK_NB)) {
            if (time() >= $limite || ! self::modoActivo($runtime)) {
                fclose($candado);

                return null;
            }
            if (! $avisado) {
                fwrite(STDERR, "\n[pruebas] Modo revisión activo: esperando a que termine otro trabajo pesado…\n");
                $avisado = true;
            }
            sleep(2);
        }

        putenv('MEGAISP_TURNO_PESADO=1');

        return $candado;
    }
}
