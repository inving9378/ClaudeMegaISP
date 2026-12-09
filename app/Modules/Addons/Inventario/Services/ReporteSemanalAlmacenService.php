<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * #2376 (fase 3 de #2373) — reporte semanal por almacén con lo entregado/devuelto por OPERADORES.
 * Operador = quien registró el movimiento (created_by) y es miembro «operador» de ESE almacén.
 * Entrega = almacén → técnico; devolución = técnico → almacén. SOLO LECTURA.
 * Ajustes globales (día, hora, activo) en la tabla `settings`; apagado por defecto.
 */
class ReporteSemanalAlmacenService
{
    public const CLAVE = 'inventario.reporte_semanal';

    public function ajustes(): array
    {
        $g = json_decode((string) DB::table('settings')->where('key', self::CLAVE)->value('value'), true);
        $g = is_array($g) ? $g : [];

        return [
            'activo' => (bool) ($g['activo'] ?? false),
            'dia' => min(7, max(1, (int) ($g['dia'] ?? 1))), // 1 = lunes … 7 = domingo
            'hora' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($g['hora'] ?? '')) ? $g['hora'] : '08:00',
        ];
    }

    public function guardarAjustes(array $a): array
    {
        $nuevo = array_merge($this->ajustes(), array_intersect_key($a, ['activo' => 1, 'dia' => 1, 'hora' => 1]));
        DB::table('settings')->updateOrInsert(['key' => self::CLAVE], [
            'value' => json_encode($nuevo), 'updated_at' => now(), 'created_at' => now(),
        ]);

        return $this->ajustes();
    }

    /** ¿Toca enviar ahora? (día ISO y hora en punto configurados, y activo). */
    public function toca(?\DateTimeInterface $ahora = null): bool
    {
        $a = $this->ajustes();
        $ahora = $ahora ? \Carbon\Carbon::instance($ahora) : now();

        return $a['activo'] && $ahora->dayOfWeekIso === $a['dia'] && $ahora->format('H:i') === $a['hora'];
    }

    /** Reporte de UN almacén: movimientos de sus operadores en [desde, hasta] (fechas Y-m-d). */
    public function reporteAlmacen(InventoryStore $almacen, string $desde, string $hasta): array
    {
        $operadores = InventoryStoreMember::where('inventory_store_id', $almacen->id)->where('level', 'operador')->pluck('user_id');
        $movs = InventoryMovement::query()
            ->whereIn('created_by', $operadores)
            ->where(function ($q) use ($almacen) {
                $q->where(fn ($e) => $e->where('movementable_from_type', InventoryStore::class)->where('movementable_from_id', $almacen->id)
                    ->where('movementable_to_type', User::class))
                  ->orWhere(fn ($d) => $d->where('movementable_to_type', InventoryStore::class)->where('movementable_to_id', $almacen->id)
                    ->where('movementable_from_type', User::class));
            })
            ->where('created_at', '>=', $desde . ' 00:00:00')->where('created_at', '<=', $hasta . ' 23:59:59')
            ->with('inventory_item:id,name')->orderBy('created_at')->get();

        $nombres = User::whereIn('id', $movs->pluck('created_by')
            ->merge($movs->map(fn ($m) => $m->movementable_from_type === User::class ? $m->movementable_from_id : $m->movementable_to_id))->unique())
            ->pluck('name', 'id');

        $filas = [];
        $totales = [];
        foreach ($movs as $m) {
            $entrega = $m->movementable_from_type === InventoryStore::class;
            $tec = $entrega ? $m->movementable_to_id : $m->movementable_from_id;
            $filas[] = [
                'operador_id' => (int) $m->created_by,
                'operador' => $nombres[$m->created_by] ?? ('#' . $m->created_by),
                'tipo' => $entrega ? 'Entrega' : 'Devolución',
                'tecnico' => $nombres[$tec] ?? ('#' . $tec),
                'articulo' => $m->inventory_item->name ?? ('#' . $m->inventory_item_id),
                'cantidad' => (float) $m->quantity,
                'fecha' => $m->created_at->format('Y-m-d H:i'),
            ];
            $t = &$totales[$m->created_by];
            $t ??= ['operador_id' => (int) $m->created_by, 'operador' => $nombres[$m->created_by] ?? ('#' . $m->created_by), 'movimientos' => 0, 'entregado' => 0.0, 'devuelto' => 0.0];
            $t['movimientos']++;
            $t[$entrega ? 'entregado' : 'devuelto'] += (float) $m->quantity;
            unset($t);
        }

        return ['almacen_id' => $almacen->id, 'almacen' => $almacen->name, 'desde' => $desde, 'hasta' => $hasta,
            'filas' => $filas, 'totales' => array_values($totales)];
    }

    /** Almacenes de los que `$u` es responsable (miembro «responsable»); admin = todos. */
    public function almacenesDe(User $u)
    {
        if ($u->isAdmin()) {
            return InventoryStore::orderBy('name')->get();
        }

        return InventoryStore::whereIn('id', InventoryStoreMember::where('user_id', $u->id)->where('level', 'responsable')->pluck('inventory_store_id'))
            ->orderBy('name')->get();
    }

    /** Semana anterior completa (lunes a domingo) respecto a $ref. */
    public static function semanaPasada(?\DateTimeInterface $ref = null): array
    {
        $r = $ref ? \Carbon\Carbon::instance($ref) : now();
        $lun = $r->copy()->startOfWeek()->subWeek();

        return [$lun->toDateString(), $lun->copy()->addDays(6)->toDateString()];
    }

    /**
     * Por responsable (miembro «responsable» con correo): SOLO sus almacenes y solo los que tuvieron movimientos.
     * @return array<int, array{user: User, reportes: array}>
     */
    public function porResponsable(string $desde, string $hasta): array
    {
        $out = [];
        $resp = InventoryStoreMember::where('level', 'responsable')->with('user')->get()->groupBy('user_id');
        foreach ($resp as $uid => $miembros) {
            $user = $miembros->first()->user;
            if (! $user) {
                continue;
            }
            $reps = [];
            foreach (InventoryStore::whereIn('id', $miembros->pluck('inventory_store_id'))->get() as $s) {
                $r = $this->reporteAlmacen($s, $desde, $hasta);
                if ($r['filas']) {
                    $reps[] = $r;
                }
            }
            if ($reps) {
                $out[$uid] = ['user' => $user, 'reportes' => $reps];
            }
        }

        return $out;
    }

    public function html(array $reportes): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $h = '';
        foreach ($reportes as $r) {
            $h .= '<h3>' . $e($r['almacen']) . ' — ' . $e($r['desde']) . ' a ' . $e($r['hasta']) . '</h3><table border="1" cellpadding="4" cellspacing="0"><tr><th>Operador</th><th>Tipo</th><th>Técnico</th><th>Artículo</th><th>Cantidad</th><th>Fecha</th></tr>';
            foreach ($r['filas'] as $f) {
                $h .= '<tr><td>' . $e($f['operador']) . '</td><td>' . $f['tipo'] . '</td><td>' . $e($f['tecnico']) . '</td><td>' . $e($f['articulo']) . '</td><td>' . $f['cantidad'] . '</td><td>' . $f['fecha'] . '</td></tr>';
            }
            $h .= '</table><p><b>Total por operador</b></p><ul>';
            foreach ($r['totales'] as $t) {
                $h .= '<li>' . $e($t['operador']) . ': ' . $t['movimientos'] . ' movimientos, entregado ' . $t['entregado'] . ', devuelto ' . $t['devuelto'] . '</li>';
            }
            $h .= '</ul>';
        }

        return $h;
    }
}
