<?php

namespace App\Modules\Addons\Talento\Observers;

use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * 14-dic-2026 (David: «debe ser al que está al frente de planta externa; si mañana se va, debe seguir todo funcionando
 * igual»): quien queda de supervisor del área Planta externa recibe el permiso de revisar pines y sacar sus órdenes
 * (talento.recorridos.manage). Lo demás del jefe (galería, pin sin foto, red completa, avisos de pines) ya se decide por
 * ser el supervisor del área; esto era lo único que dependía de su rol.
 *
 * Solo se agrega (givePermissionTo), nunca se quita: el supervisor anterior conserva lo suyo.
 */
class TalentoAreaObserver
{
    public function saved(TalentoArea $area): void
    {
        if (! $area->active || ! $area->supervisor_colaborador_id) {
            return;
        }
        if (! $area->wasRecentlyCreated && ! $area->wasChanged(['supervisor_colaborador_id', 'active', 'nombre'])) {
            return;
        }
        if (Str::lower(Str::ascii(trim((string) $area->nombre))) !== Str::lower(Str::ascii(MapaCampoService::AREA))) {
            return;
        }
        $user = $area->supervisor()->first()?->user;
        if (! $user || ! Permission::where('name', MapaCampoService::PERMISO_REVISAR)->where('guard_name', 'web')->exists()) {
            return;
        }
        if (! $user->hasPermissionTo(MapaCampoService::PERMISO_REVISAR)) {
            $user->givePermissionTo(MapaCampoService::PERMISO_REVISAR);
            Log::info('Talento: el supervisor de Planta externa recibe el permiso de revisar pines', ['user_id' => $user->id, 'area_id' => $area->id]);
        }
    }
}
