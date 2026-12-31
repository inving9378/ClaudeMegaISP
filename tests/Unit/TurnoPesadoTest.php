<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\TurnoPesado;

class TurnoPesadoTest extends TestCase
{
    private string $runtime;

    private string|false $turnoPrevio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->turnoPrevio = getenv('MEGAISP_TURNO_PESADO');
        putenv('MEGAISP_TURNO_PESADO');
        $this->runtime = sys_get_temp_dir() . '/turno-pesado-' . bin2hex(random_bytes(6));
        mkdir($this->runtime);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->runtime}/*"));
        rmdir($this->runtime);
        putenv($this->turnoPrevio === false ? 'MEGAISP_TURNO_PESADO' : "MEGAISP_TURNO_PESADO={$this->turnoPrevio}");
        parent::tearDown();
    }

    public function test_apagado_o_vencido_no_toma_nada(): void
    {
        $this->assertNull(TurnoPesado::tomar($this->runtime));

        file_put_contents("{$this->runtime}/modo-revision", time() - 1);
        $this->assertNull(TurnoPesado::tomar($this->runtime));
        $this->assertFileDoesNotExist("{$this->runtime}/pesado.lock");
    }

    public function test_activo_toma_el_turno_y_sus_subprocesos_no_lo_repiten(): void
    {
        file_put_contents("{$this->runtime}/modo-revision", time() + 60);

        $candado = TurnoPesado::tomar($this->runtime);

        $this->assertIsResource($candado);
        $this->assertFalse(flock(fopen("{$this->runtime}/pesado.lock", 'c'), LOCK_EX | LOCK_NB));
        $this->assertNull(TurnoPesado::tomar($this->runtime));
    }

    public function test_si_otro_tiene_el_turno_espera_hasta_el_tope_y_sigue(): void
    {
        file_put_contents("{$this->runtime}/modo-revision", time() + 60);
        $otro = fopen("{$this->runtime}/pesado.lock", 'c');
        flock($otro, LOCK_EX);

        $this->assertNull(TurnoPesado::tomar($this->runtime, 0));
    }
}
