<?php

namespace App\Services\Asistente\Herramientas;

use App\Models\User;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use App\Services\Asistente\AsistenteService;
use App\Services\Asistente\PermisosAsistente;

/**
 * Busca en la Base de conocimiento de la IA padre (Asistente IA → Base de conocimiento). Solo
 * aparece cuando la hija JARVIS tiene encendido «usar la base de conocimiento». Ve hasta el nivel
 * de la hija; lo confidencial, además, solo con el permiso de ver todo.
 */
class ConsultarConocimiento extends Herramienta
{
    public function nombre(): string
    {
        return 'consultar_conocimiento';
    }

    public function descripcion(): string
    {
        return 'Busca en la base de conocimiento de Meganet (políticas, procesos, preguntas frecuentes, cómo se hace algo). '
            . 'Úsala cuando necesites algo del negocio que no viene en tus instrucciones.';
    }

    public function parametros(): array
    {
        return [
            'type' => 'object',
            'properties' => ['consulta' => ['type' => 'string', 'description' => 'Qué buscas, en palabras normales.']],
            'required' => ['consulta'],
        ];
    }

    public function ejecutar(User $user, array $args): array
    {
        $hija = Orquestador::hija(AsistenteService::CLAVE_IA);
        if (!$hija) {
            return ['error' => 'La base de conocimiento no está disponible.'];
        }
        $nivel = Orquestador::nivelMenor($hija->nivel, PermisosAsistente::puede($user, 'ia-chat-consultar-todo') ? null : 'interno');
        $fichas = Orquestador::buscar((string) ($args['consulta'] ?? ''), $nivel, 6);
        if ($fichas->isEmpty()) {
            return ['resultado' => 'No hay nada en la base de conocimiento sobre eso.'];
        }

        return ['fichas' => $fichas->map(fn ($f) => [
            'tema' => $f->tema,
            'titulo' => $f->titulo,
            'contenido' => mb_substr((string) $f->contenido, 0, 1500),
        ])->values()->all()];
    }
}
