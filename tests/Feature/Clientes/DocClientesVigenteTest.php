<?php

namespace Tests\Feature\Clientes;

use PHPUnit\Framework\TestCase;

/**
 * Item #3737: docs/modulos/clientes.md debe nombrar los controladores que existen, y solo esos.
 * Ejecutar: php artisan test tests/Feature/Clientes/DocClientesVigenteTest.php
 */
class DocClientesVigenteTest extends TestCase
{
    private function doc(): string
    {
        return file_get_contents(dirname(__DIR__, 3) . '/docs/modulos/clientes.md');
    }

    private function dir(): string
    {
        return dirname(__DIR__, 3) . '/app/Modules/Core/Clientes/Controllers';
    }

    public function test_cada_controlador_citado_existe(): void
    {
        preg_match_all('/`((?:Helpers\/)?\w+Controller)`/', $this->doc(), $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $c) {
            $this->assertFileExists($this->dir() . '/' . $c . '.php', "El doc cita $c y no existe");
        }
    }

    public function test_cada_controlador_existente_esta_en_el_doc(): void
    {
        $doc = $this->doc();
        $archivos = array_merge(glob($this->dir() . '/*Controller.php'), glob($this->dir() . '/Helpers/*Controller.php'));
        $this->assertGreaterThanOrEqual(32, count($archivos));
        foreach ($archivos as $f) {
            $this->assertStringContainsString(basename($f, '.php'), $doc, basename($f) . ' falta en el doc');
        }
    }
}
