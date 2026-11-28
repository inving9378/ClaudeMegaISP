<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Roadmap\Services\Control\PantallaControl;
use Illuminate\Http\Request;

/** #2200 — base de la API de Control de desarrollo: permiso primero, luego si la instancia la tiene. */
abstract class ControlController extends Controller
{
    protected function exigir(string $permiso): void
    {
        $this->authorize($permiso);
        abort_unless(PantallaControl::habilitada(), 404, 'Control de desarrollo no está habilitado en esta instancia.');
    }

    /** #2207 — aprobar es de una persona con sesión web: un token no basta. */
    protected function exigirPersona(Request $request): void
    {
        abort_unless($request->hasSession() && ! $request->bearerToken(), 403, 'Esta aprobación la hace una persona desde la pantalla.');
    }
}
