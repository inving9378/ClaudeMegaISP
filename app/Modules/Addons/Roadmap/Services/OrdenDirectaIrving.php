<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;

/**
 * #1413 — «orden directa de Irving»: marca VERIFICABLE (campos propios, no texto) que le quita al
 * item el freno por palabras de la categoría `credenciales` (permisos, roles, …).
 *
 * Única vía de escritura: {@see self::marcar()}. El guardado del modelo rechaza cualquier otro
 * intento (terminal del circuito, auditor, jobs, observers) y los campos no están en `$fillable`.
 * Producción, borrar datos y dinero se siguen frenando igual; la regla de no guardar secretos
 * en items no depende de esta marca.
 *
 * Ajustes de la revisión en sesión (13-nov), para que la marca no pueda ponerla cualquiera:
 * - Solo dentro de una petición web por la ruta configurada de cada vía
 *   (`circuito.orden_directa.rutas`). Desde la consola no hay ruta: una terminal con tinker no marca.
 * - La vía sesión toma el usuario de la sesión web (`auth()->user()`), nunca uno pasado como
 *   parámetro, y exige su `login_user` en `circuito.orden_directa.logins` (en el .env; vacío =
 *   nadie) además de `circuito.decidir`. Se sella con el login real de quien marcó.
 * - La vía api-externa la llama solo el controlador que ya validó el token de escritura.
 * Esto frena accidentes y usos por fuera del camino; código que corre dentro de la aplicación
 * con intención de saltarlo siempre podría, por eso cada marca queda además en activity_log.
 */
class OrdenDirectaIrving
{
    public const VIA_API_EXTERNA = 'api-externa';
    public const VIA_SESION      = 'sesion';

    /** Categorías de frontera que la marca SÍ levanta. */
    public const CATEGORIAS_LEVANTADAS = ['credenciales'];

    private static bool $abierto = false;

    /** ¿Estamos dentro de la vía autorizada? (lo consulta el guard del modelo). */
    public static function escribiendo(): bool
    {
        return self::$abierto;
    }

    /**
     * @param string $via VIA_SESION (Irving en la Torre) o VIA_API_EXTERNA (Cowork con el token de escritura).
     * @throws \DomainException si la vía, la ruta o el usuario no están autorizados.
     */
    public function marcar(RoadmapItem $item, string $via): RoadmapItem
    {
        $rutas = (array) config('circuito.orden_directa.rutas', []);
        if (! isset($rutas[$via])) {
            throw new \DomainException("Orden directa de Irving: vía «{$via}» no autorizada.");
        }

        $ruta = app()->bound('request') ? request()->route()?->getName() : null;
        if ($ruta === null || $ruta !== $rutas[$via]) {
            throw new \DomainException("Orden directa de Irving: solo se marca desde la ruta «{$rutas[$via]}», no desde la consola ni desde otra pantalla.");
        }

        if ($via === self::VIA_SESION) {
            $usuario = auth()->user();
            $login   = (string) ($usuario->login_user ?? '');
            $logins  = (array) config('circuito.orden_directa.logins', []);
            if (! $usuario || ! $usuario->can('circuito.decidir') || $login === '' || ! in_array($login, $logins, true)) {
                throw new \DomainException('Orden directa de Irving: tu cuenta no está autorizada para marcarla.');
            }
            $por = 'irving:' . $login;
        } else {
            $por = 'irving:api-externa';
        }

        self::$abierto = true;
        try {
            $item->orden_directa_irving_at = now();
            $item->orden_directa_por       = $por;
            $item->save();
        } finally {
            self::$abierto = false;
        }

        try {
            activity('circuito')->performedOn($item)
                ->withProperties(['via' => $via, 'por' => $por, 'ruta' => $ruta])
                ->log('orden_directa_irving');
        } catch (\Throwable) {
            // la bitácora de actividad no puede tumbar la marca; queda además en el log del item.
        }

        return $item;
    }

    /** ¿La marca del item es legítima? Solo confía en los campos propios. */
    public static function vigente(RoadmapItem $item): bool
    {
        return $item->orden_directa_irving_at !== null
            && str_starts_with((string) $item->orden_directa_por, 'irving:');
    }
}
