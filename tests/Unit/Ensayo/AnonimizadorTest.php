<?php

namespace Tests\Unit\Ensayo;

use App\Services\Ensayo\Anonimizador;
use App\Services\Ensayo\GuardaBaseEnsayo;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\CreatesApplication;

/**
 * #1998 — con datos sintéticos, en tablas propias de la base de pruebas (sin migrate:fresh).
 * La base de pruebas no termina en `_ensayo`, así que aquí se sustituye la guarda; la guarda
 * real se prueba en GuardaBaseEnsayoTest y en AnonimizarCommandTest.
 */
class AnonimizadorTest extends BaseTestCase
{
    use CreatesApplication;

    private const PERSONAS = 'ens1998_personas';
    private const BITACORA = 'ens1998_bitacora';
    private const RESPALDO = 'ens1998_respaldo_x';

    protected function setUp(): void
    {
        parent::setUp();
        $this->soltar();

        Schema::create(self::PERSONAS, function (Blueprint $t) {
            $t->id();
            $t->string('nombre')->nullable();
            $t->string('correo')->nullable();
            $t->string('telefono')->nullable();
            $t->string('usuario')->nullable()->unique();
            $t->string('corto', 6)->nullable();
            $t->string('foto')->nullable();
            $t->string('clave');
            $t->date('nacimiento')->nullable();
            $t->json('extra')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
        });
        foreach ([self::BITACORA, self::RESPALDO] as $tabla) {
            Schema::create($tabla, function (Blueprint $t) {
                $t->id();
                $t->string('detalle');
            });
            DB::table($tabla)->insert([['detalle' => 'uno'], ['detalle' => 'dos']]);
        }

        $fila = ['correo' => 'demo@ejemplo.test', 'telefono' => '0000000001', 'corto' => 'abc', 'foto' => 'x.jpg',
            'clave' => 'secreta', 'nacimiento' => '2000-02-03', 'extra' => '{"a":"b"}', 'lat' => 10.5];
        DB::table(self::PERSONAS)->insert([
            $fila + ['nombre' => 'Fulano', 'usuario' => 'demo-uno'],
            array_merge($fila, ['nombre' => ' FULANO ', 'usuario' => 'demo-dos']),
            array_merge($fila, ['nombre' => '', 'usuario' => null, 'correo' => null]),
        ]);
    }

    protected function tearDown(): void
    {
        $this->soltar();
        parent::tearDown();
    }

    private function soltar(): void
    {
        foreach ([self::PERSONAS, self::BITACORA, self::RESPALDO] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }

    private function anonimizador(array $lista = [], ?GuardaBaseEnsayo $guarda = null): Anonimizador
    {
        $guarda ??= new class extends GuardaBaseEnsayo {
            public function exigir(ConnectionInterface $conexion): void {}
        };

        return new Anonimizador($guarda, $lista + [
            'vaciar' => [self::BITACORA, 'ens1998_no_existe'],
            'vaciar_patron' => '/^ens1998_respaldo_/',
            'columnas' => [self::PERSONAS => [
                'nombre' => 'persona', 'correo' => 'correo', 'telefono' => 'telefono', 'usuario' => 'usuario',
                'corto' => 'persona', 'foto' => 'nulo', 'clave' => 'nulo', 'nacimiento' => 'fecha', 'extra' => 'json',
                'no_existe' => 'texto',
            ]],
            'conservar' => [],
        ], 'sal-de-prueba');
    }

    public function test_el_plan_cuenta_sin_escribir(): void
    {
        $antes = DB::table(self::PERSONAS)->get()->toJson();
        $plan = $this->anonimizador()->plan(DB::connection());

        $this->assertSame([self::BITACORA => 2, self::RESPALDO => 2], $plan['vaciar']);
        $filas = array_column($plan['columnas'], 'filas', 'columna');
        $this->assertSame(2, $filas['correo']);
        $this->assertSame(3, $filas['clave']);
        $this->assertContains('ens1998_no_existe', $plan['ausentes']);
        $this->assertContains(self::PERSONAS . '.no_existe', $plan['ausentes']);
        $this->assertSame($antes, DB::table(self::PERSONAS)->get()->toJson());
        $this->assertSame(2, DB::table(self::BITACORA)->count());
    }

    public function test_aplicar_sustituye_de_forma_determinista_y_conserva_lo_demas(): void
    {
        $this->anonimizador()->aplicar(DB::connection());
        [$a, $b, $c] = DB::table(self::PERSONAS)->orderBy('id')->get()->all();

        $this->assertStringStartsWith('Persona ', $a->nombre);
        $this->assertSame($a->nombre, $b->nombre, 'mismo original (normalizado) = mismo falso');
        $this->assertStringEndsWith('@ejemplo.invalid', $a->correo);
        $this->assertMatchesRegularExpression('/^55\d{8}$/', $a->telefono);
        $this->assertNotSame($a->usuario, $b->usuario);
        $this->assertSame(6, strlen($a->corto));
        $this->assertNull($a->foto);
        $this->assertSame('', $a->clave, 'columna NOT NULL: se vacía');
        $this->assertSame('1990-01-01', $a->nacimiento);
        $this->assertSame('{}', str_replace(' ', '', $a->extra));
        $this->assertSame('10.5000000', $a->lat);
        $this->assertSame('', $c->nombre);
        $this->assertNull($c->correo);
        $this->assertNull($c->usuario);
        $this->assertSame(0, DB::table(self::BITACORA)->count());
        $this->assertSame(0, DB::table(self::RESPALDO)->count());
    }

    public function test_con_la_guarda_real_no_escribe_en_una_base_que_no_es_de_ensayo(): void
    {
        try {
            $this->anonimizador([], new GuardaBaseEnsayo())->aplicar(DB::connection());
            $this->fail('Debió abortar.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ABORTADO', $e->getMessage());
        }

        $this->assertSame(2, DB::table(self::BITACORA)->count());
        $this->assertSame('Fulano', DB::table(self::PERSONAS)->orderBy('id')->value('nombre'));
    }

    public function test_la_huella_cambia_con_la_lista(): void
    {
        $this->assertNotSame(
            $this->anonimizador()->huella(),
            $this->anonimizador(['vaciar' => [self::BITACORA]])->huella()
        );
    }

    public function test_la_lista_real_solo_usa_metodos_conocidos(): void
    {
        foreach (config('ensayo.columnas') as $tabla => $columnas) {
            foreach ($columnas as $columna => $metodo) {
                $this->assertContains($metodo, Anonimizador::metodos(), "{$tabla}.{$columna}");
            }
        }
    }
}
