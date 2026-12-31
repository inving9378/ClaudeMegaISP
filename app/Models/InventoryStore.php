<?php

namespace App\Models;

use App\Modules\Core\Security\Scopes\OwnScopeFilter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryStore extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'description',
        'user_id',
    ];

    /**
     * Item #865 (Fase B) — piloto del primer Eloquent Global Scope real del
     * proyecto: filtra por responsable (user_id) SOLO si el rol del usuario
     * tiene scope='propios' asignado para `inventory_store_view_inventory_store`
     * (tabla role_permission_scopes). Sin asignación → no filtra (ve todos,
     * comportamiento actual intacto).
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new OwnScopeFilter('inventory_store_view_inventory_store'));
    }


    public function inventory_item_stocks()
    {
        return $this->morphMany(InventoryItemStock::class, 'modelable');
    }


    public function inventory_items()
    {
        return $this->morphToMany(InventoryItem::class, 'modelable', 'inventory_item_stocks', 'modelable_id', 'inventory_item_id')
            ->withPivot('current_stock');
    }

    public function inventoryItemZones()
    {
        return $this->hasMany(InventoryItemStoreZone::class, 'inventory_store_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function members()
    {
        return $this->hasMany(InventoryStoreMember::class, 'inventory_store_id');
    }

    /**
     * Ve todos los almacenes (#2374): isAdmin() (super-administrator/DESARROLLADOR) o el permiso general inventory_store_view_all.
     * Mientras `inventario.ver_todos_con_permiso_de_pantalla` siga en true (por defecto), también quien tiene el
     * permiso de la pantalla, como antes de #2374.
     */
    public static function puedeVerTodos(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        // Sin isSuperAdmin(): incluye el rol «Administrador», que por decisión de Irving (#2374 q1) ve todo solo con el permiso.
        if ($user->isAdmin() || $user->can('inventory_store_view_all')) {
            return true;
        }

        return config('inventario.ver_todos_con_permiso_de_pantalla', true) && $user->can('inventory_store_view_inventory_store');
    }

    /** Nivel de la persona en este almacén: responsable | operador | visor | null. El user_id legacy cuenta como responsable. */
    public function nivelDe(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ((int) $this->user_id === (int) $user->id) {
            return 'responsable';
        }

        return $this->members()->where('user_id', $user->id)->value('level');
    }

    public const RANGO_NIVEL = ['visor' => 1, 'operador' => 2, 'responsable' => 3];

    /** Lo que recibe la pantalla (mi-nivel): con el candado apagado, todos los botones como antes de #2375. */
    public function nivelParaPantalla(?User $user): array
    {
        if (! $this->candadoAplicaA($user)) {
            return ['nivel' => 'responsable', 'candado' => false];
        }

        return ['nivel' => $this->nivelEfectivo($user), 'candado' => true];
    }

    /**
     * Salvaguarda de la V1.126 (orden de Irving, 9-dic): ¿el candado por nivel limita a esta persona en este almacén?
     * Con `inventario.candado_sin_nivel_conserva_acceso` (encendida por defecto), quien no tiene nivel propio aquí (no es
     * miembro ni el responsable de siempre) conserva el acceso de hoy hasta que se le asigne un nivel: producción sube
     * sin miembros asignados y nadie pierde lo que ya hacía. Los administradores siguen como responsables.
     */
    public function candadoAplicaA(?User $user): bool
    {
        if (! self::candadoPorNivel()) {
            return false;
        }
        if (! $user || $user->isAdmin() || ! config('inventario.candado_sin_nivel_conserva_acceso', true)) {
            return true;
        }

        return $this->nivelDe($user) !== null;
    }

    /** Clave inventario.candado_por_nivel (#2375): encendida por defecto desde la V1.126, con la salvaguarda de arriba. */
    public static function candadoPorNivel(): bool
    {
        return (bool) config('inventario.candado_por_nivel', false);
    }

    /** Nivel efectivo (#2375): admin = responsable; «Ver todos» = visor; si no, el nivel en este almacén. */
    public function nivelEfectivo(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->isAdmin()) {
            return 'responsable';
        }

        return $this->nivelDe($user) ?? (self::puedeVerTodos($user) ? 'visor' : null);
    }

    /**
     * Quién administra «Personas con acceso» (#2374): el responsable del almacén y, como en #2375,
     * super-administrator / DESARROLLADOR (isAdmin), aunque no sean miembros. «Ver todos» solo da visor.
     */
    public function puedeAdministrarMiembros(?User $user): bool
    {
        return $this->nivelEfectivo($user) === 'responsable';
    }

    public function tieneNivel(?User $user, string $minimo): bool
    {
        $n = $this->nivelEfectivo($user);

        return $n !== null && self::RANGO_NIVEL[$n] >= self::RANGO_NIVEL[$minimo];
    }

    /**
     * Candado del servidor (#2375): 403 si la persona no tiene al menos $minimo en el almacén.
     * $tipo/$id describen el extremo de un movimiento o stock; si no es un almacén no hace nada.
     */
    public static function exigirNivel(?User $user, ?string $tipo, $id, string $minimo): void
    {
        // Apagado (por defecto): como antes de #2375, solo los permisos de cada pantalla.
        if (! self::candadoPorNivel() || $tipo !== self::class || ! $id) {
            return;
        }
        $store = self::find($id);
        if ($store && ! $store->candadoAplicaA($user)) {
            return; // Sin nivel asignado en este almacén: el acceso de hoy (salvaguarda V1.126).
        }
        abort_unless($store && $store->tieneNivel($user, $minimo), 403, 'Tu nivel en este almacén no permite esta acción.');
    }

    /**
     * #3372 — el alta de artículos (catálogo general, sin almacén concreto) es de quien sea responsable en al menos
     * un almacén. Sigue la salvaguarda de la V1.126: quien no tiene nivel en ningún almacén conserva el acceso de hoy.
     * No sustituye al permiso de la pantalla: se exige además.
     */
    public static function puedeDarDeAltaArticulos(?User $user): bool
    {
        if (! self::candadoPorNivel()) {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($user->isAdmin() || self::withoutGlobalScopes()->where('user_id', $user->id)->exists()) {
            return true;
        }
        $niveles = InventoryStoreMember::where('user_id', $user->id)->pluck('level');
        if ($niveles->contains('responsable')) {
            return true;
        }

        return $niveles->isEmpty() && (bool) config('inventario.candado_sin_nivel_conserva_acceso', true);
    }

    public static function exigirAltaArticulos(?User $user): void
    {
        abort_unless(self::puedeDarDeAltaArticulos($user), 403, 'Solo el responsable de un almacén puede dar de alta artículos.');
    }

    public function puedeEntrar(?User $user): bool
    {
        return self::puedeVerTodos($user) || $this->nivelDe($user) !== null;
    }

    /** Solo los almacenes donde la persona es responsable o miembro (#2374). */
    public function scopeAccesiblesPara($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where($this->getTable() . '.user_id', $user->id)
                ->orWhereIn($this->getTable() . '.id', InventoryStoreMember::where('user_id', $user->id)->select('inventory_store_id'));
        });
    }

    public function scopeFilters($query, $columns, $search = null, $filter = null)
    {
        if (isset($search) && empty($filter)) {
            $query->where(function ($query) use ($search, $columns) {
                foreach ($columns as $value) {
                    if ($value !== 'action') {
                        if ($value == 'user_id') {
                            $query->orWhereHas('user', function ($query) use ($search) {
                                $query->where('name', 'like', '%' . $search . '%');
                            });
                        } else {
                            $query->orWhere($value, 'like', '%' . $search . '%');
                        }
                    }
                }
            });
        } elseif (!empty($filter)) {
            $query->where(function ($query) use ($filter, $search, $columns) {
                foreach ($filter as $key => $values) {
                    foreach ($values as $keyV => $val) {
                        if ($val == 'null') {
                            $query = $query;
                            break;
                        }
                        $query->where($keyV, $val)
                            ->where(function ($query) use ($search, $columns) {
                                foreach (
                                    collect($columns)->filter(function ($value) {
                                        return $value != 'action';
                                    })->toArray() as $value
                                ) {
                                    if ($value == 'user_id') {
                                        $query->orWhereHas('user', function ($query) use ($search) {
                                            $query->where('name', 'like', '%' . $search . '%');
                                        });
                                    } else {
                                        $query->orWhere($value, 'like', '%' . $search . '%');
                                    }
                                }
                            });
                    }
                }
            });
        }
        return $query;
    }

    public function scopeStoreHasItem($query)
    {
        return $query->whereHas('inventory_item_stocks', function ($query) {
            $query->where('current_stock', '>', 0);
        });
    }
}
