<?php

namespace App\Services\Supervision;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Servicio ÚNICO de alcance de supervisión (item #1863). Nadie más consulta
 * la tabla supervision_asignaciones. Asignación entre USUARIOS (users.id).
 */
class AlcanceSupervisionService
{
    public const ROLES_ALTOS = ['Administrador', 'super-administrator', 'DESARROLLADOR'];
    private const TTL = 3600;
    private const VERSION_KEY = 'supervision:version';

    public function esRolAlto($usuario): bool
    {
        $u = $this->usuario($usuario);
        return $u !== null && $u->hasAnyRole(self::ROLES_ALTOS);
    }

    /** IDs de los subalternos directos (o toda la cadena si $recursivo). */
    public function subalternosDe($usuario, bool $recursivo = false): array
    {
        $id = $this->id($usuario);
        return Cache::remember($this->clave('sub', $id, $recursivo ? 'r' : 'd'), self::TTL, function () use ($id, $recursivo) {
            $vistos = [];
            $frontera = [$id];
            do {
                $hijos = DB::table('supervision_asignaciones')->whereIn('supervisor_user_id', $frontera)
                    ->pluck('subalterno_user_id')->map(fn ($v) => (int) $v)->all();
                $hijos = array_values(array_diff($hijos, $vistos, [$id]));
                $vistos = array_merge($vistos, $hijos);
                $frontera = $hijos;
            } while ($recursivo && $frontera);
            sort($vistos);
            return $vistos;
        });
    }

    public function supervisorDe($colaborador): ?int
    {
        $id = $this->id($colaborador);
        $v = Cache::remember($this->clave('sup', $id), self::TTL, fn () => (int) DB::table('supervision_asignaciones')
            ->where('subalterno_user_id', $id)->value('supervisor_user_id'));
        return $v ?: null;
    }

    public function puedeActuarSobre($usuario, $colaborador): bool
    {
        if ($this->esRolAlto($usuario)) {
            return true;
        }
        return in_array($this->id($colaborador), $this->subalternosDe($usuario, true), true);
    }

    /** IDs visibles para filtrar listados; null = todos (rol alto). */
    public function idsVisiblesPara($usuario): ?array
    {
        if ($this->esRolAlto($usuario)) {
            return null;
        }
        return $this->subalternosDe($usuario, true);
    }

    /** Asigna (o reasigna) el supervisor directo; $supervisor null lo quita. */
    public function asignar($subalterno, $supervisor, $quien = null): void
    {
        $sub = $this->id($subalterno);
        $sup = $supervisor === null ? null : $this->id($supervisor);
        if ($sup !== null) {
            if ($sup === $sub) {
                throw new InvalidArgumentException('Un usuario no puede supervisarse a sí mismo.');
            }
            if (in_array($sup, $this->cadenaDescendente($sub), true)) {
                throw new InvalidArgumentException('La asignación crearía un ciclo de supervisión.');
            }
        }
        $quienId = $quien === null ? null : $this->id($quien);

        DB::transaction(function () use ($sub, $sup, $quienId) {
            $actual = DB::table('supervision_asignaciones')->where('subalterno_user_id', $sub)->value('supervisor_user_id');
            $actual = $actual === null ? null : (int) $actual;
            if ($actual === $sup) {
                return;
            }
            if ($sup === null) {
                DB::table('supervision_asignaciones')->where('subalterno_user_id', $sub)->delete();
            } else {
                DB::table('supervision_asignaciones')->updateOrInsert(
                    ['subalterno_user_id' => $sub],
                    ['supervisor_user_id' => $sup, 'vigente_desde' => now()->toDateString(), 'asignado_por' => $quienId,
                        'updated_at' => now(), 'created_at' => now()]
                );
            }
            DB::table('supervision_asignaciones_historial')->insert([
                'subalterno_user_id' => $sub, 'de_supervisor_user_id' => $actual,
                'a_supervisor_user_id' => $sup, 'cambiado_por' => $quienId, 'created_at' => now(),
            ]);
        });
        $this->invalidar();
    }

    /** Descarta toda la caché de alcance (se llama en cada cambio). */
    public function invalidar(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);
    }

    /** Pre-calienta la caché de todos los supervisores. Devuelve cuántos. */
    public function calentar(): int
    {
        $ids = DB::table('supervision_asignaciones')->distinct()->pluck('supervisor_user_id');
        foreach ($ids as $id) {
            $this->subalternosDe((int) $id);
            $this->subalternosDe((int) $id, true);
        }
        return $ids->count();
    }

    private function cadenaDescendente(int $id): array
    {
        return $this->subalternosDe($id, true);
    }

    private function clave(string ...$partes): string
    {
        return 'supervision:v' . (int) Cache::get(self::VERSION_KEY, 0) . ':' . implode(':', $partes);
    }

    private function id($u): int
    {
        return (int) ($u instanceof User ? $u->getKey() : $u);
    }

    private function usuario($u): ?User
    {
        return $u instanceof User ? $u : User::find((int) $u);
    }
}
