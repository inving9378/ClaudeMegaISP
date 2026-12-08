<?php

namespace Tests\Feature\CobranzaBlaster;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/**
 * La migración de campañas fijas/temporales y Sandbox quita la llave de `cobranza_llamadas.client_id`
 * para dejarlo vacío. En prod solo se entra con versiones: si esa llave no estuviera, un `migrate`
 * que se cae a medias no tendría arreglo. Se revisa que corra de ida y de vuelta con la llave y
 * sin ella, y que no agregue la llave donde no estaba.
 *
 * Cambia la estructura de las tablas de Campañas: correr SOLO por nombre contra megaisp_test. Al
 * final deja la base como estaba (con la llave y la migración aplicada).
 */
class MigracionCampanasSinLlaveTest extends TestCase
{
    use CreatesApplication;

    private const LLAVE = 'cobranza_llamadas_client_id_foreign';

    private function migracion(): object
    {
        return require base_path('app/Modules/Addons/CobranzaBlaster/migrations/2026_12_04_180000_campanas_fijas_temporales_y_sandbox.php');
    }

    private function tieneLlave(): bool
    {
        return DB::selectOne(
            "SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cobranza_llamadas' AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [self::LLAVE]
        )->n > 0;
    }

    private function clienteAceptaVacio(): bool
    {
        return DB::selectOne(
            "SELECT IS_NULLABLE AS v FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cobranza_llamadas' AND COLUMN_NAME = 'client_id'"
        )->v === 'YES';
    }

    private function ponerLlave(): void
    {
        Schema::table('cobranza_llamadas', fn (Blueprint $t) => $t->foreign('client_id', self::LLAVE)->references('id')->on('clients')->cascadeOnDelete());
    }

    public function test_corre_de_ida_y_de_vuelta_con_la_llave_y_sin_ella(): void
    {
        $this->assertStringEndsWith('_test', DB::getDatabaseName());
        if (! Schema::hasTable('cobranza_llamadas') || ! Schema::hasColumn('cobranza_llamadas', 'prueba')) {
            $this->markTestSkipped('La base de pruebas no tiene la migración aplicada.');
        }
        $m = $this->migracion();
        $this->assertTrue($m::tieneLlave('cobranza_llamadas', self::LLAVE), 'la base de pruebas trae la llave');

        try {
            // Con la llave (lo normal): de vuelta y de ida, y la llave se queda.
            $m->down();
            $this->assertFalse(Schema::hasColumn('cobranza_llamadas', 'prueba'));
            $this->assertTrue($this->tieneLlave());
            $this->assertFalse($this->clienteAceptaVacio());
            $m->up();
            $this->assertTrue(Schema::hasColumn('cobranza_llamadas', 'prueba'));
            $this->assertTrue($this->tieneLlave());
            $this->assertTrue($this->clienteAceptaVacio());

            // Sin la llave: no se cae, y no la agrega.
            $m->down();
            Schema::table('cobranza_llamadas', fn (Blueprint $t) => $t->dropForeign(self::LLAVE));
            $this->assertFalse($m::tieneLlave('cobranza_llamadas', self::LLAVE));
            $m->up();
            $this->assertTrue(Schema::hasColumn('cobranza_llamadas', 'prueba'));
            $this->assertTrue(Schema::hasColumn('cobranza_llamadas', 'sandbox_contacto_id'));
            $this->assertTrue(Schema::hasTable('cobranza_campana_clientes'));
            $this->assertTrue($this->clienteAceptaVacio());
            $this->assertFalse($this->tieneLlave(), 'no pone la llave donde no estaba');
            $m->down();
            $this->assertFalse(Schema::hasColumn('cobranza_llamadas', 'prueba'));
            $this->assertFalse($this->clienteAceptaVacio());
            $this->assertFalse($this->tieneLlave());
        } finally {
            // La base queda como estaba: migración aplicada y con la llave.
            if (Schema::hasColumn('cobranza_llamadas', 'prueba')) {
                if (! $this->tieneLlave()) {
                    $this->ponerLlave();
                }
            } else {
                if (! $this->tieneLlave()) {
                    $this->ponerLlave();
                }
                $m->up();
            }
        }
        $this->assertTrue(Schema::hasColumn('cobranza_llamadas', 'prueba'));
        $this->assertTrue($this->tieneLlave());
    }
}
