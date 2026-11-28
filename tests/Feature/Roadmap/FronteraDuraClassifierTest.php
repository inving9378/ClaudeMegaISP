<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\FronteraDuraClassifier;
use PHPUnit\Framework\TestCase;

/**
 * #1804 — Clasificador de frontera dura (#1802). Determinista: sin BD ni red.
 * Correr por nombre de archivo, nunca el directorio.
 */
class FronteraDuraClassifierTest extends TestCase
{
    private function c(array $rutas, string $texto): array
    {
        return (new FronteraDuraClassifier())->clasificar($rutas, $texto);
    }

    public function test_caso_limpio_no_es_frontera(): void
    {
        $r = $this->c(['resources/js/components/Boton.vue', 'app/Modules/Addons/Roadmap/Support/Algo.php'], 'Cambiar el color del botón de la lista');
        $this->assertFalse($r['frontera']);
        $this->assertSame([], $r['motivos']);
    }

    public function test_rutas_sensibles_son_frontera(): void
    {
        foreach ([
            'app/Services/PagoService.php', 'app/Modules/Addons/Billing/X.php',
            'app/Services/Security/PasswordService.php', 'deploy/circuito/algo.sh', '.env', 'config/.env.example',
        ] as $ruta) {
            $r = $this->c([$ruta], 'ajuste menor');
            $this->assertTrue($r['frontera'], "debía ser frontera: {$ruta}");
            $this->assertNotEmpty($r['motivos']);
        }
    }

    public function test_palabras_clave_del_texto_son_frontera(): void
    {
        foreach (['Cambiar el cobro mensual', 'Rotar el token', 'Subir a producción', 'borrar filas viejas', 'DROP de la tabla', 'exportar datos de clientes'] as $t) {
            $this->assertTrue($this->c(['resources/js/a.vue'], $t)['frontera'], "debía ser frontera: {$t}");
        }
    }

    public function test_palabra_anclada_no_dispara_por_subcadena(): void
    {
        // "producto" y "pagos" distintos de "prod"/"pago" completos: no deben coincidir como palabra.
        $r = $this->c(['resources/js/a.vue'], 'Mostrar el producto en la tarjeta');
        $this->assertFalse($r['frontera']);
    }

    public function test_entrada_vacia_es_frontera_por_duda(): void
    {
        $r = $this->c([], '');
        $this->assertTrue($r['frontera']);
        $this->assertStringContainsString('ante la duda', $r['motivos'][0]);
    }

    public function test_migracion_ilegible_es_frontera_y_motivos_sin_duplicar(): void
    {
        $r = $this->c(['database/migrations/no_existe_x.php'], 'ajuste');
        $this->assertTrue($r['frontera']);
        $r2 = $this->c([], 'cobro cobro cobro');
        $this->assertSame(count($r2['motivos']), count(array_unique($r2['motivos'])));
    }

    public function test_migracion_destructiva_solo_en_up(): void
    {
        $dir = sys_get_temp_dir() . '/fd_' . uniqid() . '/migrations';
        mkdir($dir, 0777, true);
        $ok = "$dir/a.php";
        $mal = "$dir/b.php";
        file_put_contents($ok, '<?php function up(){ Schema::create("t"); } function down(){ Schema::dropIfExists("t"); }');
        file_put_contents($mal, '<?php function up(){ Schema::dropIfExists("t"); } function down(){}');

        $this->assertFalse($this->c([$ok], 'agregar tabla')['frontera']);
        $this->assertTrue($this->c([$mal], 'agregar tabla')['frontera']);

        unlink($ok); unlink($mal); rmdir($dir); rmdir(dirname($dir));
    }
}
