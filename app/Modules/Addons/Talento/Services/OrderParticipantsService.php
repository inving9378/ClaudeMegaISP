<?php

namespace App\Modules\Addons\Talento\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UNI-T D8 — responsable principal + participantes de una orden. Solo datos: el pago no lo lee.
 * Detrás de unificacion.interruptores.participantes_d8.
 */
class OrderParticipantsService
{
    public function activo(): bool
    {
        // #2222: se pregunta varias veces por orden en los listados; solo se recuerda el «sí».
        static $hayTabla = false;

        return (bool) config('unificacion.interruptores.participantes_d8')
            && ($hayTabla = $hayTabla || Schema::hasTable('talento_order_participants'));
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
        if (! $this->activo()) {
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
        if (! $this->activo()) {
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
