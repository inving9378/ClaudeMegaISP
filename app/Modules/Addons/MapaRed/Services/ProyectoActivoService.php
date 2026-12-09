<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2534 (opción A de #2531) — proyecto activo del usuario en el mapa de red y destino de lo que dibuja.
 *
 * Una carpeta de mapared_proyects aparece en los dos árboles (claves `project-N` y `network-N`), así que
 * cualquiera de las dos copias, o el id solo, se resuelve a la misma carpeta. Un proyecto activo que ya
 * no existe se trata como vacío.
 */
class ProyectoActivoService
{
    public const TABLA = 'mapared_usuario_preferencias';

    public const MENSAJE_SIN_PROYECTO = 'Elige en qué proyecto dibujar: selecciona una carpeta del árbol o fija tu proyecto activo.';

    public const MENSAJE_INVALIDO = 'La carpeta elegida no existe. Elige otro proyecto para dibujar.';

    /** Id de la carpeta (int, «123», «project-123» o «network-123») si existe; null si no. */
    public function resolverCarpeta(mixed $valor): ?int
    {
        if (is_string($valor) && preg_match('/^(?:project|network)-(\d+)$/', trim($valor), $m)) {
            $valor = $m[1];
        }
        if (! is_int($valor) && ! (is_string($valor) && ctype_digit(trim($valor)))) {
            return null;
        }
        $id = (int) $valor;

        return $id > 0 && DB::table('mapared_proyects')->where('id', $id)->exists() ? $id : null;
    }

    /** Id del proyecto activo del usuario, o null si no tiene o la carpeta ya no existe. */
    public function activo(int $userId): ?int
    {
        $id = DB::table(self::TABLA)->where('user_id', $userId)->value('proyecto_activo_id');

        return $id === null ? null : $this->resolverCarpeta((int) $id);
    }

    /** Guarda (o limpia con null) el proyecto activo del usuario. Devuelve el id guardado. */
    public function fijar(int $userId, mixed $valor): ?int
    {
        $id = null;
        if ($valor !== null && $valor !== '') {
            $id = $this->resolverCarpeta($valor);
            if ($id === null) {
                throw ValidationException::withMessages(['proyecto_id' => self::MENSAJE_INVALIDO]);
            }
        }
        $now = now();
        $existe = DB::table(self::TABLA)->where('user_id', $userId)->exists();
        if ($existe) {
            DB::table(self::TABLA)->where('user_id', $userId)->update(['proyecto_activo_id' => $id, 'updated_at' => $now]);
        } else {
            DB::table(self::TABLA)->insert([
                'user_id' => $userId, 'proyecto_activo_id' => $id, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return $id;
    }

    /**
     * Carpeta donde nace un elemento nuevo: la que venga (validada) o, si viene vacía, el proyecto
     * activo del usuario. 422 con mensaje accionable si no hay ninguna o la que viene no existe.
     */
    public function destinoParaAlta(?int $userId, mixed $valor): int
    {
        if ($valor !== null && $valor !== '') {
            $id = $this->resolverCarpeta($valor);
            if ($id === null) {
                throw ValidationException::withMessages(['project_id' => self::MENSAJE_INVALIDO]);
            }

            return $id;
        }
        $id = $userId ? $this->activo($userId) : null;
        if ($id === null) {
            throw ValidationException::withMessages(['project_id' => self::MENSAJE_SIN_PROYECTO]);
        }

        return $id;
    }

    /** Lo que ve la pantalla: id y nombre del proyecto activo (o null). */
    public function describir(int $userId): ?array
    {
        $id = $this->activo($userId);
        if ($id === null) {
            return null;
        }
        $p = DB::table('mapared_proyects')->where('id', $id)->first(['id', 'name', 'parent_id']);

        return ['id' => (int) $p->id, 'name' => $p->name, 'parent_id' => $p->parent_id === null ? null : (int) $p->parent_id];
    }
}
