<?php

namespace App\Modules\Addons\GestionRed\Olt;

/** Nombres de estados de MegaISP. Cada conector traduce los suyos a estos. */
final class Estados
{
    public const EN_LINEA = 'en_linea';
    public const CORTE = 'corte';
    public const SIN_ENERGIA = 'sin_energia';
    public const FUERA_DE_LINEA = 'fuera_de_linea';
    public const DESHABILITADA = 'deshabilitada';
    public const DESCONOCIDO = 'desconocido';

    public const ONU = [
        self::EN_LINEA, self::CORTE, self::SIN_ENERGIA, self::FUERA_DE_LINEA,
        self::DESHABILITADA, self::DESCONOCIDO,
    ];

    public const SENAL_BUENA = 'buena';
    public const SENAL_ADVERTENCIA = 'advertencia';
    public const SENAL_CRITICA = 'critica';
    public const SENAL_SIN_DATO = 'sin_dato';

    public const SENAL = [
        self::SENAL_BUENA, self::SENAL_ADVERTENCIA, self::SENAL_CRITICA, self::SENAL_SIN_DATO,
    ];

    public const MODO_ENRUTADOR = 'enrutador';
    public const MODO_PUENTE = 'puente';

    public const MODO = [self::MODO_ENRUTADOR, self::MODO_PUENTE];
}
