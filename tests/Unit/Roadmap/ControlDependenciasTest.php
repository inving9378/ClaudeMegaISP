<?php

namespace Tests\Unit\Roadmap;

use App\Modules\Addons\Roadmap\Services\Control\AnalisisDependencias;
use App\Modules\Addons\Roadmap\Services\Control\DetectorDependencias;
use PHPUnit\Framework\TestCase;

/** #2205 — análisis de dependencias entre componentes. PURO: sin framework ni base de datos. */
class ControlDependenciasTest extends TestCase
{
    private function a(int $de, int $a, array $extra = []): array
    {
        return $extra + ['de' => $de, 'a' => $a, 'exigencia' => 'obligatoria', 'estado' => 'confirmada', 'situacion' => 'pendiente'];
    }

    private function analizar(array $aristas, bool $porConfirmar = false): array
    {
        return (new AnalisisDependencias())->analizar($aristas, $porConfirmar);
    }

    public function test_sin_aristas_todo_sale_vacio_y_sin_ruta_critica(): void
    {
        $r = $this->analizar([]);

        $this->assertSame([], $r['ciclos']);
        $this->assertSame(['aristas' => [], 'cadenas' => [], 'causas' => []], $r['bloqueos']);
        $this->assertSame([], $r['oleadas']);
        $this->assertSame([], $r['capas']);
        $this->assertFalse($r['ruta_critica']['disponible']);
    }

    public function test_los_ciclos_se_detectan_y_se_senalan(): void
    {
        $r = $this->analizar([$this->a(1, 2), $this->a(2, 3), $this->a(3, 1), $this->a(4, 1), $this->a(5, 6), $this->a(6, 5)]);

        $this->assertSame([[5, 6], [1, 2, 3]], $r['ciclos']); // primero los ciclos más cortos
        // El ciclo ocupa una sola oleada y queda marcado; quien depende de él va después.
        $this->assertContains(['componentes' => [1, 2, 3], 'ciclo' => true], $r['oleadas'][0]);
        $this->assertSame([['componentes' => [4], 'ciclo' => false]], $r['oleadas'][1]);
        $this->assertContains([[4], [1, 2, 3]], $r['bloqueos']['cadenas']);
        $this->assertContains(['componentes' => [1, 2, 3], 'afectados' => 1], $r['bloqueos']['causas']);
    }

    public function test_un_ciclo_y_una_cadena_muy_largos_no_cuelgan_el_calculo(): void
    {
        $n = 3000;
        $aristas = [];
        for ($i = 1; $i < $n; $i++) {
            $aristas[] = $this->a($i, $i + 1);
        }
        $cadena = (new AnalisisDependencias(PHP_INT_MAX, PHP_INT_MAX))->analizar($aristas);
        $this->assertSame([], $cadena['ciclos']);
        $this->assertCount($n, $cadena['oleadas']);
        $this->assertCount($n, $cadena['bloqueos']['cadenas'][0]);

        $aristas[] = $this->a($n, 1);
        $ciclo = (new AnalisisDependencias(PHP_INT_MAX, PHP_INT_MAX))->analizar($aristas);
        $this->assertCount(1, $ciclo['ciclos']);
        $this->assertCount($n, $ciclo['ciclos'][0]);
        $this->assertCount(1, $ciclo['oleadas']);
    }

    public function test_solo_bloquea_lo_que_frena_y_esta_pendiente(): void
    {
        $r = $this->analizar([
            $this->a(1, 2),
            $this->a(2, 3, ['exigencia' => 'bloqueante']),
            $this->a(4, 3, ['exigencia' => 'opcional']),
            $this->a(5, 3, ['exigencia' => 'recomendada']),
            $this->a(6, 3, ['situacion' => 'resuelta']),
            $this->a(7, 3, ['situacion' => 'sin_informacion']),
        ]);

        $this->assertSame([['de' => 1, 'a' => 2], ['de' => 2, 'a' => 3]], $r['bloqueos']['aristas']);
        $this->assertSame([[[1], [2], [3]]], $r['bloqueos']['cadenas']);
        $this->assertSame([['componentes' => [3], 'afectados' => 2]], $r['bloqueos']['causas']);
        $this->assertSame([['de' => 7, 'a' => 3]], $r['sin_determinar']);
    }

    public function test_la_cadena_elegida_es_la_mas_larga(): void
    {
        $r = $this->analizar([$this->a(1, 2), $this->a(1, 3), $this->a(3, 4), $this->a(4, 5)]);

        $this->assertSame([[[1], [3], [4], [5]]], $r['bloqueos']['cadenas']);
        $this->assertEqualsCanonicalizing(
            [['componentes' => [5], 'afectados' => 3], ['componentes' => [2], 'afectados' => 1]],
            $r['bloqueos']['causas']
        );
    }

    public function test_alto_impacto_punto_unico_y_trabajo_en_paralelo(): void
    {
        $r = $this->analizar([$this->a(2, 1), $this->a(3, 1), $this->a(4, 2)]);

        $this->assertSame([['id' => 1, 'dependientes' => 3, 'directos' => 2]], $r['alto_impacto']);
        $this->assertSame([['id' => 1, 'dependientes' => [2, 3]]], $r['puntos_unicos']);
        $this->assertSame(
            [[[1]], [[2], [3]], [[4]]],
            array_map(fn ($o) => array_column($o, 'componentes'), $r['oleadas'])
        );
        $this->assertSame([1 => 0, 2 => 1, 3 => 1, 4 => 2], $r['capas']);
    }

    public function test_por_confirmar_no_cuenta_salvo_que_se_pida_y_descartada_nunca(): void
    {
        $aristas = [
            $this->a(1, 2, ['estado' => 'por_confirmar', 'exigencia' => 'sin_informacion', 'situacion' => 'sin_informacion']),
            $this->a(2, 1, ['estado' => 'por_confirmar', 'exigencia' => 'sin_informacion', 'situacion' => 'sin_informacion']),
            $this->a(3, 4, ['estado' => 'descartada']),
        ];

        $firme = $this->analizar($aristas);
        $this->assertSame(0, $firme['aristas_consideradas']);
        $this->assertSame([], $firme['ciclos']);

        $hipotetico = $this->analizar($aristas, true);
        $this->assertTrue($hipotetico['incluye_por_confirmar']);
        $this->assertSame([[1, 2]], $hipotetico['ciclos']);
        $this->assertSame([], $hipotetico['bloqueos']['aristas']);
        $this->assertArrayNotHasKey(3, $hipotetico['capas']);
    }

    public function test_lo_que_sugiere_el_analisis_estatico_queda_por_confirmar(): void
    {
        $raiz = sys_get_temp_dir() . '/devctl-dep-' . uniqid();
        $archivos = [
            'app/Modules/Addons/Alfa/Uno.php' => "<?php\nuse App\\Modules\\Addons\\Beta\\Servicio;\n\$x = 'App\\\\Services\\\\Suelto';\n",
            'app/Modules/Addons/Alfa/Dos.php' => "<?php\nnew \\App\\Modules\\Addons\\Beta\\Servicio();\n\\App\\Modules\\Addons\\Alfa\\Uno::class;\n",
            'app/Modules/Addons/Beta/Servicio.php' => "<?php\n// App\\Modules\\Addons\\BetaExtra\\Otro no es de nadie; tampoco App\\Models\\User\n",
            'app/Services/Suelto.php' => "<?php\n",
        ];
        foreach ($archivos as $ruta => $contenido) {
            @mkdir(dirname("{$raiz}/{$ruta}"), 0700, true);
            file_put_contents("{$raiz}/{$ruta}", $contenido);
        }

        try {
            $halladas = (new DetectorDependencias($raiz))->detectar([
                1 => ['app/Modules/Addons/Alfa'],
                2 => ['app/Modules/Addons/Beta'],
                3 => ['app/Services/Suelto.php'],
            ]);
        } finally {
            foreach (array_keys($archivos) as $ruta) {
                unlink("{$raiz}/{$ruta}");
            }
            foreach (['app/Modules/Addons/Alfa', 'app/Modules/Addons/Beta', 'app/Modules/Addons', 'app/Modules', 'app/Services', 'app', ''] as $dir) {
                rmdir(rtrim("{$raiz}/{$dir}", '/'));
            }
        }

        $this->assertSame([[1, 2], [1, 3]], array_map(fn ($h) => [$h['component_id'], $h['depende_de_id']], $halladas));
        foreach ($halladas as $h) {
            $this->assertSame('por_confirmar', $h['estado']);
            $this->assertSame('analisis_estatico', $h['origen']);
            $this->assertSame('sin_informacion', $h['exigencia']);
            $this->assertSame('sin_informacion', $h['situacion']);
        }
        $this->assertStringContainsString('2 archivo(s)', $halladas[0]['evidencia']);
    }
}
