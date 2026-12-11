<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\Voz\ConversacionBotService as C;
use App\Modules\Addons\VoIP\Services\Voz\VerificacionTitular as V;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * Auditoría de VoIP, 11-dic (segunda parte):
 * - El bot de voz reconocía al cliente solo por el número que llama (se puede falsificar) y le daba
 *   saldo, referencia y fechas. Ahora los datos llegan a la IA solo si quien llama dice el nombre
 *   del titular, y eso lo revisa el código.
 * - El contexto de una troncal era texto libre: con «from-internal», cualquiera que llamara desde la
 *   calle podía marcar hacia afuera a costa de la cuenta.
 * Sin base de datos: solo lo que se le da a la IA y las reglas.
 */
class TitularYContextosTest extends TestCase
{
    private const CLIENTE = [
        'found' => true, 'id' => 1, 'name' => 'Juan Carlos Pérez López', 'nombres' => 'JUAN CARLOS',
        'apellidos' => 'PÉREZ LÓPEZ', 'nombre_pila' => 'Juan', 'coincidencia' => 'principal', 'estado' => 'Bloqueado',
        'servicios' => [['plan' => 'Fibra 100 megas', 'precio' => 449.0]],
        'saldo' => -898.0, 'fecha_pago' => '2030-11-30', 'referencia' => 'MEG-00000123-20',
    ];

    protected function setUp(): void
    {
        $app = new Container();
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        $app->instance('config', new Repository(['voip' => ['trunk_context' => 'from-campanas']]));
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Container::setInstance(null);
    }

    public function test_el_nombre_del_titular_con_sus_dos_apellidos_lo_verifica(): void
    {
        $this->assertTrue(V::coincide('Soy Juan Pérez López', self::CLIENTE));
        $this->assertTrue(V::coincide('carlos perez lopez', self::CLIENTE));
        $this->assertTrue(V::coincide('A nombre de JUAN CARLOS PEREZ LOPEZ.', self::CLIENTE));
        $this->assertTrue(V::coincide('Sí, mire, está a nombre de mi esposo, Juan Carlos Pérez López', self::CLIENTE));
        // La transcripción confunde letras: «Peres» por «Pérez».
        $this->assertTrue(V::coincide('juan peres lopes', self::CLIENTE));
        // Si la ficha solo tiene un apellido, basta ese.
        $this->assertTrue(V::coincide('Juan Pérez', ['apellidos' => 'PÉREZ'] + self::CLIENTE));
    }

    public function test_el_nombre_de_pila_un_apellido_o_un_nombre_ajeno_no_lo_verifica(): void
    {
        // El saludo ya dijo «Juan»: no basta.
        $this->assertFalse(V::coincide('Soy Juan, ¿cuánto debo?', self::CLIENTE));
        $this->assertFalse(V::coincide('Juan Pérez', self::CLIENTE));
        $this->assertFalse(V::coincide('Pérez López', self::CLIENTE));
        $this->assertFalse(V::coincide('Pedro Ramírez', self::CLIENTE));
        $this->assertFalse(V::coincide('Juan Ramírez López', self::CLIENTE));
        $this->assertFalse(V::coincide('', self::CLIENTE));
        // Nombre y apellidos en frases distintas no cuentan juntos.
        $this->assertFalse(V::enLaPlatica([['rol' => 'user', 'contenido' => 'Soy Juan']], 'Pérez López', self::CLIENTE));
        // Lo que dice la asistente no cuenta: solo quien llama.
        $this->assertFalse(V::enLaPlatica([['rol' => 'assistant', 'contenido' => 'Juan Pérez López']], 'sí', self::CLIENTE));
    }

    public function test_recitar_apellidos_comunes_para_adivinar_no_pasa(): void
    {
        $this->assertFalse(V::coincide('Juan García Hernández Martínez Pérez Rodríguez López González', self::CLIENTE));
        $this->assertFalse(V::coincide('Juan Pérez López García Hernández Martínez Rodríguez', self::CLIENTE));

        // Con los dos apellidos iguales hay que decir los dos: uno solo dentro de una lista no pasa.
        $doble = ['apellidos' => 'HERNÁNDEZ HERNÁNDEZ'] + self::CLIENTE;
        $this->assertFalse(V::coincide('Juan Hernández García López Martínez', $doble));
        $this->assertTrue(V::coincide('Juan Hernández Hernández', $doble));
    }

    public function test_solo_cuentan_las_primeras_frases_de_la_llamada(): void
    {
        $antes = array_fill(0, V::INTENTOS, ['rol' => 'user', 'contenido' => 'no sé']);
        $this->assertFalse(V::enLaPlatica($antes, 'Juan Pérez López', self::CLIENTE));
        $this->assertTrue(V::enLaPlatica(array_slice($antes, 1), 'Juan Pérez López', self::CLIENTE));
    }

    public function test_ficha_con_todo_en_el_nombre(): void
    {
        $c = ['found' => true, 'nombres' => 'MARIA GUADALUPE TORRES', 'apellidos' => ''];
        $this->assertTrue(V::coincide('María Guadalupe Torres', $c));
        $this->assertFalse(V::coincide('María', $c));
        // Una sola palabra: no se puede verificar, la atiende una persona.
        $this->assertFalse(V::coincide('Maria', ['found' => true, 'nombres' => 'MARIA', 'apellidos' => '']));
    }

    public function test_sin_decir_el_nombre_la_ia_no_ve_ningun_dato_de_la_cuenta(): void
    {
        $b = C::bloqueCliente(C::clienteParaTurno(self::CLIENTE, [], '¿Cuánto debo?'));

        $this->assertStringContainsString('todavía no confirma que es el titular', $b);
        $this->assertStringContainsString('nombre completo del titular', $b);
        $this->assertStringContainsString('Puedes llamarle Juan', $b);
        foreach (['898', 'MEG-00000123-20', 'Fibra', 'suspendido', 'Pérez', 'López', 'Carlos', 'noviembre'] as $dato) {
            $this->assertStringNotContainsString($dato, $b, "Sin verificar no debe ver «{$dato}».");
        }
    }

    public function test_al_decir_el_nombre_la_ia_ya_ve_los_datos_y_se_le_quedan(): void
    {
        $b = C::bloqueCliente(C::clienteParaTurno(self::CLIENTE, [['rol' => 'assistant', 'contenido' => 'Hola Juan']], 'Juan Pérez López'));
        $this->assertStringContainsString('debe 898 pesos', $b);
        $this->assertStringContainsString('MEG-00000123-20', $b);

        // Turnos después: ya lo dijo antes.
        $historial = [['rol' => 'user', 'contenido' => 'Juan Pérez López'], ['rol' => 'assistant', 'contenido' => 'Debe 898 pesos.']];
        $this->assertStringContainsString('debe 898 pesos', C::bloqueCliente(C::clienteParaTurno(self::CLIENTE, $historial, '¿y la referencia?')));
    }

    public function test_con_un_numero_adicional_no_se_le_dice_el_nombre(): void
    {
        $b = C::bloqueCliente(C::clienteParaTurno(['coincidencia' => 'secundario'] + self::CLIENTE, [], 'hola'));
        $this->assertStringNotContainsString('Juan', $b);
    }

    public function test_un_numero_desconocido_sigue_igual(): void
    {
        $this->assertNull(C::clienteParaTurno(null, [], 'hola'));
        $this->assertStringContainsString('no está registrado', C::bloqueCliente(C::clienteParaTurno(['found' => false], [], 'hola')));
    }

    public function test_una_troncal_nunca_manda_la_calle_a_un_contexto_interno(): void
    {
        foreach (['from-internal', 'from-internal-restringido', 'cobranza-blaster', 'default', 'grupo-x'] as $malo) {
            $this->assertFalse(Troncal::contextoPermitido($malo), $malo);
            $this->assertSame('from-trunk', (new Troncal(['contexto' => $malo]))->contextoEntrante(), $malo);
        }
        foreach (['from-trunk', 'from-campanas', 'grupo-3'] as $bueno) {
            $this->assertTrue(Troncal::contextoPermitido($bueno), $bueno);
            $this->assertSame($bueno, (new Troncal(['contexto' => $bueno]))->contextoEntrante());
        }
        $this->assertSame('from-trunk', (new Troncal(['contexto' => '']))->contextoEntrante());

        $conGrupo = new Troncal(['contexto' => 'from-internal', 'grupo_entrante_id' => 2]);
        $conGrupo->id = 7;
        $this->assertSame('inbound-trunk-7', $conGrupo->contextoEntrante());
    }
}
