<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UNI-T D8 — responsable principal + participantes de una orden. Solo datos: el pago no lo lee.
 * Detrás de unificacion.interruptores.participantes_d8, y en planta externa también de ordenes_equipo_planta_externa.
 */
class OrderParticipantsService
{
    /**
     * El interruptor general. Es el que mira el pago (ReconocimientoPorRolService): las cuadrillas de planta externa
     * (activoPara) no lo encienden.
     */
    public function activo(): bool
    {
        return (bool) config('unificacion.interruptores.participantes_d8') && $this->hayTabla();
    }

    public function hayTabla(): bool
    {
        // #2222: se pregunta varias veces por orden en los listados; solo se recuerda el «sí».
        static $hayTabla = false;

        return $hayTabla = $hayTabla || Schema::hasTable('talento_order_participants');
    }

    /**
     * Si se guardan y se leen los participantes de esta orden: con el interruptor general, de cualquiera; sin él, de
     * las órdenes de planta externa con cuadrilla (8-dic-2026, OrdenEquipo::dePlantaExterna).
     */
    public function activoPara(string $origen, int $id): bool
    {
        if ($this->activo()) {
            return true;
        }
        if ($origen !== 'task' || ! OrdenEquipo::plantaExternaActiva()) {
            return false;
        }
        static $deTarea = [];

        return $deTarea[$id] ??= (($task = Task::find($id, ['id', 'talento_type_id'])) !== null && OrdenEquipo::dePlantaExterna($task));
    }

    /** #1200 Fase E3: ¿la tabla ya trae la copia de equipo de origen y quién asignó? */
    private function conCopia(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('talento_order_participants', 'equipo_id');
    }

    /** Lista ordenada (principal primero). Si no hay filas guardadas, deriva de task_user (el primero = principal) sin escribir. */
    public function listar(string $origen, int $id): array
    {
        if (! $this->activoPara($origen, $id)) {
            return [];
        }
        $filas = DB::table('talento_order_participants as p')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.origen', $origen)->where('p.orden_id', $id)
            ->orderByRaw("p.rol = 'principal' desc")->orderBy('p.id')
            ->get(array_merge(['p.user_id', 'p.rol', 'p.aporte', 'u.name'], $this->conCopia() ? ['p.equipo_id', 'p.asignado_por'] : []))
            ->map(fn ($r) => (array) $r)->all();
        if ($filas || $origen !== 'task') {
            return $filas;
        }
        $ids = DB::table('task_user')->where('task_id', $id)->orderBy('user_id')->pluck('user_id');
        $nombres = DB::table('users')->whereIn('id', $ids)->pluck('name', 'id');
        return $ids->values()->map(fn ($uid, $i) => [
            'user_id' => $uid, 'rol' => $i === 0 ? 'principal' : 'participante', 'aporte' => null, 'name' => $nombres[$uid] ?? null,
            'equipo_id' => null, 'asignado_por' => null,
        ])->all();
    }

    /**
     * Fija responsable y participantes. $participantes: [['user_id'=>, 'aporte'=>?], ...]. Aditivo: no toca task_user.
     *
     * #1200 Fase E3 — $copia = ['equipo_id' => ?, 'asignado_por' => ?]: equipo de origen y quién asignó,
     * para todas las filas. Sin $copia (por ejemplo al editar), quien sigue en la orden conserva la
     * copia que tenía; quien entra nuevo queda sin equipo de origen.
     */
    public function fijar(string $origen, int $id, int $principalUserId, array $participantes = [], array $copia = []): void
    {
        if (! $this->activoPara($origen, $id)) {
            return;
        }
        DB::transaction(function () use ($origen, $id, $principalUserId, $participantes, $copia) {
            $antes = $this->conCopia()
                ? DB::table('talento_order_participants')->where('origen', $origen)->where('orden_id', $id)
                    ->get(['user_id', 'equipo_id', 'asignado_por'])->keyBy('user_id')
                : collect();
            DB::table('talento_order_participants')->where('origen', $origen)->where('orden_id', $id)->delete();
            $now = now();
            $copiaDe = function (int $userId) use ($antes, $copia): array {
                if (! $this->conCopia()) {
                    return [];
                }
                if ($copia) {
                    return ['equipo_id' => $copia['equipo_id'] ?? null, 'asignado_por' => $copia['asignado_por'] ?? null];
                }
                $previa = $antes->get($userId);

                return ['equipo_id' => $previa->equipo_id ?? null, 'asignado_por' => $previa->asignado_por ?? null];
            };
            $filas = [['origen' => $origen, 'orden_id' => $id, 'user_id' => $principalUserId, 'rol' => 'principal', 'aporte' => null, 'created_at' => $now, 'updated_at' => $now] + $copiaDe($principalUserId)];
            foreach ($participantes as $p) {
                if ((int) $p['user_id'] === $principalUserId) {
                    continue;
                }
                $filas[] = ['origen' => $origen, 'orden_id' => $id, 'user_id' => (int) $p['user_id'], 'rol' => 'participante',
                    'aporte' => $p['aporte'] ?? null, 'created_at' => $now, 'updated_at' => $now] + $copiaDe((int) $p['user_id']);
            }
            DB::table('talento_order_participants')->insert($filas);
        });
    }
}
