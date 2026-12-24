<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Support\Facades\DB;

/**
 * Item #3255 — la caja del mapa (servicio o empalme) que se trabajó en una orden de planta externa.
 * Se guarda en `tasks.caja_id` = `mapared_layers.id`; el tipo de caja es el de la capa. Con eso el
 * Historial de la caja lista la orden. No toca puntos, pagos ni el estado de la orden.
 */
class CajaTrabajadaService
{
    public const TIPOS = ['service_box' => 'Caja de servicio', 'junction_box' => 'Caja de empalme'];

    public function esCaja(int $layerId): bool
    {
        return DB::table('mapared_layers')->where('id', $layerId)->whereIn('dialog', array_keys(self::TIPOS))->exists();
    }

    /** @return array<int,array{id:int,nombre:string,tipo:string}> */
    public function buscar(string $texto): array
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 2) {
            return [];
        }
        $like = '%' . addcslashes(mb_strtolower($texto), '%_\\') . '%';

        return DB::table('mapared_layers')->whereIn('dialog', array_keys(self::TIPOS))
            ->where(fn ($q) => $q
                ->whereRaw('LOWER(nombre_gen) LIKE ?', [$like])
                ->orWhereRaw('LOWER(codigo_qr) LIKE ?', [$like])
                ->orWhereRaw("LOWER(IF(JSON_VALID(data), JSON_UNQUOTE(JSON_EXTRACT(data, '$.name')), NULL)) LIKE ?", [$like]))
            ->orderBy('id')->limit(20)->get(['id', 'dialog', 'data', 'nombre_gen', 'codigo_qr'])
            ->map(fn ($c) => $this->formato($c))->all();
    }

    /** Lo que ve el detalle de la orden; vacío si no es de planta externa. */
    public function resumen(Task $task, ?User $user): array
    {
        if (! $this->esDePlantaExterna($task)) {
            return [];
        }
        $capa = $task->caja_id
            ? DB::table('mapared_layers')->where('id', $task->caja_id)->whereIn('dialog', array_keys(self::TIPOS))
                ->first(['id', 'dialog', 'data', 'nombre_gen', 'codigo_qr'])
            : null;

        return [
            'caja_trabajada' => $capa ? $this->formato($capa) : null,
            'puede_editar_caja' => $user !== null && $this->puedeEditar($task, $user),
        ];
    }

    /**
     * Quien edita órdenes, siempre. Quien la creó, su jefe o quien la tiene asignada: mientras no esté
     * validada, o si todavía no tiene caja (al terminarla puede quedar validada sola).
     */
    public function puedeEditar(Task $task, User $user): bool
    {
        if ($task->trashed() || ! $this->esDePlantaExterna($task)) {
            return false;
        }
        if ($user->can('talento.ordenes.editar')) {
            return true;
        }
        if ($task->validated_at !== null && $task->caja_id !== null) {
            return false;
        }
        if ((int) $task->created_by === (int) $user->id
            || DB::table('task_user')->where('task_id', $task->id)->where('user_id', $user->id)->exists()) {
            return true;
        }
        $mio = TalentoColaborador::where('user_id', $user->id)->value('id');
        if (! $mio) {
            return false;
        }
        $areaId = TalentoWorkOrderType::whereKey($task->talento_type_id)->value('talento_area_id');
        $asignados = DB::table('task_user')->where('task_id', $task->id)->pluck('user_id');

        return ($areaId && (int) DB::table('talento_areas')->where('id', $areaId)->value('supervisor_colaborador_id') === (int) $mio)
            || TalentoColaborador::whereIn('user_id', $asignados)->where('supervisor_id', $mio)->exists();
    }

    /** $cajaId ya validada con esCaja(); null la quita. */
    public function guardar(Task $task, ?int $cajaId, User $user): void
    {
        $antes = $task->caja_id ? (int) $task->caja_id : null;
        if ($antes === $cajaId) {
            return;
        }
        DB::table('tasks')->where('id', $task->id)->update(['caja_id' => $cajaId, 'updated_by' => $user->id, 'updated_at' => now()]);
        activity('talento')->performedOn($task)->causedBy($user)
            ->withProperties(['caja_antes' => $antes, 'caja_despues' => $cajaId])
            ->log("Orden #{$task->id}: caja trabajada");
    }

    private function esDePlantaExterna(Task $task): bool
    {
        return (bool) TalentoWorkOrderType::find($task->talento_type_id)?->esPlantaExterna();
    }

    private function formato(object $c): array
    {
        $data = json_decode((string) $c->data, true);
        $nombre = trim((string) (is_array($data) ? ($data['name'] ?? '') : ''))
            ?: trim((string) $c->nombre_gen) ?: trim((string) $c->codigo_qr);

        return ['id' => (int) $c->id, 'nombre' => $nombre ?: "Caja {$c->id}", 'tipo' => self::TIPOS[$c->dialog]];
    }
}
