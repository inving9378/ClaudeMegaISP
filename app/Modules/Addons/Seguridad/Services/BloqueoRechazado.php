<?php

namespace App\Modules\Addons\Seguridad\Services;

/** Un bloqueo que no se hace (IP protegida, red demasiado grande, mal escrita…); el mensaje es para la pantalla. */
class BloqueoRechazado extends \RuntimeException
{
}
