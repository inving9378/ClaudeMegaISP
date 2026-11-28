<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlFreeze;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2207 — congelamientos, límites de trabajo en curso y sus excepciones. SOLO AVISO (decisión 6A):
 * no frena, no cambia items y el despachador no lo consulta. Quien lo registra es quien lo aprueba.
 */
class CongelamientoAreas
{
    public function __construct(private FiltroTextoSensible $filtro)
    {
    }

    /** Áreas transversales de la Hoja de ruta: slug => nombre. */
    public static function areas(): array
    {
        return collect((array) config('roadmap_modulos.areas', []))
            ->filter(fn ($nombre, $slug) => str_starts_with((string) $slug, 'area-'))->all();
    }

    public function crear(array $d, User $persona): DevctlFreeze
    {
        $this->filtro->exigirLimpio(['motivo' => $d['motivo']]);
        $componente = $d['component_id'] ?? null;
        $area = $d['area'] ?? null;
        if (($componente === null) === ($area === null)) {
            $this->rechazar('component_id', 'Indique un componente o un área, solo uno de los dos.');
        }
        $limite = $d['clase'] === 'limite' ? ($d['limite_en_curso'] ?? null) : null;
        if ($d['clase'] === 'limite' && $limite === null) {
            $this->rechazar('limite_en_curso', 'Un límite necesita el máximo de tareas en curso.');
        }

        return DB::transaction(function () use ($d, $componente, $area, $limite, $persona) {
            $repetido = DevctlFreeze::query()->activos()->where('clase', $d['clase'])
                ->where('component_id', $componente)->where('area', $area)->lockForUpdate()->exists();
            if ($repetido) {
                $this->rechazar('clase', 'Ya hay uno activo para ese alcance; levántelo antes.');
            }

            return DevctlFreeze::create([
                'clase' => $d['clase'], 'component_id' => $componente, 'area' => $area,
                'limite_en_curso' => $limite, 'motivo' => $d['motivo'], 'hasta' => $d['hasta'] ?? null,
                'aprobada_por_id' => $persona->id, 'aprobada_por_login' => $persona->login_user,
            ]);
        });
    }

    /** Excepción aprobada para una tarea concreta. */
    public function exceptuar(DevctlFreeze $padre, int $itemId, string $motivo, ?string $hasta, User $persona): DevctlFreeze
    {
        $this->filtro->exigirLimpio(['motivo' => $motivo]);

        return DB::transaction(function () use ($padre, $itemId, $motivo, $hasta, $persona) {
            $padre = DevctlFreeze::query()->activos()->where('clase', '!=', 'excepcion')->lockForUpdate()->find($padre->id)
                ?? $this->rechazar('freeze', 'Ese congelamiento o límite ya no está activo.');
            if (! RoadmapItem::query()->whereKey($itemId)->exists()) {
                $this->rechazar('item_id', 'Esa tarea no existe.');
            }
            if (DevctlFreeze::query()->activos()->where('freeze_id', $padre->id)->where('roadmap_item_id', $itemId)->exists()) {
                $this->rechazar('item_id', 'Esa tarea ya tiene una excepción activa.');
            }

            return DevctlFreeze::create([
                'clase' => 'excepcion', 'freeze_id' => $padre->id, 'component_id' => $padre->component_id,
                'area' => $padre->area, 'roadmap_item_id' => $itemId, 'motivo' => $motivo, 'hasta' => $hasta,
                'aprobada_por_id' => $persona->id, 'aprobada_por_login' => $persona->login_user,
            ]);
        });
    }

    /** Levantar un congelamiento o límite levanta también sus excepciones. */
    public function levantar(DevctlFreeze $freeze, string $motivo, int $userId): void
    {
        $this->filtro->exigirLimpio(['motivo' => $motivo]);

        DB::transaction(function () use ($freeze, $motivo, $userId) {
            $f = DevctlFreeze::query()->lockForUpdate()->findOrFail($freeze->id);
            if ($f->levantada_at) {
                $this->rechazar('freeze', 'Ya estaba levantado.');
            }
            DevctlFreeze::query()->whereNull('levantada_at')
                ->where(fn ($q) => $q->whereKey($f->id)->orWhere('freeze_id', $f->id))
                ->update(['levantada_at' => now(), 'levantada_por_id' => $userId, 'levantada_motivo' => $motivo, 'updated_at' => now()]);
        });
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
