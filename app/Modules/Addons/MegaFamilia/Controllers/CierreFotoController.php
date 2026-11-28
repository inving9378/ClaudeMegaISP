<?php

namespace App\Modules\Addons\MegaFamilia\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Fotos\FotosPrivadasService;

/**
 * #1732 (F1) — foto y firma de cierre de las órdenes de la app vieja. Antes se servían por /storage sin
 * iniciar sesión; ahora solo por esta ruta, con sesión y el permiso `fotos_cierre_ver`, y cada acceso
 * queda en bitácora. Las ya guardadas en el disco público también pasan por aquí (mismo path).
 */
class CierreFotoController extends Controller
{
    public function ver(FotosPrivadasService $fotos, int $id, string $archivo)
    {
        $this->authorize('fotos_cierre_ver');
        abort_unless(preg_match('/^(foto|firma)_[A-Za-z0-9_]+\.[a-z0-9]{2,5}$/', $archivo), 404);

        return $fotos->responder('cierre-orden', "uploads/task/{$id}/closure/{$archivo}", FotosPrivadasService::DISCO, ['task_id' => $id]);
    }
}
