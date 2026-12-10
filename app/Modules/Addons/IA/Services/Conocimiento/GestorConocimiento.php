<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAConocimientoVersion;
use Illuminate\Support\Facades\DB;

/**
 * Altas, cambios, bajas y restauraciones de fichas, siempre con su foto en el historial de
 * versiones. Lo usan la pantalla, la semilla y el aprendizaje: así toda ficha tiene rastro de
 * quién la cambió (persona o «IA») y se puede regresar.
 */
class GestorConocimiento
{
    public const CAMPOS = ['tema', 'titulo', 'contenido', 'palabras', 'nivel', 'siempre', 'activo', 'origen', 'fuente'];

    public function crear(array $datos, ?int $userId = null, ?string $por = null): IAConocimiento
    {
        return DB::transaction(function () use ($datos, $userId, $por) {
            $ficha = IAConocimiento::create(self::limpiar($datos) + [
                'version' => 1,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
            $this->foto($ficha, 'creada', $userId, $por);

            return $ficha;
        });
    }

    public function actualizar(IAConocimiento $ficha, array $datos, ?int $userId = null, ?string $por = null): IAConocimiento
    {
        $datos = self::limpiar($datos);
        $ficha->fill($datos);
        if (!$ficha->isDirty()) {
            return $ficha;
        }

        return DB::transaction(function () use ($ficha, $userId, $por) {
            $ficha->version = $ficha->version + 1;
            $ficha->updated_by = $userId;
            $ficha->save();
            $this->foto($ficha, 'editada', $userId, $por);

            return $ficha;
        });
    }

    public function borrar(IAConocimiento $ficha, ?int $userId = null, ?string $por = null): void
    {
        DB::transaction(function () use ($ficha, $userId, $por) {
            $ficha->version = $ficha->version + 1;
            $ficha->updated_by = $userId;
            $ficha->save();
            $this->foto($ficha, 'borrada', $userId, $por);
            $ficha->delete();
        });
    }

    /** Regresa la ficha a como estaba en una versión anterior (queda como versión nueva). */
    public function restaurar(IAConocimiento $ficha, IAConocimientoVersion $version, ?int $userId = null, ?string $por = null): IAConocimiento
    {
        return DB::transaction(function () use ($ficha, $version, $userId, $por) {
            if ($ficha->trashed()) {
                $ficha->restore();
            }
            $ficha->fill([
                'tema' => $version->tema,
                'titulo' => $version->titulo,
                'contenido' => $version->contenido,
                'nivel' => $version->nivel,
                'activo' => $version->activo,
            ]);
            $ficha->version = $ficha->version + 1;
            $ficha->updated_by = $userId;
            $ficha->save();
            $this->foto($ficha, 'restaurada', $userId, $por);

            return $ficha;
        });
    }

    /** Regresa una ficha borrada con los datos de hoy (queda como versión nueva, «restaurada»). */
    public function revivir(IAConocimiento $ficha, array $datos, ?int $userId = null, ?string $por = null): IAConocimiento
    {
        return DB::transaction(function () use ($ficha, $datos, $userId, $por) {
            $ficha->restore();
            $ficha->fill(self::limpiar($datos));
            $ficha->version = $ficha->version + 1;
            $ficha->updated_by = $userId;
            $ficha->save();
            $this->foto($ficha, 'restaurada', $userId, $por);

            return $ficha;
        });
    }

    private function foto(IAConocimiento $ficha, string $accion, ?int $userId, ?string $por): void
    {
        IAConocimientoVersion::create([
            'conocimiento_id' => $ficha->id,
            'version' => $ficha->version,
            'accion' => $accion,
            'tema' => $ficha->tema,
            'titulo' => $ficha->titulo,
            'contenido' => $ficha->contenido,
            'nivel' => $ficha->nivel,
            'activo' => (bool) $ficha->activo,
            'user_id' => $userId,
            'por' => $por,
        ]);
    }

    /** Solo los campos de la ficha, con tema en minúsculas y textos recortados. */
    public static function limpiar(array $datos): array
    {
        $datos = array_intersect_key($datos, array_flip(self::CAMPOS));
        if (isset($datos['tema'])) {
            $datos['tema'] = mb_substr(mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $datos['tema']))), 0, 80) ?: 'general';
        }
        if (isset($datos['titulo'])) {
            $datos['titulo'] = mb_substr(trim((string) $datos['titulo']), 0, 190);
        }
        if (isset($datos['contenido'])) {
            $datos['contenido'] = trim((string) $datos['contenido']);
        }
        if (array_key_exists('palabras', $datos)) {
            $datos['palabras'] = $datos['palabras'] !== null ? mb_substr(trim((string) $datos['palabras']), 0, 500) : null;
        }
        if (isset($datos['fuente'])) {
            $datos['fuente'] = mb_substr((string) $datos['fuente'], 0, 190);
        }
        if (isset($datos['nivel']) && !isset(IAConocimiento::NIVELES[$datos['nivel']])) {
            unset($datos['nivel']);
        }

        return $datos;
    }
}
