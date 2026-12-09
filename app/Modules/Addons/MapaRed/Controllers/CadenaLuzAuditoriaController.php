<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Console\CadenaLuzAuditarCommand;
use App\Modules\Addons\MapaRed\Jobs\CadenaLuzAuditarJob;
use Illuminate\Support\Facades\Storage;

/**
 * Item #1655 — devuelve la última auditoría guardada de la cadena de luz (no la recalcula: es pesada).
 * #2667 — la pantalla ya no pide correr un comando: `correr` la lanza en segundo plano y `show` informa el avance.
 */
class CadenaLuzAuditoriaController extends Controller
{
    public function show()
    {
        $disco = Storage::disk('local');
        $enCurso = ['en_curso' => CadenaLuzAuditarJob::progreso()];
        if (! $disco->exists(CadenaLuzAuditarCommand::ARCHIVO)) {
            return response()->json([
                'disponible' => false,
                'message' => 'Aún no se ha corrido la auditoría.',
            ] + $enCurso);
        }

        return response()->json(['disponible' => true] + $enCurso + (json_decode($disco->get(CadenaLuzAuditarCommand::ARCHIVO), true) ?: []));
    }

    /** Lanza la auditoría en segundo plano (solo lectura del mapa). Una corrida a la vez. */
    public function correr()
    {
        if (! CadenaLuzAuditarJob::iniciar(auth()->id())) {
            return response()->json(['message' => 'La auditoría ya se está corriendo.', 'en_curso' => CadenaLuzAuditarJob::progreso()], 409);
        }

        return response()->json(['message' => 'Auditoría iniciada.', 'en_curso' => CadenaLuzAuditarJob::progreso()], 202);
    }
}
