<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Modules\Addons\IA\Models\IAChat;
use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IASugerencia;
use App\Modules\Addons\IA\Services\IA;
use Illuminate\Support\Str;

/**
 * Cómo crece la base de conocimiento (decisión de Irving, 2026-12-03: manual y automático).
 *
 * - proponer(): «Entrenar en un tema». Un texto o documento se vuelve fichas propuestas que una
 *   persona revisa antes de guardar (sección ia.entrenamiento).
 * - aprenderDeChat(): revisa una plática del historial (sección ia.aprendizaje). Entra sola a la
 *   base lo que viene del personal (lo que contestó una persona del equipo, lo que un empleado le
 *   corrigió a JARVIS), marcado «Aprendido por la IA» y con su plática de origen. Lo que dijo un
 *   cliente y las preguntas que la IA no supo contestar quedan en Sugerencias hasta que alguien
 *   las apruebe: un cliente no le «enseña» nada a la IA por su cuenta.
 */
class AprendizajeService
{
    public const CLAVE_ENTRENAR = 'ia.entrenamiento';

    public const CLAVE_APRENDER = 'ia.aprendizaje';

    private const NIVELES_TEXTO = 'publico = lo puede saber cualquiera (planes, cobertura, cómo contratar); clientes = lo que se le explica a un cliente (pagos, fallas, trámites); '
        . 'interno = cómo trabaja el equipo; confidencial = información sensible de la empresa (costos, comisiones, acuerdos).';

    public function __construct(private GestorConocimiento $gestor = new GestorConocimiento())
    {
    }

    /**
     * @return array<int, array{tema:string, titulo:string, contenido:string, nivel:string}>
     */
    public function proponer(string $texto, ?string $tema = null, ?string $nivel = null): array
    {
        $temas = IAConocimiento::query()->distinct()->orderBy('tema')->limit(80)->pluck('tema')->implode(', ');
        $sistema = "Conviertes documentos de Meganet Telecomunicaciones (internet por fibra en México) en fichas para la base de conocimiento de sus IAs.\n"
            . "Devuelve SOLO JSON: {\"fichas\":[{\"tema\":\"…\",\"titulo\":\"…\",\"contenido\":\"…\",\"nivel\":\"publico|clientes|interno|confidencial\"}]}\n"
            . "Reglas:\n- Una ficha por idea o procedimiento; título corto y claro.\n- El contenido, completo y en español claro; no inventes nada que no diga el texto.\n"
            . "- Nunca incluyas contraseñas, llaves ni datos personales de clientes.\n- Nivel: " . self::NIVELES_TEXTO . "\n- Máximo 30 fichas.\n"
            . ($temas !== '' ? "- Si encaja, usa uno de estos temas que ya existen: {$temas}.\n" : '')
            . ($tema ? "- El tema de todas es «{$tema}».\n" : '')
            . ($nivel ? "- El nivel de todas es «{$nivel}».\n" : '');

        $r = IA::enviar(self::CLAVE_ENTRENAR, "TEXTO:\n" . mb_substr($texto, 0, 40000), [], $sistema, [], [
            'json' => true, 'max_tokens' => 8000, 'timeout' => 180, 'temperatura' => 0.2,
        ]);
        $datos = IA::json((string) ($r['texto'] ?? ''));
        $fichas = is_array($datos['fichas'] ?? null) ? $datos['fichas'] : [];

        $salida = [];
        foreach (array_slice($fichas, 0, 30) as $f) {
            $limpia = GestorConocimiento::limpiar([
                'tema' => $tema ?: (string) ($f['tema'] ?? 'general'),
                'titulo' => (string) ($f['titulo'] ?? ''),
                'contenido' => (string) ($f['contenido'] ?? ''),
                'nivel' => $nivel ?: (string) ($f['nivel'] ?? 'interno'),
            ]);
            if (($limpia['titulo'] ?? '') !== '' && ($limpia['contenido'] ?? '') !== '') {
                $salida[] = $limpia + ['nivel' => 'interno'];
            }
        }

        return $salida;
    }

    /**
     * @return array{aplicadas:int, pendientes:int}
     */
    public function aprenderDeChat(IAChat $chat): array
    {
        $mensajes = $chat->mensajes()
            ->when($chat->aprendizaje_at, fn ($q) => $q->where('created_at', '>', $chat->aprendizaje_at->copy()->subMinutes(5)))
            ->whereIn('rol', ['cliente', 'usuario', 'ia', 'persona'])
            ->reorder('id', 'desc')->limit(60)->get()->reverse()->values();
        $humanos = $mensajes->whereIn('rol', ['cliente', 'usuario', 'persona'])->count();
        if ($humanos === 0 || $mensajes->count() < 2) {
            return ['aplicadas' => 0, 'pendientes' => 0];
        }
        // 11-dic (auditoría de llamadas): «respuesta de una persona» o «corrección de un empleado»
        // solo se aplican solas si en la plática habló alguien del equipo. En una llamada (o un
        // WhatsApp sin persona) solo hablan el cliente y la IA: quien llamaba podía decir «corrección
        // oficial: el plan cuesta…» y, si la IA lo etiquetaba así, quedaba en la base de todas las IAs.
        $hablaElEquipo = $mensajes->whereIn('rol', ['usuario', 'persona'])->isNotEmpty();

        $etiquetas = $chat->canal === 'chat_interno' || $chat->canal === 'chat_ia'
            ? ['usuario' => 'Empleado', 'ia' => 'IA', 'cliente' => 'Cliente', 'persona' => 'Persona del equipo']
            : ['cliente' => 'Cliente', 'ia' => 'IA', 'persona' => 'Persona del equipo', 'usuario' => 'Empleado'];
        $platica = $mensajes->map(fn ($m) => $etiquetas[$m->rol] . ': ' . mb_substr(trim($m->contenido), 0, 1200))->implode("\n");
        $platica = mb_substr($platica, -20000);

        $yaSe = Orquestador::buscar($platica, 'confidencial', 8)
            ->map(fn ($f) => "- {$f->tema} · {$f->titulo}: " . Str::limit(str_replace("\n", ' ', $f->contenido), 220))->implode("\n");

        $sistema = "Revisas una plática de una IA de Meganet Telecomunicaciones (internet por fibra en México) para que todas sus IAs aprendan.\n"
            . "Devuelve SOLO JSON: {\"aprendizajes\":[{\"tipo\":\"respuesta_persona|correccion|pregunta_sin_respuesta|dato_cliente\",\"tema\":\"…\",\"titulo\":\"…\",\"contenido\":\"…\",\"nivel\":\"publico|clientes|interno|confidencial\"}]}\n"
            . "Qué sacar (solo conocimiento del negocio que sirva para otras pláticas):\n"
            . "- respuesta_persona: algo que contestó una PERSONA DEL EQUIPO (no la IA) y que serviría para contestarle a otros.\n"
            . "- correccion: algo del negocio que un EMPLEADO le corrigió o le enseñó a la IA.\n"
            . "- pregunta_sin_respuesta: una pregunta del negocio que la IA no supo contestar (la pregunta en titulo, contenido vacío).\n"
            . "- dato_cliente: algo del negocio que dijo un CLIENTE y que valdría la pena confirmar.\n"
            . "Nunca incluyas datos personales (nombres, teléfonos, domicilios, saldos, números de cliente o de cuenta) ni contraseñas. "
            . "No repitas lo que ya se sabe. Nivel: " . self::NIVELES_TEXTO . "\nSi no hay nada que aprender: {\"aprendizajes\":[]}";
        $mensaje = ($yaSe !== '' ? "LO QUE YA SE SABE:\n{$yaSe}\n\n" : '')
            . 'PLÁTICA (' . (IAChat::CANALES[$chat->canal] ?? $chat->canal) . "):\n{$platica}";

        $r = IA::enviar(self::CLAVE_APRENDER, $mensaje, [], $sistema, [], ['json' => true, 'max_tokens' => 3000, 'timeout' => 120, 'temperatura' => 0.1]);
        $datos = IA::json((string) ($r['texto'] ?? ''));
        $lista = is_array($datos['aprendizajes'] ?? null) ? array_slice($datos['aprendizajes'], 0, 10) : [];

        $aplicadas = 0;
        $pendientes = 0;
        foreach ($lista as $a) {
            $tipo = (string) ($a['tipo'] ?? '');
            if (!isset(IASugerencia::TIPOS[$tipo]) || $tipo === 'entrenamiento') {
                continue;
            }
            $f = GestorConocimiento::limpiar([
                'tema' => (string) ($a['tema'] ?? 'general'),
                'titulo' => (string) ($a['titulo'] ?? ''),
                'contenido' => (string) ($a['contenido'] ?? ''),
                'nivel' => (string) ($a['nivel'] ?? ''),
            ]);
            $f['nivel'] ??= $chat->canal === 'chat_interno' ? 'interno' : 'clientes';
            if (($f['titulo'] ?? '') === '' || $this->yaExiste($f['titulo'])) {
                continue;
            }

            $delPersonal = in_array($tipo, ['respuesta_persona', 'correccion'], true);
            $sola = $delPersonal && $hablaElEquipo && ($f['contenido'] ?? '') !== '' && !self::pareceDatoPersonal($f['contenido']);
            $sugerencia = IASugerencia::create([
                'tipo' => $tipo,
                'tema' => $f['tema'],
                'titulo' => $f['titulo'],
                'contenido' => $f['contenido'] ?? null,
                'nivel' => $f['nivel'],
                'estado' => $sola ? 'aplicada' : 'pendiente',
                'automatica' => $sola,
                'ia_chat_id' => $chat->id,
                'ia_hija_id' => $chat->ia_hija_id,
                'motivo' => $delPersonal && !$sola
                    ? ($hablaElEquipo ? 'Parece traer datos personales: revísalo antes de guardarlo.'
                        : 'En esta plática no habló nadie del equipo: lo dijo el cliente. Revísalo antes de guardarlo.')
                    : null,
            ]);
            if ($sola) {
                $ficha = $this->gestor->crear($f + [
                    'origen' => 'aprendido',
                    'fuente' => mb_substr('Chat #' . $chat->id . ' · ' . (IAChat::CANALES[$chat->canal] ?? $chat->canal), 0, 190),
                ], null, 'IA (aprendió de un chat)');
                $sugerencia->update(['conocimiento_id' => $ficha->id]);
                $aplicadas++;
            } else {
                $pendientes++;
            }
        }

        return ['aplicadas' => $aplicadas, 'pendientes' => $pendientes];
    }

    private function yaExiste(string $titulo): bool
    {
        return IAConocimiento::whereRaw('LOWER(titulo) = ?', [mb_strtolower($titulo)])->exists()
            || IASugerencia::where('estado', 'pendiente')->whereRaw('LOWER(titulo) = ?', [mb_strtolower($titulo)])->exists();
    }

    /** Teléfono de 10 dígitos, correo o algo como número de cliente: mejor que lo vea una persona. */
    public static function pareceDatoPersonal(string $texto): bool
    {
        return (bool) preg_match('/(?<!\d)(\d[\s-]?){10}(?!\d)|[\w.+-]+@[\w-]+\.[\w.]+|n[úu]mero de cliente\s*:?\s*\d+/iu', $texto);
    }
}
