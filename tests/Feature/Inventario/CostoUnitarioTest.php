<?php

namespace Tests\Feature\Inventario;

use App\Modules\Addons\Inventario\Services\CostoUnitarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** #2492 — costo vigente por fecha y permiso. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class CostoUnitarioTest extends TestCase
{
    use DatabaseTransactions;

    public function test_costo_vigente_por_fecha_y_sin_costo(): void
    {
        $s = new CostoUnitarioService();
        $id = 987654;
        $this->assertNull($s->costoVigenteA($id, '2026-01-10'));
        $s->registrar($id, 10, 'pieza', '2026-01-01', null, null);
        $s->registrar($id, 12.5, 'pieza', '2026-03-01', 'alza', null);
        $this->assertNull($s->costoVigenteA($id, '2025-12-31'));
        $this->assertSame(10.0, $s->costoVigenteA($id, '2026-02-15')['costo']);
        $this->assertSame(12.5, $s->costoVigenteA($id, '2026-03-01')['costo']);
        $this->assertSame(12.5, $s->costoVigenteA($id)['costo']);
        $this->assertCount(2, $s->historial($id));
    }

    public function test_permiso_existe_y_solo_lo_tienen_admin_y_desarrollador(): void
    {
        $p = Permission::where('name', 'inventario.ver_costos')->first();
        $this->assertNotNull($p);
        $roles = DB::table('role_has_permissions')->join('roles', 'roles.id', '=', 'role_id')
            ->where('permission_id', $p->id)->pluck('roles.name')->all();
        foreach ($roles as $r) {
            $this->assertContains($r, ['super-administrator', 'DESARROLLADOR']);
        }
    }
}
