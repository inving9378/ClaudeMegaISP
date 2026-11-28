<?php

namespace Tests\Unit\Ensayo;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** #1998 — solo las guardas del script de copia; no abre ninguna base. */
class PoblarBdEnsayoTest extends TestCase
{
    private function correr(array $entorno, array $argumentos = []): Process
    {
        $proceso = new Process(
            array_merge(['bash', dirname(__DIR__, 3) . '/deploy/ensayo/poblar-bd-ensayo.sh'], $argumentos),
            null,
            $entorno + [
                'ENSAYO_PRUEBA_ORIGEN' => 'demo', 'ENSAYO_PRUEBA_ORIGEN_HOST' => '127.0.0.1',
                'ENSAYO_PRUEBA_DESTINO' => 'demo_ensayo', 'ENSAYO_PRUEBA_DESTINO_HOST' => 'localhost',
                'ENSAYO_PRUEBA_SOLO_GUARDAS' => '1',
            ]
        );
        $proceso->run();

        return $proceso;
    }

    public function test_pasa_con_destino_de_ensayo_local(): void
    {
        $this->assertSame(0, $this->correr([])->getExitCode());
    }

    public function test_aborta_en_destinos_u_origenes_no_permitidos(): void
    {
        $casos = [
            ['ENSAYO_PRUEBA_DESTINO' => 'demo'],
            ['ENSAYO_PRUEBA_DESTINO' => 'demo_test'],
            ['ENSAYO_PRUEBA_DESTINO' => 'demo; drop_ensayo'],
            ['ENSAYO_PRUEBA_ORIGEN' => 'demo_ensayo'],
            ['ENSAYO_PRUEBA_ORIGEN_HOST' => '192.0.2.10'],
            ['ENSAYO_PRUEBA_DESTINO_HOST' => '192.0.2.10'],
        ];
        foreach ($casos as $caso) {
            $proceso = $this->correr($caso);
            $this->assertSame(1, $proceso->getExitCode(), json_encode($caso));
            $this->assertStringContainsString('ABORTADO', $proceso->getErrorOutput());
        }
    }

    public function test_rechaza_opciones_desconocidas(): void
    {
        $this->assertSame(1, $this->correr([], ['--borrar'])->getExitCode());
    }
}
