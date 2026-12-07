<?php

namespace App\Modules\Addons\Talento\Support;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\MapaCampoService;

/**
 * Qué puede hacer una persona en la app de campo (21-nov-2026, pedido de Irving). Cada cosa la da su puesto, como
 * hasta ahora, o el permiso talento.app.* de su rol (Administración → Roles y permisos → «App de campo»). El
 * permiso solo suma: no le quita nada a quien ya lo tenía por su puesto.
 */
final class PermisosApp
{
    public const ORDENES = 'talento.app.ordenes';
    public const MAPA = 'talento.app.mapa';
    public const PROSPECTOS = 'talento.app.prospectos';

    /** 3-dic-2026: subir evidencias desde la galería del teléfono (la foto queda marcada «de galería»). */
    public const GALERIA = 'talento.app.galeria';

    /** Alta de prospectos del CRM: el mismo permiso que pide la pantalla «Crear prospecto». */
    public const CRM_ALTA = 'crm_add_crm';

    public const ROL_VENDEDOR = 'Vendedor';

    /** @return array{ordenes: bool, mapa: bool, prospectos: bool, galeria: bool} */
    public static function de(?User $user, ?TalentoColaborador $colaborador): array
    {
        if (! $user) {
            return ['ordenes' => false, 'mapa' => false, 'prospectos' => false, 'galeria' => false];
        }
        $actor = Actor::for($user);

        return [
            // Trabajar sus órdenes: pestaña Órdenes, las órdenes en «Hoy» y las secciones de campo.
            'ordenes'    => $actor->esTecnico() || $user->can(self::ORDENES),
            'mapa'       => app(MapaCampoService::class)->veMapa($user, $colaborador),
            'prospectos' => self::prospecta($user),
            'galeria'    => self::galeria($user, $colaborador),
        ];
    }

    /**
     * Subir evidencias desde la galería (pedido del jefe de planta externa, 3-dic-2026): el jefe de un área (su
     * supervisor en Talento) o quien tenga el permiso talento.app.galeria. Los demás, solo con la cámara de la app.
     */
    public static function galeria(User $user, ?TalentoColaborador $colaborador = null): bool
    {
        // 4-dic-2026 se quitó a todos; 7-dic-2026 (jefe de planta externa, decisión de David) vuelve la regla del 3-dic.
        if ($user->can(self::GALERIA)) {
            return true;
        }
        $colaboradorId = $colaborador?->id ?? TalentoColaborador::where('user_id', $user->id)->value('id');

        return $colaboradorId !== null
            && \App\Modules\Addons\Talento\Models\TalentoArea::activas()->where('supervisor_colaborador_id', $colaboradorId)->exists();
    }

    /** Quien tiene el rol Vendedor (aunque su puesto principal sea otro, p. ej. Mostrador) o el permiso de la app. */
    public static function prospecta(User $user): bool
    {
        return ($user->hasRole(self::ROL_VENDEDOR) || $user->can(self::PROSPECTOS)) && $user->can(self::CRM_ALTA);
    }
}
