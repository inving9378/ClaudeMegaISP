<?php

namespace Tests\Unit\Ensayo;

use App\Services\Ensayo\GuardaBaseEnsayo;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/** #1998 — el comando, con la conexión `ensayo` apuntada a la base de pruebas y datos sintéticos. */
class AnonimizarCommandTest extends BaseTestCase
{
    use CreatesApplication;

    private const TABLA = 'ens1998_cmd';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.ensayo' => config('database.connections.mysql')]);
        Schema::dropIfExists(self::TABLA);
        Schema::create(self::TABLA, function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('correo_extra');
        });
        DB::table(self::TABLA)->insert(['nombre' => 'Fulano', 'correo_extra' => 'olvidado@ejemplo.test']);
        config([
            'ensayo.huella_aprobada' => '',
            'ensayo.vaciar' => [],
            'ensayo.vaciar_patron' => null,
            'ensayo.columnas' => [self::TABLA => ['nombre' => 'persona']],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLA);
        DB::purge('ensayo');
        parent::tearDown();
    }

    private function fingirBaseDeEnsayo(): void
    {
        $this->app->instance(GuardaBaseEnsayo::class, new class extends GuardaBaseEnsayo {
            public function exigirNombre(?string $base): void {}

            public function exigir(ConnectionInterface $conexion): void {}
        });
    }

    private function nombre(): string
    {
        return DB::table(self::TABLA)->value('nombre');
    }

    public function test_aborta_si_la_base_no_termina_en_ensayo(): void
    {
        $this->artisan('ensayo:anonimizar', ['--dry-run' => true])
            ->expectsOutputToContain('ABORTADO')
            ->assertExitCode(1);
        $this->assertSame('Fulano', $this->nombre());
    }

    public function test_sin_lista_aprobada_no_escribe(): void
    {
        $this->fingirBaseDeEnsayo();

        $this->artisan('ensayo:anonimizar', ['--confirmar' => 'cualquiera'])
            ->expectsOutputToContain('no está aprobada')
            ->assertExitCode(1);
        $this->assertSame('Fulano', $this->nombre());
    }

    public function test_dry_run_cuenta_y_avisa_lo_que_queda_fuera_sin_escribir(): void
    {
        $this->fingirBaseDeEnsayo();

        $this->artisan('ensayo:anonimizar', ['--dry-run' => true, '--muestra' => 1])
            ->expectsOutputToContain('DRY-RUN')
            ->expectsOutputToContain('valores a sustituir: 1')
            ->expectsOutputToContain('fuera de la lista')
            ->doesntExpectOutputToContain('olvidado@ejemplo.test')
            ->assertExitCode(0);
        $this->assertSame('Fulano', $this->nombre());
    }

    public function test_la_lista_se_imprime_sin_abrir_la_base(): void
    {
        config(['database.connections.ensayo.database' => 'no_existe']);

        $this->artisan('ensayo:anonimizar', ['--lista' => true])
            ->expectsOutputToContain('SIN aprobar')
            ->assertExitCode(0);
    }
}
