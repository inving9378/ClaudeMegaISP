<?php

namespace Tests\Unit;

use App\Services\Rama\ReporteImpactoService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Item #2799 — reporte de impacto de una rama. Sin base de datos: arma un repo git temporal. */
class ReporteImpactoRamaTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/impacto-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/routes', 0777, true);
        mkdir($this->dir . '/database/migrations', 0777, true);
        mkdir($this->dir . '/config', 0777, true);
        mkdir($this->dir . '/app/Modules/Addons/Ventas', 0777, true);
        mkdir($this->dir . '/deploy', 0777, true);
        file_put_contents($this->dir . '/routes/web.php', "<?php\nRoute::get('/a', fn() => 1);\n");
        file_put_contents($this->dir . '/config/x.php', "<?php\nreturn [];\n");
        file_put_contents($this->dir . '/deploy/release-retenidos.txt', "# nada\n");
        $this->g('init', '-q', '-b', 'main');
        $this->g('add', '.');
        $this->g('commit', '-qm', 'base');
        $this->g('checkout', '-q', '-b', 'henry/prueba');
        file_put_contents($this->dir . '/database/migrations/2026_01_01_000001_aditiva.php',
            "<?php\nreturn new class { public function up(): void { Schema::table('t', function (\$t) { \$t->string('c')->nullable(); }); } public function down(): void { Schema::dropColumns('t', ['c']); } };\n");
        file_put_contents($this->dir . '/database/migrations/2026_01_01_000002_destructiva.php',
            "<?php\nreturn new class { public function up(): void { Schema::table('t', function (\$t) { \$t->dropColumn('c'); }); } public function down(): void {} };\n");
        file_put_contents($this->dir . '/routes/web.php', "<?php\nRoute::get('/b', fn() => 1);\n");
        file_put_contents($this->dir . '/app/Modules/Addons/Ventas/C.php',
            "<?php\n\$u->syncRoles(['x']);\nPermission::create(['name' => 'p']);\n\$x = env('ALGO');\n");
        file_put_contents($this->dir . '/config/x.php', "<?php\nreturn ['k' => env('NUEVA_CLAVE')];\n");
        $this->g('add', '.');
        $this->g('commit', '-qm', 'rama');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->dir]))->run();
        parent::tearDown();
    }

    private function g(string ...$a): void
    {
        $p = new Process(array_merge(['git', '-C', $this->dir, '-c', 'user.name=t', '-c', 'user.email=t@t'], $a));
        $p->mustRun();
    }

    public function test_clasifica_migraciones_y_alerta_permisos(): void
    {
        $r = (new ReporteImpactoService($this->dir))->generar('henry/prueba');
        $tipos = array_column($r['migraciones'], 'tipo', 'archivo');
        $this->assertSame('aditiva', $tipos['database/migrations/2026_01_01_000001_aditiva.php']);
        $this->assertSame('destructiva', $tipos['database/migrations/2026_01_01_000002_destructiva.php']);
        $this->assertNotEmpty($r['permisos']['alertas']);
        $this->assertNotEmpty($r['permisos']['crean']);
        $this->assertArrayHasKey('app/Modules/Addons/Ventas', $r['archivos']['por_modulo']);
    }

    public function test_rutas_env_y_choques(): void
    {
        $r = (new ReporteImpactoService($this->dir))->generar('henry/prueba');
        $this->assertCount(1, $r['rutas']['nuevas']);
        $this->assertCount(1, $r['rutas']['quitadas']);
        $this->assertArrayHasKey('NUEVA_CLAVE', $r['produccion']['env_nuevas']);
        $this->assertNotEmpty($r['produccion']['env_fuera_de_config']);
        $this->assertSame([], $r['choques']['conflictos_main']);
    }

    public function test_salida_markdown_y_html(): void
    {
        $s = new ReporteImpactoService($this->dir);
        $r = $s->generar('henry/prueba');
        $this->assertStringContainsString('## 6. Lo que podría afectar a producción', $s->markdown($r));
        $this->assertStringContainsString('<pre>', $s->html($r));
        $this->assertFalse($s->existeRama('no/existe'));
    }
}
