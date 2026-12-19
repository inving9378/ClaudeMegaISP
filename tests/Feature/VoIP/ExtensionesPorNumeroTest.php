<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 19-dic: el listado de Extensiones y la lista para elegir miembros de un grupo se ordenaban por el número como
 * texto: con números de distinto largo, «990» salía después de «8810». Van de menor a mayor, igual que los
 * miembros de los grupos (18-dic). ps_endpoints es TEMPORARY en la base de pruebas; números sintéticos.
 */
class ExtensionesPorNumeroTest extends TestCase
{
    private const NUMEROS = ['8810', '990', '88010', '8802'];

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', (string) $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE ps_endpoints (id VARCHAR(40) PRIMARY KEY)');
        DB::connection('asterisk_rt')->table('ps_endpoints')->insert([['id' => '990'], ['id' => '8802']]);

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\User::findOrFail($id));

        DB::table('voip_extensiones')->whereIn('numero', self::NUMEROS)->delete();
        foreach (self::NUMEROS as $numero) {
            Extension::create(['numero' => $numero, 'nombre' => "Prueba {$numero}", 'secret' => Str::random(16)]);
        }
    }

    protected function tearDown(): void
    {
        DB::connection('asterisk_rt')->statement('DROP TEMPORARY TABLE IF EXISTS ps_endpoints');
        parent::tearDown();
    }

    public function test_el_listado_de_extensiones_va_de_menor_a_mayor(): void
    {
        $json = $this->getJson('/voip/extensiones/data')->assertOk()->json();

        $this->assertTrue(array_is_list($json), 'la pantalla espera una lista');
        $filas = collect($json)->whereIn('numero', self::NUMEROS)->values();
        $this->assertSame(['990', '8802', '8810', '88010'], $filas->pluck('numero')->all());
        // Cada fila sigue con sus propios datos.
        $this->assertSame(['990' => true, '8802' => true, '8810' => false, '88010' => false], $filas->pluck('en_asterisk', 'numero')->all());
        $this->assertSame('Prueba 990', $filas[0]['nombre']);
    }

    public function test_la_lista_para_elegir_miembros_de_un_grupo_va_de_menor_a_mayor(): void
    {
        $json = $this->getJson('/voip/grupos-timbrado/extensiones-disponibles')->assertOk()->json();

        $this->assertTrue(array_is_list($json), 'la pantalla espera una lista');
        $filas = collect($json)->whereIn('numero', self::NUMEROS)->values();
        $this->assertSame(['990', '8802', '8810', '88010'], $filas->pluck('numero')->all());
        $this->assertEqualsCanonicalizing(['id', 'numero', 'nombre'], array_keys($filas[0]));
    }
}
