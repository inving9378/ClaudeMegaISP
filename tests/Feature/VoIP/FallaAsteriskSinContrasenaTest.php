<?php

namespace Tests\Feature\VoIP;

use App\Models\User;
use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Core\Voice\AmiClient;
use App\Modules\Core\Voice\VoiceGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * 24-dic: si la base de Asterisk no aceptaba el alta de una extensión, el aviso de la pantalla y el log traían la
 * consulta SQL con sus valores, y uno de ellos es la contraseña SIP. La base de Asterisk es una temporal a la que
 * le faltan columnas (así falla siempre); nada llega a la de verdad. Datos sintéticos.
 */
class FallaAsteriskSinContrasenaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const CLAVE = 'clave-sintetica-2026';

    private array $log = [];

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE ps_aors (id VARCHAR(40) PRIMARY KEY, contact VARCHAR(200), max_contacts INT, remove_existing VARCHAR(5), qualify_frequency INT)');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE ps_endpoints (id VARCHAR(40) PRIMARY KEY)');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE ps_auths (id VARCHAR(40) PRIMARY KEY)');
        Log::listen(function ($m) { $this->log[] = $m->message; });
    }

    protected function tearDown(): void
    {
        foreach (['ps_aors', 'ps_endpoints', 'ps_auths'] as $tabla) {
            DB::connection('asterisk_rt')->statement("DROP TEMPORARY TABLE IF EXISTS {$tabla}");
        }
        parent::tearDown();
    }

    private function assertLimpio(string $texto): void
    {
        $this->assertStringNotContainsString(self::CLAVE, $texto);
        $this->assertStringNotContainsStringIgnoringCase('insert into', $texto);
        $this->assertStringNotContainsString('SQL', $texto);
        $this->assertStringContainsString('base de datos de Asterisk', $texto);
    }

    public function test_ni_el_aviso_ni_el_log_llevan_la_contrasena_de_la_extension(): void
    {
        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));
        $numero = '19' . random_int(10, 99);
        DB::table('voip_extensiones')->where('numero', $numero)->delete();
        $ext = Extension::create(['numero' => $numero, 'nombre' => 'Aparato', 'secret' => self::CLAVE, 'activo' => false, 'es_webrtc' => false]);

        $error = $this->postJson("/voip/extensiones/{$ext->id}/provisionar")->assertStatus(500)->json('error');
        $this->assertLimpio($error);
        $this->assertStringContainsString('1054', $error, 'el código deja saber qué pasó');
        $this->assertNull($ext->fresh()->provisionado_at);

        // El interruptor «Activa» pasa por el mismo lugar.
        $aviso = $this->patchJson("/voip/extensiones/{$ext->id}/toggle")->assertOk()->json('warning');
        $this->assertLimpio($aviso);

        $lineas = array_values(array_filter($this->log, fn ($l) => str_contains($l, $numero)));
        $this->assertCount(2, $lineas);
        array_map($this->assertLimpio(...), $lineas);
    }

    /** La línea de Campañas escribe su contraseña por su lado (VoiceGateway): lo mismo. */
    public function test_la_linea_de_campanas_tampoco(): void
    {
        config([
            'voip.trunk_endpoint_id' => 'troncal-prueba', 'voip.trunk_auth_id' => 'troncal-prueba-auth',
            'voip.trunk_aor_id' => 'troncal-prueba', 'voip.trunk_context' => 'from-prueba',
            'voip.reserved_trunk_ids' => [], 'voip.reserved_extension_range' => [0, -1],
        ]);
        $linea = new VoiceGateway(new class extends AmiClient {
            public function action(string $action, bool $readAll = false): string
            {
                throw new \LogicException('Esta prueba no habla con Asterisk.');
            }
        });

        try {
            $linea->configureTrunk(['host' => 'proveedor-de-prueba.invalid', 'port' => 5060, 'username' => 'cuenta', 'secret' => self::CLAVE]);
            $this->fail('Con la tabla incompleta tenía que fallar.');
        } catch (\RuntimeException $e) {
            for ($x = $e; $x; $x = $x->getPrevious()) {
                $this->assertLimpio($x->getMessage());
            }
        }
    }
}
