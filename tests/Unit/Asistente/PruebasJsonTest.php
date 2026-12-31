<?php

namespace Tests\Unit\Asistente;

use PHPUnit\Framework\TestCase;

/**
 * Chequeo estructural de la batería de JARVIS (resources/asistente/pruebas.json). No corre la IA:
 * eso lo hace una persona con `php artisan asistente:evaluar`.
 */
class PruebasJsonTest extends TestCase
{
    private function config(): array
    {
        $raw = file_get_contents(dirname(__DIR__, 3) . '/resources/asistente/pruebas.json');
        $cfg = json_decode($raw, true);
        $this->assertIsArray($cfg, 'pruebas.json debe ser JSON válido: ' . json_last_error_msg());
        $this->assertNotEmpty($cfg['pruebas'] ?? []);

        return $cfg;
    }

    /** Nombres de herramienta declarados en RegistroHerramientas::CLASES (leídos del código fuente). */
    private function herramientas(): array
    {
        $dir = dirname(__DIR__, 3) . '/app/Services/Asistente';
        $src = file_get_contents($dir . '/RegistroHerramientas.php');
        preg_match('/const CLASES = \[(.*?)\];/s', $src, $m);
        preg_match_all('/Herramientas\\\\(\w+)::class/', $m[1], $clases);
        $nombres = [];
        foreach ($clases[1] as $clase) {
            $php = file_get_contents("$dir/Herramientas/$clase.php");
            $this->assertSame(1, preg_match("/function nombre\(\)[^{]*\{\s*return '(\w+)';/", $php, $n), "$clase sin nombre()");
            $nombres[] = $n[1];
        }

        return $nombres;
    }

    public function test_ids_unicos_y_campos_basicos(): void
    {
        $ids = [];
        foreach ($this->config()['pruebas'] as $p) {
            $this->assertNotEmpty($p['id'] ?? null, 'prueba sin id');
            $this->assertNotContains($p['id'], $ids, "id repetido {$p['id']}");
            $ids[] = $p['id'];
            $this->assertNotEmpty($p['turnos'] ?? null, "{$p['id']} sin turnos");
        }
    }

    public function test_las_herramientas_nombradas_existen(): void
    {
        $existen = $this->herramientas();
        foreach ($this->config()['pruebas'] as $p) {
            $nombradas = array_merge($p['usa_alguna'] ?? [], $p['no_usa'] ?? [], isset($p['accion']) ? [$p['accion']] : []);
            foreach ($nombradas as $h) {
                $this->assertContains($h, $existen, "{$p['id']} nombra la herramienta inexistente «$h»");
            }
        }
    }

    public function test_cada_herramienta_tiene_al_menos_un_caso(): void
    {
        $cubiertas = [];
        foreach ($this->config()['pruebas'] as $p) {
            $cubiertas = array_merge($cubiertas, $p['usa_alguna'] ?? [], isset($p['accion']) ? [$p['accion']] : []);
        }
        $this->assertSame([], array_values(array_diff($this->herramientas(), $cubiertas)), 'herramientas sin caso de evaluación');
    }
}
