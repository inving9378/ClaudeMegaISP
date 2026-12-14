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

    /** 3-dic-2026: subir evidencias desde la galería del teléfono. Desde el 9-dic ya no da la galería (ver galeria()). */
    public const GALERIA = 'talento.app.galeria';

    /** Alta de prospectos del CRM: el mismo permiso que pide la pantalla «Crear prospecto». */
    public const CRM_ALTA = 'crm_add_crm';

    public const ROL_VENDEDOR = 'Vendedor';

    /** @return array{ordenes: bool, mapa: bool, cobertura: bool, prospectos: bool, galeria: bool, pin_sin_foto: bool} */
    public static function de(?User $user, ?TalentoColaborador $colaborador): array
    {
        if (! $user) {
            return ['ordenes' => false, 'mapa' => false, 'cobertura' => false, 'prospectos' => false, 'galeria' => false, 'pin_sin_foto' => false];
        }
        $actor = Actor::for($user);

        return [
            // Trabajar sus órdenes: pestaña Órdenes, las órdenes en «Hoy» y las secciones de campo.
            'ordenes'    => $actor->esTecnico() || $user->can(self::ORDENES),
            // 12-dic-2026 (app 1.61): «mapa» es el mapa de trabajo de planta externa (pestaña «P. externa»); «cobertura»
            // es el Mapa de red solo para ver (pestaña «Cobertura»), que también tienen los vendedores.
            'mapa'       => app(MapaCampoService::class)->veMapa($user, $colaborador),
            'cobertura'  => app(MapaCampoService::class)->veCobertura($user, $colaborador),
            'prospectos' => self::prospecta($user),
            'galeria'    => self::galeria($user, $colaborador),
            'pin_sin_foto' => self::pinSinFoto($user, $colaborador),
        ];
    }

    /**
     * Subir evidencias desde la galería (pedido del jefe de planta externa, 3-dic-2026): solo el supervisor del área
     * Planta externa en Talento → Equipos. Los demás, solo con la cámara de la app.
     *
     * 9-dic-2026 (decisión de David): el permiso talento.app.galeria y ser supervisor de otra área ya no la dan. En
     * producción el rol TECNICO tenía el permiso y con él todos los técnicos podían subir fotos de la galería.
     */
    public static function galeria(User $user, ?TalentoColaborador $colaborador = null): bool
    {
        $colaborador ??= TalentoColaborador::where('user_id', $user->id)->first();
        $area = PlantaExterna::area();

        return $colaborador !== null && $colaborador->status === 'active' && $area !== null
            && (int) $area->supervisor_colaborador_id === (int) $colaborador->id;
    }

    /**
     * 10-dic-2026 (pedido del jefe de planta externa): poner un pin sin foto. El jefe saca las órdenes desde donde esté,
     * no en campo, y la app le pedía tomar la foto para guardar el pin. Solo él (la misma regla que la galería); los
     * demás siguen con la foto obligatoria.
     */
    public static function pinSinFoto(User $user, ?TalentoColaborador $colaborador = null): bool
    {
        return self::galeria($user, $colaborador);
    }

    /** Quien tiene el rol Vendedor (aunque su puesto principal sea otro, p. ej. Mostrador) o el permiso de la app. */
    public static function prospecta(User $user): bool
    {
        return ($user->hasRole(self::ROL_VENDEDOR) || $user->can(self::PROSPECTOS)) && $user->can(self::CRM_ALTA);
    }
}
