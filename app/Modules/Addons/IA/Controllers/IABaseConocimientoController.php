<?php

namespace App\Modules\Addons\IA\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\IA\Models\IAChat;
use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAConocimientoVersion;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAPadre;
use App\Modules\Addons\IA\Models\IASugerencia;
use App\Modules\Addons\IA\Services\Conocimiento\AprendizajeService;
use App\Modules\Addons\IA\Services\Conocimiento\GestorConocimiento;
use App\Modules\Addons\IA\Services\Conocimiento\LectorDocumentos;
use App\Modules\Addons\IA\Services\Conocimiento\ModulosConocimiento;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IANoConfigurada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Asistente IA → Base de conocimiento: la IA padre, las fichas (con versiones), Entrenar y
 * Sugerencias. Las hijas van en IAHijasController.
 */
class IABaseConocimientoController extends Controller
{
    public function __construct(private GestorConocimiento $gestor)
    {
    }

    public function index()
    {
        $this->data['url'] = 'meganet.module.ia';
        $this->data['module'] = 'IA';
        $this->data['notifications'] = $this->userNotification();
        $this->data['puede'] = [
            'editar' => auth()->user()->can('ia_manage_conocimiento'),
            'hijas' => auth()->user()->can('ia_manage_hijas'),
            'chats' => auth()->user()->can('ia_view_chats_ias'),
        ];

        return view('addon-ia::conocimiento', $this->data);
    }

    public function datos(): JsonResponse
    {
        $padre = IAPadre::actual();
        $porNivel = IAConocimiento::query()->select('nivel', DB::raw('COUNT(*) AS total'))->groupBy('nivel')->pluck('total', 'nivel');
        $modulos = app(ModulosConocimiento::class);
        $modulos->sincronizar();
        $modulosPorNivel = $modulos->lista()->where('incluido', true)->countBy('nivel');

        return response()->json(['data' => [
            'padre' => $padre->only(['nombre', 'identidad', 'reglas', 'tono', 'aprendizaje_automatico', 'max_chats_por_hora', 'max_caracteres_conocimiento', 'updated_at']),
            'niveles' => collect(IAConocimiento::ETIQUETAS_NIVEL)->map(fn ($etiqueta, $clave) => [
                'clave' => $clave, 'etiqueta' => $etiqueta, 'fichas' => (int) ($porNivel[$clave] ?? 0),
                'modulos' => (int) ($modulosPorNivel[$clave] ?? 0),
            ])->values(),
            'origenes' => IAConocimiento::ORIGENES,
            'temas' => IAConocimiento::query()->select('tema', DB::raw('COUNT(*) AS total'))->groupBy('tema')->orderBy('tema')->get(),
            'resumen' => [
                'fichas' => IAConocimiento::count(),
                'activas' => IAConocimiento::where('activo', true)->count(),
                'hijas' => IAHija::count(),
                'hijas_con_base' => IAHija::where('usar_conocimiento', true)->count(),
                'sugerencias' => IASugerencia::where('estado', 'pendiente')->count(),
                'aprendidas_7d' => IASugerencia::where('automatica', true)->where('created_at', '>', now()->subDays(7))->count(),
                'chats' => IAChat::count(),
                'modulos' => $modulos->lista()->where('incluido', true)->count(),
            ],
            'puede_entrenar' => IA::configurada(AprendizajeService::CLAVE_ENTRENAR),
            'puede_aprender' => IA::configurada(AprendizajeService::CLAVE_APRENDER),
            'extensiones' => LectorDocumentos::EXTENSIONES,
        ]]);
    }

    public function guardarPadre(Request $request): JsonResponse
    {
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'identidad' => ['nullable', 'string', 'max:5000'],
            'reglas' => ['nullable', 'string', 'max:8000'],
            'tono' => ['nullable', 'string', 'max:2000'],
            'aprendizaje_automatico' => ['required', 'boolean'],
            'max_chats_por_hora' => ['required', 'integer', 'min:1', 'max:200'],
            'max_caracteres_conocimiento' => ['required', 'integer', 'min:1000', 'max:40000'],
        ]);
        $padre = IAPadre::actual();
        $padre->fill($v + ['updated_by' => auth()->id()])->save();

        return response()->json(['message' => 'Guardado. Todas las hijas que usan la base lo toman desde su siguiente mensaje.', 'data' => $padre]);
    }

    public function fichas(Request $request): JsonResponse
    {
        $q = IAConocimiento::query()
            ->when($request->boolean('borradas'), fn ($q) => $q->onlyTrashed())
            ->when($request->filled('tema'), fn ($q) => $q->where('tema', $request->input('tema')))
            ->when($request->filled('nivel'), fn ($q) => $q->where('nivel', $request->input('nivel')))
            ->when($request->filled('origen'), fn ($q) => $q->where('origen', $request->input('origen')))
            ->when($request->filled('activo'), fn ($q) => $q->where('activo', $request->boolean('activo')));

        $buscar = trim((string) $request->input('q', ''));
        if ($buscar !== '') {
            $q->where(function ($w) use ($buscar) {
                $w->where('titulo', 'like', "%{$buscar}%")->orWhere('contenido', 'like', "%{$buscar}%")
                    ->orWhere('palabras', 'like', "%{$buscar}%")->orWhere('tema', 'like', "%{$buscar}%");
            });
        }

        $pagina = $q->orderByDesc('siempre')->orderBy('tema')->orderBy('titulo')->paginate(min(100, max(10, (int) $request->input('por_pagina', 25))));
        $pagina->getCollection()->transform(fn (IAConocimiento $f) => $this->ficha($f));

        return response()->json($pagina);
    }

    public function guardarFicha(Request $request, ?int $id = null): JsonResponse
    {
        $v = $request->validate([
            'tema' => ['required', 'string', 'max:80'],
            'titulo' => ['required', 'string', 'max:190'],
            'contenido' => ['required', 'string', 'max:60000'],
            'palabras' => ['nullable', 'string', 'max:500'],
            'nivel' => ['required', Rule::in(array_keys(IAConocimiento::NIVELES))],
            'siempre' => ['boolean'],
            'activo' => ['boolean'],
        ]);
        $por = auth()->user()->login_user ?? null;

        if ($id) {
            $ficha = IAConocimiento::findOrFail($id);
            // Una ficha que viene de las guías de JARVIS, al editarla a mano ya no la pisa asistente:aprender.
            if ($ficha->origen === 'documentacion') {
                $v['origen'] = 'manual';
            }
            $ficha = $this->gestor->actualizar($ficha, $v, auth()->id(), $por);
            $mensaje = 'Ficha guardada.';
        } else {
            $ficha = $this->gestor->crear($v + ['origen' => 'manual', 'fuente' => 'Agregada a mano'], auth()->id(), $por);
            $mensaje = 'Ficha agregada.';
        }

        return response()->json(['message' => $mensaje, 'data' => $this->ficha($ficha)]);
    }

    public function borrarFicha(int $id): JsonResponse
    {
        $ficha = IAConocimiento::findOrFail($id);
        $this->gestor->borrar($ficha, auth()->id(), auth()->user()->login_user ?? null);

        return response()->json(['message' => "«{$ficha->titulo}» se quitó. Se puede regresar desde su historial."]);
    }

    public function versiones(int $id): JsonResponse
    {
        $ficha = IAConocimiento::withTrashed()->findOrFail($id);
        $versiones = $ficha->versiones()->limit(50)->get()->map(fn (IAConocimientoVersion $v) => [
            'version' => $v->version,
            'accion' => $v->accion,
            'titulo' => $v->titulo,
            'tema' => $v->tema,
            'contenido' => $v->contenido,
            'nivel' => $v->nivel,
            'activo' => $v->activo,
            'por' => $v->por ?: ($v->user_id ? 'Usuario #' . $v->user_id : 'Sistema'),
            'fecha' => optional($v->created_at)->toIso8601String(),
        ]);

        return response()->json(['data' => ['ficha' => $this->ficha($ficha), 'versiones' => $versiones]]);
    }

    public function restaurar(int $id, int $version): JsonResponse
    {
        $ficha = IAConocimiento::withTrashed()->findOrFail($id);
        $foto = $ficha->versiones()->where('version', $version)->firstOrFail();
        $ficha = $this->gestor->restaurar($ficha, $foto, auth()->id(), auth()->user()->login_user ?? null);

        return response()->json(['message' => "Regresó a la versión {$version}.", 'data' => $this->ficha($ficha)]);
    }

    /** Entrenar en un tema: texto pegado o un documento → fichas propuestas (no guarda nada). */
    public function entrenar(Request $request, LectorDocumentos $lector, AprendizajeService $aprendizaje): JsonResponse
    {
        $request->validate([
            'texto' => ['nullable', 'string', 'max:' . LectorDocumentos::MAX_CARACTERES],
            'archivo' => ['nullable', 'file', 'max:20480'],
            'tema' => ['nullable', 'string', 'max:80'],
            'nivel' => ['nullable', Rule::in(array_keys(IAConocimiento::NIVELES))],
        ]);
        try {
            $texto = trim((string) $request->input('texto', ''));
            if ($request->hasFile('archivo')) {
                $archivo = $request->file('archivo');
                $extension = strtolower($archivo->getClientOriginalExtension());
                if (!in_array($extension, LectorDocumentos::EXTENSIONES, true)) {
                    return response()->json(['error' => 'Ese tipo de archivo no lo puedo leer. Usa PDF, Word, Excel o texto.'], 422);
                }
                $texto = trim($texto . "\n\n" . $lector->texto($archivo->getRealPath(), $extension));
            }
            if ($texto === '') {
                return response()->json(['error' => 'Pega un texto o sube un documento.'], 422);
            }
            $propuestas = $aprendizaje->proponer($texto, $request->input('tema') ?: null, $request->input('nivel') ?: null);
        } catch (IANoConfigurada $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'La IA no pudo leer el texto: ' . IA::explicarError($e->getMessage())['etiqueta']], 502);
        }

        if (!$propuestas) {
            return response()->json(['error' => 'La IA no encontró nada que guardar en ese texto.'], 422);
        }

        return response()->json(['data' => ['fichas' => $propuestas]]);
    }

    public function guardarEntrenamiento(Request $request): JsonResponse
    {
        $v = $request->validate([
            'fichas' => ['required', 'array', 'min:1', 'max:50'],
            'fichas.*.tema' => ['required', 'string', 'max:80'],
            'fichas.*.titulo' => ['required', 'string', 'max:190'],
            'fichas.*.contenido' => ['required', 'string', 'max:60000'],
            'fichas.*.nivel' => ['required', Rule::in(array_keys(IAConocimiento::NIVELES))],
            'fuente' => ['nullable', 'string', 'max:150'],
        ]);
        $fuente = trim((string) ($v['fuente'] ?? '')) ?: 'Entrenamiento';
        DB::transaction(function () use ($v, $fuente) {
            foreach ($v['fichas'] as $f) {
                $this->gestor->crear($f + ['origen' => 'entrenamiento', 'fuente' => $fuente], auth()->id(), auth()->user()->login_user ?? null);
            }
        });
        $n = count($v['fichas']);

        return response()->json(['message' => $n === 1 ? 'Se guardó 1 ficha.' : "Se guardaron {$n} fichas."]);
    }

    public function sugerencias(Request $request): JsonResponse
    {
        $estado = $request->input('estado', 'pendiente');
        $q = IASugerencia::with(['chat:id,canal,titulo,contacto_nombre', 'hija:id,nombre'])
            ->when($estado === 'aprendidas', fn ($q) => $q->where('automatica', true), fn ($q) => $q->where('estado', $estado))
            ->orderByDesc('id');
        $pagina = $q->paginate(25);
        $pagina->getCollection()->transform(fn (IASugerencia $s) => [
            'id' => $s->id,
            'tipo' => $s->tipo,
            'tipo_etiqueta' => IASugerencia::TIPOS[$s->tipo] ?? $s->tipo,
            'tema' => $s->tema,
            'titulo' => $s->titulo,
            'contenido' => $s->contenido,
            'nivel' => $s->nivel,
            'estado' => $s->estado,
            'automatica' => $s->automatica,
            'motivo' => $s->motivo,
            'conocimiento_id' => $s->conocimiento_id,
            'ficha_vigente' => $s->conocimiento_id ? IAConocimiento::whereKey($s->conocimiento_id)->exists() : false,
            'chat' => $s->chat ? ['id' => $s->chat->id, 'canal' => IAChat::CANALES[$s->chat->canal] ?? $s->chat->canal, 'titulo' => $s->chat->titulo ?: $s->chat->contacto_nombre] : null,
            'hija' => $s->hija?->nombre,
            'fecha' => $s->created_at?->toIso8601String(),
        ]);

        return response()->json($pagina);
    }

    public function aprobar(Request $request, int $id): JsonResponse
    {
        $s = IASugerencia::where('estado', 'pendiente')->findOrFail($id);
        $v = $request->validate([
            'tema' => ['required', 'string', 'max:80'],
            'titulo' => ['required', 'string', 'max:190'],
            'contenido' => ['required', 'string', 'max:60000'],
            'nivel' => ['required', Rule::in(array_keys(IAConocimiento::NIVELES))],
        ]);
        $ficha = DB::transaction(function () use ($s, $v) {
            $ficha = $this->gestor->crear($v + [
                'origen' => 'aprendido',
                'fuente' => $s->ia_chat_id ? "Chat #{$s->ia_chat_id} (aprobado)" : 'Sugerencia aprobada',
            ], auth()->id(), auth()->user()->login_user ?? null);
            $s->update(['estado' => 'aplicada', 'conocimiento_id' => $ficha->id, 'revisado_por' => auth()->id(), 'revisado_at' => now()]);

            return $ficha;
        });

        return response()->json(['message' => 'Aprobada: ya es parte de la base de conocimiento.', 'data' => $this->ficha($ficha)]);
    }

    public function rechazar(int $id): JsonResponse
    {
        $s = IASugerencia::where('estado', 'pendiente')->findOrFail($id);
        $s->update(['estado' => 'rechazada', 'revisado_por' => auth()->id(), 'revisado_at' => now()]);

        return response()->json(['message' => 'Descartada.']);
    }

    /** Quita de la base algo que la IA aprendió sola. */
    public function deshacer(int $id): JsonResponse
    {
        $s = IASugerencia::where('automatica', true)->findOrFail($id);
        $ficha = $s->conocimiento_id ? IAConocimiento::find($s->conocimiento_id) : null;
        if ($ficha) {
            $this->gestor->borrar($ficha, auth()->id(), auth()->user()->login_user ?? null);
        }
        $s->update(['estado' => 'rechazada', 'revisado_por' => auth()->id(), 'revisado_at' => now()]);

        return response()->json(['message' => 'Se quitó de la base de conocimiento.']);
    }

    private function ficha(IAConocimiento $f): array
    {
        return [
            'id' => $f->id,
            'tema' => $f->tema,
            'titulo' => $f->titulo,
            'contenido' => $f->contenido,
            'palabras' => $f->palabras,
            'nivel' => $f->nivel,
            'siempre' => (bool) $f->siempre,
            'activo' => (bool) $f->activo,
            'origen' => $f->origen,
            'fuente' => $f->fuente,
            'version' => $f->version,
            'borrada' => $f->trashed(),
            'actualizada' => $f->updated_at?->toIso8601String(),
        ];
    }
}
