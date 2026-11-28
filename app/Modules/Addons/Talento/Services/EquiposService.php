<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEquipo;
use App\Modules\Addons\Talento\Models\TalentoEquipoMiembro;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Item #1200, Fase E2 — equipos fijos de un área. Único lugar con las reglas:
 *
 * - Un colaborador está en un solo equipo activo a la vez (además lo garantiza un índice único).
 * - Solo entran colaboradores activos del área; el supervisor del área no entra a ningún equipo.
 * - Quitar a alguien o desactivar un equipo no borra: cierra la membresía con fecha y autor.
 * - Al entrar a un equipo, el área del colaborador queda fija si no la tenía (Fase E1).
 *
 * Los errores salen como ValidationException con un mensaje para mostrar tal cual.
 */
class EquiposService
{
    public const MIN_NOMBRE = 2;
    public const MAX_NOMBRE = 100;

    public function crear(TalentoArea $area, string $nombre, ?int $porUserId): TalentoEquipo
    {
        if (! $area->active) {
            $this->falla('area_id', "El área «{$area->nombre}» está desactivada.");
        }
        $nombre = $this->nombreValido($area, $nombre);

        return TalentoEquipo::create([
            'talento_area_id' => $area->id, 'nombre' => $nombre, 'active' => true,
            'created_by' => $porUserId, 'updated_by' => $porUserId,
        ]);
    }

    public function renombrar(TalentoEquipo $equipo, string $nombre, ?int $porUserId): TalentoEquipo
    {
        $equipo->update(['nombre' => $this->nombreValido($equipo->area, $nombre, $equipo->id), 'updated_by' => $porUserId]);

        return $equipo;
    }

    public function agregarIntegrante(TalentoEquipo $equipo, TalentoColaborador $colaborador, ?int $porUserId): TalentoEquipoMiembro
    {
        $nombre = self::nombreDe($colaborador);
        if (! $equipo->active) {
            $this->falla('equipo', "El equipo «{$equipo->nombre}» está desactivado.");
        }
        if (! TalentoColaborador::activos()->whereKey($colaborador->id)->exists()) {
            $this->falla('colaborador_id', "{$nombre} ya no está activo; elige a otra persona.");
        }
        $area = $equipo->area;
        if (! AreaColaborador::pertenece($colaborador, $area)) {
            $this->falla('colaborador_id', "{$nombre} no es del área «{$area->nombre}».");
        }
        if ($supervisa = AreaColaborador::areaQueSupervisa($colaborador)) {
            $this->falla('colaborador_id', "{$nombre} supervisa el área «{$supervisa->nombre}»: el supervisor no entra a ningún equipo.");
        }

        try {
            return DB::transaction(function () use ($equipo, $colaborador, $porUserId, $nombre, $area) {
                // Bloquea al colaborador: dos altas simultáneas no lo meten en dos equipos.
                TalentoColaborador::whereKey($colaborador->id)->lockForUpdate()->first();
                $abierta = TalentoEquipoMiembro::with('equipo')->where('talento_colaborador_id', $colaborador->id)->whereNull('hasta')->first();
                if ($abierta) {
                    $this->falla('colaborador_id', $abierta->talento_equipo_id === $equipo->id
                        ? "{$nombre} ya está en este equipo."
                        : "{$nombre} ya está en el equipo «{$abierta->equipo->nombre}». Quítalo de ahí antes de agregarlo aquí.");
                }
                if (! $colaborador->talento_area_id) {
                    $colaborador->forceFill(['talento_area_id' => $area->id])->save();
                }

                return TalentoEquipoMiembro::create([
                    'talento_equipo_id' => $equipo->id, 'talento_colaborador_id' => $colaborador->id,
                    'desde' => now(), 'agregado_por' => $porUserId,
                ]);
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $this->falla('colaborador_id', "{$nombre} ya está en otro equipo activo.");
            }
            throw $e;
        }
    }

    public function quitarIntegrante(TalentoEquipo $equipo, TalentoColaborador $colaborador, ?int $porUserId): TalentoEquipoMiembro
    {
        $membresia = TalentoEquipoMiembro::where('talento_equipo_id', $equipo->id)
            ->where('talento_colaborador_id', $colaborador->id)->whereNull('hasta')->first();
        if (! $membresia) {
            $this->falla('colaborador_id', self::nombreDe($colaborador) . ' no está en este equipo.');
        }
        $membresia->update(['hasta' => now(), 'quitado_por' => $porUserId]);

        return $membresia;
    }

    /** Desactiva el equipo y cierra sus membresías abiertas. No se borra nada. */
    public function desactivar(TalentoEquipo $equipo, ?int $porUserId): TalentoEquipo
    {
        DB::transaction(function () use ($equipo, $porUserId) {
            $equipo->update(['active' => false, 'updated_by' => $porUserId]);
            TalentoEquipoMiembro::where('talento_equipo_id', $equipo->id)->whereNull('hasta')
                ->update(['hasta' => now(), 'quitado_por' => $porUserId, 'updated_at' => now()]);
        });

        return $equipo;
    }

    /** Fija (o quita, con null) al supervisor del área. Quien está en un equipo no puede serlo. */
    public function cambiarSupervisor(TalentoArea $area, ?TalentoColaborador $colaborador, ?int $porUserId): TalentoArea
    {
        if ($colaborador) {
            $nombre = self::nombreDe($colaborador);
            if (! TalentoColaborador::activos()->whereKey($colaborador->id)->exists()) {
                $this->falla('colaborador_id', "{$nombre} ya no está activo; elige a otra persona.");
            }
            $abierta = TalentoEquipoMiembro::with('equipo')->where('talento_colaborador_id', $colaborador->id)->whereNull('hasta')->first();
            if ($abierta) {
                $this->falla('colaborador_id', "{$nombre} está en el equipo «{$abierta->equipo->nombre}»: quítalo antes de nombrarlo supervisor.");
            }
        }
        $area->update(['supervisor_colaborador_id' => $colaborador?->id, 'updated_by' => $porUserId]);

        return $area;
    }

    /** Todo lo que muestra la pantalla «Equipos» para un área. */
    public function estado(TalentoArea $area): array
    {
        $area->load('supervisor.user');
        $equipos = TalentoEquipo::where('talento_area_id', $area->id)
            ->with(['miembrosActuales.colaborador.user'])
            ->orderByDesc('active')->orderBy('nombre')->get();
        $enEquipo = TalentoEquipoMiembro::with('equipo')->whereNull('hasta')->get()->keyBy('talento_colaborador_id');

        return [
            'area' => [
                'id' => $area->id, 'nombre' => $area->nombre,
                'supervisor' => $area->supervisor ? ['id' => $area->supervisor->id, 'nombre' => self::nombreDe($area->supervisor)] : null,
            ],
            'areas' => TalentoArea::activas()->orderBy('nombre')->get(['id', 'nombre']),
            'equipos' => $equipos->map(fn (TalentoEquipo $e) => [
                'id' => $e->id, 'nombre' => $e->nombre, 'active' => $e->active,
                'integrantes' => $e->miembrosActuales->map(fn (TalentoEquipoMiembro $m) => [
                    'colaborador_id' => $m->talento_colaborador_id,
                    'nombre' => self::nombreDe($m->colaborador),
                    'desde' => $m->desde?->toDateString(),
                ])->sortBy('nombre')->values(),
            ])->values(),
            // Para «Agregar integrante»: del área, sin el supervisor; con el equipo actual para avisar.
            'candidatos' => AreaColaborador::colaboradoresDe($area)
                ->reject(fn (TalentoColaborador $c) => $c->id === $area->supervisor_colaborador_id)
                ->map(fn (TalentoColaborador $c) => [
                    'id' => $c->id, 'nombre' => self::nombreDe($c),
                    'equipo' => isset($enEquipo[$c->id]) ? ['id' => $enEquipo[$c->id]->talento_equipo_id, 'nombre' => $enEquipo[$c->id]->equipo->nombre] : null,
                ])->sortBy('nombre')->values(),
            // Para elegir supervisor: cualquier colaborador activo que no esté en un equipo.
            'supervisores_posibles' => TalentoColaborador::activos()->with('user')->get()
                ->reject(fn (TalentoColaborador $c) => isset($enEquipo[$c->id]))
                ->map(fn (TalentoColaborador $c) => ['id' => $c->id, 'nombre' => self::nombreDe($c)])
                ->sortBy('nombre')->values(),
        ];
    }

    public static function nombreDe(?TalentoColaborador $c): string
    {
        $u = $c?->user;

        return $u ? trim(implode(' ', array_filter([$u->name, $u->father_last_name, $u->mother_last_name]))) : '(sin nombre)';
    }

    private function nombreValido(TalentoArea $area, string $nombre, ?int $excepto = null): string
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre));
        $largo = mb_strlen($nombre);
        if ($largo < self::MIN_NOMBRE || $largo > self::MAX_NOMBRE) {
            $this->falla('nombre', 'El nombre del equipo lleva de ' . self::MIN_NOMBRE . ' a ' . self::MAX_NOMBRE . ' caracteres.');
        }
        $repetido = TalentoEquipo::where('talento_area_id', $area->id)
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))
            ->exists();
        if ($repetido) {
            $this->falla('nombre', "Ya hay un equipo «{$nombre}» en el área «{$area->nombre}».");
        }

        return $nombre;
    }

    /** @return never */
    private function falla(string $campo, string $mensaje): void
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
