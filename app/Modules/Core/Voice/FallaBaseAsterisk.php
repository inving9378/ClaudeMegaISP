<?php

namespace App\Modules\Core\Voice;

use Illuminate\Database\QueryException;

/**
 * La base de datos de Asterisk no aceptó un cambio (24-dic).
 *
 * El mensaje de QueryException trae la consulta con sus valores, y al dar de alta una extensión o la línea de
 * Campañas uno de ellos es la contraseña SIP: llegaba al aviso de la pantalla y al log. Aquí solo va el código de
 * MySQL (2002 = no contesta, 1054 = falta una columna…). Sin «previous» a propósito: el log también lo escribe.
 */
final class FallaBaseAsterisk extends \RuntimeException
{
    public static function de(QueryException $e): self
    {
        $codigo = $e->errorInfo[1] ?? $e->getCode();

        return new self("No se pudo escribir en la base de datos de Asterisk (código {$codigo}).");
    }
}
