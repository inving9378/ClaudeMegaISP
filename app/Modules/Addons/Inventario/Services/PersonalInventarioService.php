<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * #2606 — Personal al que se le puede entregar o del que se recibe material.
 * Cuenta activa (User::activo: estado activo y no la del sistema) y además:
 *  - un rol que no sea «client» (administradores/personal del sistema), o
 *  - ficha activa en Talento (TalentoColaborador status=active).
 * Se decide por el tipo de registro, nunca por quién es la persona. Clientes y prospectos
 * (rol client o sin rol, sin ficha) y cuentas dadas de baja quedan fuera.
 */
class PersonalInventarioService
{
    public function query(): Builder
    {
        return User::query()->activo()->where(function ($q) {
            $q->whereHas('roles', fn ($r) => $r->where('name', '<>', C::CLIENT_ROLE));
            if (class_exists(\App\Modules\Addons\Talento\Models\TalentoColaborador::class)
                && \Illuminate\Support\Facades\Schema::hasTable('talento_colaboradores')) {
                $q->orWhereIn('id', \App\Modules\Addons\Talento\Models\TalentoColaborador::query()
                    ->where('status', 'active')->select('user_id'));
            }
        });
    }

    public function esPersonalActivo(int $userId): bool
    {
        return $this->query()->whereKey($userId)->exists();
    }

    /** [{id, nombre}] ordenado por nombre; si dos se llaman igual, se agrega el usuario para distinguirlos. */
    public function opciones(): array
    {
        $filas = $this->query()->get(['id', 'name', 'father_last_name', 'mother_last_name', 'login_user'])
            ->map(fn ($u) => ['id' => $u->id, 'login' => $u->login_user,
                'nombre' => trim(preg_replace('/\s+/', ' ', $u->name . ' ' . $u->father_last_name . ' ' . $u->mother_last_name))]);
        $repetidos = $filas->countBy(fn ($f) => mb_strtolower($f['nombre']))->filter(fn ($n) => $n > 1);

        return $filas->map(fn ($f) => ['id' => $f['id'],
            'nombre' => $f['nombre'] . (isset($repetidos[mb_strtolower($f['nombre'])]) && $f['login'] ? ' (' . $f['login'] . ')' : '')])
            ->sortBy(fn ($f) => mb_strtolower($f['nombre']))->values()->all();
    }
}
