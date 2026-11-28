<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Console\CadenaLuzAuditarCommand;
use Illuminate\Support\Facades\Storage;

/** Item #1655 — devuelve la última auditoría guardada de la cadena de luz (no la recalcula: es pesada). */
class CadenaLuzAuditoriaController extends Controller
{
    public function show()
    {
        $disco = Storage::disk('local');
        if (! $disco->exists(CadenaLuzAuditarCommand::ARCHIVO)) {
            return response()->json([
                'disponible' => false,
                'message' => 'Aún no se ha corrido la auditoría.',
                'comando' => 'php artisan mapared:cadena-luz-auditar --json',
            ]);
        }

        return response()->json(['disponible' => true] + (json_decode($disco->get(CadenaLuzAuditarCommand::ARCHIVO), true) ?: []));
    }
}
