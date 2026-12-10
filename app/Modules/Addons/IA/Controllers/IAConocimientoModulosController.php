<?php

namespace App\Modules\Addons\IA\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAModulo;
use App\Modules\Addons\IA\Services\Conocimiento\ModulosConocimiento;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Asistente IA → Base de conocimiento → Módulos (corrección de Irving, 10-dic): los módulos del
 * sistema como conocimiento. Cada uno con su nivel, si está incluido, lo que el equipo quiere que
 * la IA sepa de él (notas) y qué hijas lo consultan. Ver ModulosConocimiento.
 */
class IAConocimientoModulosController extends Controller
{
    public function __construct(private ModulosConocimiento $modulos)
    {
    }

    public function lista(): JsonResponse
    {
        $this->modulos->sincronizar();
        $hijas = IAHija::with('secciones')->orderByDesc('de_fabrica')->orderBy('nombre')->get()
            ->filter(fn (IAHija $h) => ModulosConocimiento::conversa($h))
            ->map(fn (IAHija $h) => [
                'id' => $h->id,
                'nombre' => $h->nombre,
                'nivel' => $h->nivel,
                'canal' => $h->canal,
                'activa' => (bool) $h->activa,
                'externa' => in_array($h->canal, ModulosConocimiento::CANALES_EXTERNOS, true),
                'todos' => $this->modulos->acceso($h) === ModulosConocimiento::TODOS,
            ])->values();

        return response()->json(['data' => [
            'modulos' => $this->modulos->paraPantalla(),
            'hijas' => $hijas,
            'niveles' => IAConocimiento::ETIQUETAS_NIVEL,
        ]]);
    }

    public function guardar(Request $request, int $id): JsonResponse
    {
        $modulo = IAModulo::findOrFail($id);
        $v = $request->validate([
            'nivel' => ['required', Rule::in(array_keys(IAConocimiento::NIVELES))],
            'incluido' => ['required', 'boolean'],
            'notas' => ['nullable', 'string', 'max:4000'],
        ]);
        $modulo->fill($v + ['updated_by' => auth()->id()])->save();
        ModulosConocimiento::olvidar();
        Orquestador::olvidar();

        return response()->json([
            'message' => 'Guardado. Las IAs lo toman desde su siguiente mensaje.',
            'data' => collect($this->modulos->paraPantalla())->firstWhere('id', $modulo->id),
        ]);
    }

    /** Qué hijas consultan el módulo. */
    public function hijas(Request $request, int $id): JsonResponse
    {
        $modulo = IAModulo::findOrFail($id);
        $v = $request->validate([
            'hijas' => ['present', 'array'],
            'hijas.*' => ['integer'],
        ]);
        $this->modulos->asignarHijas($modulo, array_map('intval', $v['hijas']));

        return response()->json([
            'message' => 'Listo. Las IAs lo toman desde su siguiente mensaje.',
            'data' => collect($this->modulos->paraPantalla())->firstWhere('id', $modulo->id),
        ]);
    }

    public function vistaPrevia(int $id): JsonResponse
    {
        return response()->json(['data' => $this->modulos->vistaPrevia(IAModulo::findOrFail($id))]);
    }
}
