<?php

namespace Tests\Unit\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\CreatesApplication;

/** #3135 — respuesta por omisión: elige reversible; las excepciones detienen. No toca la base. */
class RespuestaPorOmisionTest extends BaseTestCase
{
    use CreatesApplication;

    private function evaluar(string $pregunta, array $opciones): array
    {
        $item = new RoadmapItem(['title' => 'Zonas de cobertura', 'modulo' => 'MapaRed']);

        return app(JarvisService::class)->evaluar($item, $pregunta, $opciones);
    }

    private function opcion(string $texto, bool $recomendada = false, bool $reversible = false): array
    {
        return compact('texto', 'recomendada', 'reversible');
    }

    public function test_elige_la_recomendada_reversible(): void
    {
        $v = $this->evaluar('¿Dónde guardo el municipio de cada zona?', [
            $this->opcion('En una tabla aparte', false, true),
            $this->opcion('En una columna nueva', true, true),
        ]);

        $this->assertSame('procede', $v['decision']);
        $this->assertSame('En una columna nueva', $v['elegida']['texto']);
    }

    public function test_recomendada_no_reversible_cede_ante_la_reversible(): void
    {
        $v = $this->evaluar('¿Cómo guardo el municipio?', [
            $this->opcion('Renombrar en sitio', true),
            $this->opcion('Columna nueva', false, true),
        ]);

        $this->assertSame('Columna nueva', $v['elegida']['texto']);
    }

    public function test_sin_camino_reversible_se_detiene(): void
    {
        $v = $this->evaluar('¿Cómo guardo el municipio?', [$this->opcion('Renombrar en sitio', true)]);

        $this->assertSame('escalado', $v['decision']);
    }

    public function test_las_excepciones_detienen_aunque_haya_reversible(): void
    {
        $preguntas = [
            '¿Cambio la comisión del vendedor?',
            '¿Guardo la contraseña en la tabla?',
            '¿Relajo la seguridad de la ruta?',
            '¿Agrego un permiso nuevo?',
            '¿Uso datos de clientes reales para probar?',
            '¿Hago este cambio irreversible?',
            '¿Lo pruebo en producción?',
        ];

        foreach ($preguntas as $pregunta) {
            $v = $this->evaluar($pregunta, [$this->opcion('Sí', true, true)]);
            $this->assertSame('escalado', $v['decision'], $pregunta);
        }
    }

    public function test_apagada_vuelve_al_comportamiento_anterior(): void
    {
        config(['circuito.jarvis.respuesta_omision' => false]);

        $v = $this->evaluar('¿Cómo guardo el municipio?', [$this->opcion('Renombrar en sitio', true)]);

        $this->assertSame('procede', $v['decision']);
    }

    public function test_la_nota_lista_duda_opciones_elegida_y_reversa(): void
    {
        $o = $this->opcion('Columna nueva', true, true);
        $nota = app(JarvisService::class)->notaDecision('¿Dónde?', [$o], $o, 'git revert abc');

        foreach (['Duda: ¿Dónde?', 'Opciones:', 'Elegida: Columna nueva', 'Por qué es reversible:', 'Cómo revertir: git revert abc'] as $parte) {
            $this->assertStringContainsString($parte, $nota);
        }
    }
}
