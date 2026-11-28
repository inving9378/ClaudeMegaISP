<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Services\Supervision\AlcanceSupervisionService;
use App\Modules\Addons\Talento\Support\Actor;

/**
 * Qué órdenes de Talento puede ver o tocar un usuario (item #1915, S4.1 de #1867).
 *
 * Se apoya SOLO en AlcanceSupervisionService (S0): roles altos ven todo; el resto, a sí mismo y a su
 * equipo. Si S0 no devuelve a nadie para ese usuario, se conserva lo que ya veía (sus subordinados
 * directos de talento_colaboradores.supervisor_id) para que ningún supervisor pierda alcance.
 */
class AlcanceOrdenesService
{
    public function __construct(private AlcanceSupervisionService $alcance) {}

    /** Ids de talento_colaboradores visibles; null = todos (rol alto). [] = nada. */
    public function colaboradorIdsVisibles(?User $usuario = null): ?array
    {
        $usuario ??= auth()->user();
        if (! $usuario) {
            return [];
        }
        $userIds = $this->alcance->idsVisiblesPara($usuario);
        if ($userIds === null) {
            return null;
        }

        $propio = Actor::for($usuario)->talento();
        $ids = $userIds ? TalentoColaborador::whereIn('user_id', $userIds)->pluck('id')->all() : [];
        if (! $ids && $propio) {
            // S0 vacío: no se le quita lo que ya veía.
            $ids = $propio->subordinados()->pluck('id')->all();
        }
        if ($propio) {
            $ids[] = $propio->id;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function puedeVerColaborador(?int $colaboradorId, ?User $usuario = null): bool
    {
        $ids = $this->colaboradorIdsVisibles($usuario);

        return $ids === null || ($colaboradorId !== null && in_array($colaboradorId, $ids, true));
    }

    /** Ids de usuario equivalentes (para tareas que se asignan por users.id). null = todos. */
    public function userIdsVisibles(?User $usuario = null): ?array
    {
        $ids = $this->colaboradorIdsVisibles($usuario);

        return $ids === null ? null : TalentoColaborador::whereIn('id', $ids)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }
}
