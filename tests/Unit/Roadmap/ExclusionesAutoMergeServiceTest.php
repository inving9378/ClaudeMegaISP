<?php

namespace Tests\Unit\Roadmap;

use App\Modules\Addons\Roadmap\Services\ExclusionesAutoMergeService;
use PHPUnit\Framework\TestCase;

/** #3576 — filtro de exclusiones del mezclador automático para nivel B (datos genéricos). */
class ExclusionesAutoMergeServiceTest extends TestCase
{
    private function motivo(array $archivos, array $agregadas = []): ?string
    {
        return (new ExclusionesAutoMergeService())->motivoDeDiff($archivos, $agregadas);
    }

    public function test_cambio_limpio_pasa(): void
    {
        $this->assertNull($this->motivo(['app/Foo.php', 'tests/FooTest.php'], ['app/Foo.php' => "return 1;\n"]));
    }

    public function test_route_permission_se_retiene(): void
    {
        $this->assertNotNull($this->motivo(['config/route_permission.php']));
    }

    public function test_permisos_en_codigo_se_retienen_pero_no_en_tests(): void
    {
        $this->assertNotNull($this->motivo(['app/X.php'], ['app/X.php' => '$u->givePermissionTo("x");']));
        $this->assertNull($this->motivo(['tests/XTest.php'], ['tests/XTest.php' => '$u->givePermissionTo("x");']));
    }

    public function test_rutas_de_dinero_y_env_y_services(): void
    {
        $this->assertNotNull($this->motivo(['app/Modules/Addons/Billing/routes.php']));
        $this->assertNotNull($this->motivo(['routes/web.php'], ['routes/web.php' => "Route::get('/openpay', fn() => 1);\n"]));
        $this->assertNull($this->motivo(['routes/web.php'], ['routes/web.php' => "Route::get('/otra', fn() => 1);\n"]));
        $this->assertNotNull($this->motivo(['.env.example']));
        $this->assertNotNull($this->motivo(['config/services.php']));
    }

    public function test_migracion_destructiva_se_retiene_aditiva_pasa(): void
    {
        $m = 'database/migrations/2026_01_01_000000_x.php';
        $this->assertNotNull($this->motivo([$m], [$m => '$t->dropColumn("a");']));
        $this->assertNotNull($this->motivo([$m], [$m => '$t->string("a")->nullable()->change();']));
        $this->assertNull($this->motivo([$m], [$m => '$t->string("a")->nullable();' . "\n" . 'public function down() { $t->dropColumn("a"); }']));
    }
}
