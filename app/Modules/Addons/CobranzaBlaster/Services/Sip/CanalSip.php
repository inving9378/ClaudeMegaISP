<?php

namespace App\Modules\Addons\CobranzaBlaster\Services\Sip;

/**
 * Por dónde habla el intento de llamada de «Probar conexión» con el proveedor. En la central es
 * UDP (CanalUdp); en las pruebas, un proveedor simulado que contesta lo que se le pide.
 */
interface CanalSip
{
    /** Manda un mensaje SIP completo. */
    public function enviar(string $mensaje): bool;

    /** El siguiente mensaje que llegue, o null si no llega nada en ese tiempo (segundos). */
    public function recibir(float $segundos): ?string;

    /** IP y puerto locales («ip:puerto») con que sale el canal; van en Via, Contact y SDP. */
    public function local(): string;

    public function cerrar(): void;
}
