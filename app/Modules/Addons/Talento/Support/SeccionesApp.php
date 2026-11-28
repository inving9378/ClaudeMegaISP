<?php

namespace App\Modules\Addons\Talento\Support;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoCertification;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoCourse;
use Illuminate\Support\Facades\DB;

/**
 * Qué secciones de Talento le salen a una persona en la app (24-nov-2026, plática Irving–David: «tiene muchas cosas y
 * no todas deberían de ser de ese usuario»). Las de todo el personal siempre; las de campo a quien trabaja órdenes; y
 * custodia, academia, proyectos y roles múltiples solo si la persona tiene algo ahí. «Penalizaciones de mi equipo» la
 * sigue decidiendo la app con el equipo que ve.
 */
final class SeccionesApp
{
    /** Las de todo el personal. */
    public const BASE = [
        'informacion', 'progreso', 'asistencia', 'compensacion', 'liquidaciones', 'penalizaciones',
        'credenciales', 'documentos', 'dispositivos',
    ];

    /** Las del trabajo de campo. */
    public const CAMPO = ['cajas', 'rutas', 'calidad', 'proyectos'];

    /**
     * @param  array{ordenes: bool}  $app  lo que hace en la app (PermisosApp::de)
     * @return list<string>
     */
    public static function de(User $user, TalentoColaborador $colaborador, array $app): array
    {
        $claves = self::BASE;

        if ($app['ordenes']) {
            array_push($claves, ...self::CAMPO);
        } elseif (DB::table('talento_project_activity_reports')->where('reported_by', $user->id)->exists()) {
            $claves[] = 'proyectos';
        }

        $custodia = DB::table('inventory_item_stocks')
            ->where('modelable_type', User::class)
            ->where('modelable_id', $user->id)
            ->where('current_stock', '>', 0)
            ->exists();
        if ($app['ordenes'] || $custodia) {
            $claves[] = 'custodia';
        }

        $cursos = TalentoCourse::where('active', true)->paraRoles($user->getRoleNames())->exists();
        if ($cursos || TalentoCertification::where('colaborador_id', $colaborador->id)->exists()) {
            $claves[] = 'academia';
        }

        if (DB::table('sellers')->where('user_id', $user->id)->exists()) {
            $claves[] = 'roles_multiples';
        }

        return $claves;
    }
}
