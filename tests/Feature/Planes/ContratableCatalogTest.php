<?php

namespace Tests\Feature\Planes;

use App\Models\Contratable\ContratableService;
use App\Modules\Addons\Planes\Controllers\ContratableCatalogController;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\CreatesApplication;

/**
 * #3683 — Reglas del catálogo de servicios contratables: rangos de paquetes, módulo de lista fija
 * y baja con cascada. Se llama al controlador directo (sin HTTP) dentro de una transacción que se deshace.
 */
class ContratableCatalogTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        ContratableService::query()->delete();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function payload(array $packages, string $modulo = 'flotas'): array
    {
        return [
            'module_key' => $modulo, 'nombre' => 'Servicio de prueba', 'meses_prueba' => 1,
            'iva_porcentaje' => 16, 'packages' => $packages,
        ];
    }

    private function paq(string $n, int $min, ?int $max, float $precio = 100): array
    {
        return ['nombre' => $n, 'rango_min' => $min, 'rango_max' => $max, 'precio' => $precio];
    }

    private function guardar(array $data, ?int $id = null)
    {
        $c = new ContratableCatalogController();
        $req = Request::create('/x', 'POST', $data);

        return $id ? $c->update($req, $id) : $c->store($req);
    }

    private function rechaza(array $data, string $campo): void
    {
        try {
            $this->guardar($data);
            $this->fail('Debió rechazar el payload.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campo, $e->errors());
        }
        $this->assertSame(0, ContratableService::count());
    }

    public function test_rangos_validos_se_guardan_con_abierto_al_final(): void
    {
        $r = $this->guardar($this->payload([
            $this->paq('Grande', 11, null), $this->paq('Chico', 1, 10),
        ]));
        $this->assertSame(201, $r->getStatusCode());
        $s = ContratableService::first();
        $this->assertSame('vehiculos', $s->metrica);
        $this->assertSame(2, $s->packages()->count());
    }

    public function test_rangos_solapados_se_rechazan(): void
    {
        $this->rechaza($this->payload([$this->paq('A', 1, 10), $this->paq('B', 10, 20)]), 'packages');
    }

    public function test_dos_paquetes_abiertos_se_rechazan(): void
    {
        $this->rechaza($this->payload([$this->paq('A', 1, null), $this->paq('B', 5, null)]), 'packages');
    }

    public function test_el_abierto_debe_ser_el_de_mayor_rango(): void
    {
        $this->rechaza($this->payload([$this->paq('A', 1, null), $this->paq('B', 5, 9)]), 'packages');
    }

    public function test_rango_max_menor_que_min_se_rechaza(): void
    {
        $this->rechaza($this->payload([$this->paq('A', 5, 3)]), 'packages.0.rango_max');
    }

    public function test_modulo_fuera_de_la_lista_fija_se_rechaza(): void
    {
        $this->rechaza($this->payload([$this->paq('A', 1, null)], 'inventado'), 'module_key');
    }

    public function test_editar_reescribe_los_paquetes(): void
    {
        $this->guardar($this->payload([$this->paq('A', 1, 5), $this->paq('B', 6, null)]));
        $id = ContratableService::first()->id;
        $this->guardar($this->payload([$this->paq('Unico', 1, null, 50)]), $id);
        $nombres = ContratableService::find($id)->packages()->pluck('nombre')->all();
        $this->assertSame(['Unico'], $nombres);
    }

    public function test_baja_oculta_el_servicio_y_el_borrado_fisico_cascadea_paquetes(): void
    {
        $this->guardar($this->payload([$this->paq('A', 1, 5), $this->paq('B', 6, null)]));
        $id = ContratableService::first()->id;
        $paquetes = fn () => DB::table('contratable_packages')->where('contratable_service_id', $id)->count();
        $this->assertSame(2, $paquetes());

        // La baja del controlador es lógica (SoftDeletes): el servicio desaparece del catálogo.
        (new ContratableCatalogController())->destroy($id);
        $this->assertNull(ContratableService::find($id));
        $this->assertNotNull(ContratableService::withTrashed()->find($id));

        // El borrado físico sí cascadea por FK a los paquetes.
        ContratableService::withTrashed()->find($id)->forceDelete();
        $this->assertSame(0, $paquetes());
    }
}
