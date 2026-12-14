<?php

namespace Tests\Unit\Asistente;

use App\Services\Asistente\Entrenamiento\GeneradorGuias;
use PHPUnit\Framework\TestCase;

/**
 * 14-dic: la guía de VoIP ya no cabía en los 5000 caracteres de todas y cada regeneración dejaba fuera algo
 * distinto («Mi teléfono», reasignar una extensión, el grupo activo). Un módulo puede tener su propio tope.
 */
class TopeGuiaTest extends TestCase
{
    public function test_un_modulo_puede_tener_su_propio_tope(): void
    {
        $config = ['max_caracteres_guia' => 5000, 'max_caracteres_guia_por_modulo' => ['voip' => 7000]];

        $this->assertSame(7000, GeneradorGuias::tope($config, 'voip'));
        $this->assertSame(5000, GeneradorGuias::tope($config, 'clientes'), 'los demás, el de todas');
        $this->assertSame(6000, GeneradorGuias::tope(['max_caracteres_guia' => 6000], 'voip'));
        $this->assertSame(5000, GeneradorGuias::tope([], 'voip'), 'sin configurar, 5000');
    }

    public function test_el_entrenamiento_le_da_mas_espacio_solo_a_voip(): void
    {
        $config = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/resources/asistente/entrenamiento.json'), true);

        $this->assertSame(['voip' => 7000], $config['max_caracteres_guia_por_modulo']);
        $this->assertSame(5000, GeneradorGuias::tope($config, 'cobranzablaster'));
    }
}
