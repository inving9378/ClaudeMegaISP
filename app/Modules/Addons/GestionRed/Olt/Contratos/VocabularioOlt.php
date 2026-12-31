<?php

namespace App\Modules\Addons\GestionRed\Olt\Contratos;

use Illuminate\Database\Eloquent\Builder;

/**
 * Traducción entre los valores guardados en la copia local por un conector y los nombres de
 * MegaISP (App\Modules\Addons\GestionRed\Olt\Estados). La copia conserva los valores del
 * proveedor porque otros módulos ya los leen.
 */
interface VocabularioOlt
{
    public function estado(?string $estado, ?string $estadoAdministrativo): string;

    public function senal(?string $senal): string;

    public function modo(?string $modo): ?string;

    public function activado(?string $valor): bool;

    /** Segundos que lleva encendida la OLT; null si no hay dato. */
    public function tiempoEncendida(?string $valor): ?int;

    /** Temperatura en grados Celsius; null si no hay dato. */
    public function temperatura(?string $valor): ?float;

    /** Restringe la consulta de ONUs a cualquiera de los estados de MegaISP dados. */
    public function filtrarEstados(Builder $consulta, array $estados): void;

    public function filtrarSenales(Builder $consulta, array $senales): void;

    public function filtrarModos(Builder $consulta, array $modos): void;
}
