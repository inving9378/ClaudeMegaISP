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

    public function test_ficha_con_todo_en_el_nombre_no_se_verifica_por_voz(): void
    {
        // 12-dic: antes el resto del nombre contaba como apellidos («Guadalupe Torres»), y el nombre de
        // un negocio servía de prueba. Sin apellidos en la ficha no se puede verificar.
        $c = ['found' => true, 'nombres' => 'MARIA GUADALUPE TORRES', 'apellidos' => ''];
        $this->assertFalse(V::verificable($c));
        $this->assertFalse(V::coincide('María Guadalupe Torres', $c));
        $this->assertFalse(V::coincide('Ferretería El Martillo', ['found' => true, 'nombres' => 'FERRETERIA EL MARTILLO', 'apellidos' => '']));
        $this->assertFalse(V::coincide('Maria', ['found' => true, 'nombres' => 'MARIA', 'apellidos' => '']));
    }

    public function test_los_apellidos_de_dos_letras_cuentan(): void
    {
        // 12-dic: «Uc», «Ek», «Ku» se tiraban (menos de 3 letras) y la ficha se verificaba con nombre y un apellido.
        $c = ['found' => true, 'nombres' => 'PEDRO', 'apellidos' => 'KU CANCHÉ'];
        $this->assertTrue(V::verificable($c));
        $this->assertTrue(V::coincide('Soy Pedro Ku Canché', $c));
        $this->assertFalse(V::coincide('Pedro Canché', $c), 'falta el apellido de dos letras');
        $this->assertFalse(V::coincide('Pedro Pérez Canché', $c));

        $dos = ['found' => true, 'nombres' => 'ANA LUCIA', 'apellidos' => 'UC EK'];
        $this->assertTrue(V::coincide('Ana Uc Ek', $dos));
        $this->assertTrue(V::coincide('Sí, mire, es a nombre de mi mamá, Lucía Uc Ek, yo soy su hija', $dos), 'las palabras cortas al hablar no cuentan como ajenas');
        $this->assertFalse(V::coincide('Ana Uc', $dos));
        $this->assertFalse(V::coincide('Ana Ek', $dos));
        // Se sigue tolerando una letra en los apellidos largos.
        $this->assertTrue(V::coincide('Pedro Ku Canche', $c));
    }

    public function test_una_lista_de_apellidos_de_dos_letras_no_adivina_al_titular(): void
    {
        // 12-dic (revisión): las de dos letras no contaban como ajenas y una lista de ellas pasaba a la primera.
        $dos = ['found' => true, 'nombres' => 'ANA LUCIA', 'apellidos' => 'UC EK'];
        $this->assertFalse(V::coincide('Soy Ana Uc Ek Ku Ay Uh Ix Ac', $dos));
        $this->assertFalse(V::coincide('Ana Ku Uc Ay Ek Uh Ix', $dos));
        $this->assertTrue(V::coincide('Ana Uc Ek, sí, yo soy', $dos), 'hablando normal sí pasa');
        // Una mezcla también: la mitad de dos letras ya no sale gratis.
        $mixto = ['found' => true, 'nombres' => 'PEDRO', 'apellidos' => 'KU CANCHÉ'];
        $this->assertFalse(V::coincide('Pedro Canché Ku Uc Ek Ay Ix', $mixto));
    }

    public function test_el_nombre_de_una_empresa_no_se_verifica_por_voz(): void
    {
        $this->assertFalse(V::verificable(['found' => true, 'nombres' => 'FERRETERIA EL MARTILLO', 'apellidos' => 'SA DE CV']));
        $this->assertFalse(V::coincide('Ferretería Sa Cv', ['found' => true, 'nombres' => 'FERRETERIA', 'apellidos' => 'SA DE CV']));
    }

    /** Revisión 2 del 12-dic: con un apellido que es palabra común («Lo», «Su»), decirlas todas lo acertaba. */
    public function test_un_apellido_que_es_palabra_comun_no_sale_gratis(): void
    {
        $lista = 'mi yo es el me se lo le un ya si no tu su al en';
        $loSu = ['found' => true, 'nombres' => 'ANA', 'apellidos' => 'LO SU'];
        $this->assertFalse(V::coincide("Ana {$lista}", $loSu));
        $suPerez = ['found' => true, 'nombres' => 'ANA', 'apellidos' => 'SU PÉREZ'];
        $this->assertFalse(V::coincide("Ana Pérez {$lista}", $suPerez));
        $this->assertTrue(V::coincide('Soy Ana Su Pérez', $suPerez), 'diciéndolo normal sí pasa');
        $this->assertTrue(V::coincide('Hola, soy Ana Lo Su, es mi cuenta', $loSu));
    }

    /** Revisión 2 del 12-dic: con las de dos letras contando, «ya te dije, ni modo» dejaba fuera al titular. */
    public function test_hablando_normal_con_palabras_cortas_si_pasa(): void
    {
        $c = ['found' => true, 'nombres' => 'ANA', 'apellidos' => 'HERNÁNDEZ LÓPEZ'];
        $this->assertTrue(V::coincide('Hola, le habla Ana Hernández López, ya te dije, ni modo', $c));
        $this->assertTrue(V::coincide('Ana Hernández López, ya le había dicho, pa que me ayude', $c));
    }

    /** Revisión 2 del 12-dic: el sufijo de empresa solo se quita al final del nombre. */
    public function test_los_sufijos_de_empresa_solo_al_final(): void
    {
        $sa = ['found' => true, 'nombres' => 'JOAO', 'apellidos' => 'SA PEREIRA'];
        $this->assertTrue(V::verificable($sa), '«Sa» al principio es un apellido');
        $this->assertTrue(V::coincide('Soy Joao Sa Pereira', $sa));
        $this->assertTrue(V::verificable(['found' => true, 'nombres' => 'ANA', 'apellidos' => 'PÉREZ L.']) === false, 'una inicial no es apellido');
        $this->assertFalse(V::verificable(['found' => true, 'nombres' => 'CLUB', 'apellidos' => 'DEPORTIVO AC']));
        $this->assertFalse(V::verificable(['found' => true, 'nombres' => 'GRANJA', 'apellidos' => 'LOS PINOS SPR DE RI']));
        $this->assertFalse(V::verificable(['found' => true, 'nombres' => 'COMERCIAL', 'apellidos' => 'NORTE S DE RL DE CV']));
        // Revisión 4: con dos palabras antes del sufijo también es una empresa (antes se verificaba con el nombre comercial).
        foreach ([['FERRETERIA', 'EL MARTILLO SA DE CV', 'Ferretería El Martillo'], ['TRANSPORTES', 'HERNANDEZ GARCIA SA DE CV', 'Transportes Hernández García'],
            ['GRUPO', 'ALFA OMEGA S DE RL DE CV', 'Grupo Alfa Omega'],
            // Con puntos, como se suelen escribir.
            ['FERRETERIA', 'EL MARTILLO S.A. DE C.V.', 'Ferretería El Martillo'], ['CLUB', 'DEPORTIVO NORTE A.C.', 'Club Deportivo Norte'],
            ['COMERCIAL', 'NORTE SUR S. DE R.L. DE C.V.', 'Comercial Norte Sur'], ['INMOBILIARIA', 'LOS PINOS S.A.P.I. DE C.V.', 'Inmobiliaria Los Pinos']] as [$n, $a, $dicho]) {
            $empresa = ['found' => true, 'nombres' => $n, 'apellidos' => $a];
            $this->assertFalse(V::verificable($empresa), $a);
            $this->assertFalse(V::coincide($dicho, $empresa), $a);
        }
    }

    public function test_con_un_solo_apellido_no_se_verifica_por_voz(): void
    {
        $uno = ['apellidos' => 'PÉREZ'] + self::CLIENTE;
        $this->assertFalse(V::verificable($uno));
        $this->assertFalse(V::coincide('Juan Pérez', $uno));
        $this->assertFalse(V::coincide('Juan Carlos Pérez', $uno));
        $this->assertFalse(V::conTope([], 'Soy Juan Pérez', $uno, false));
        // «de la» no es un apellido: «de la Cruz» es uno solo.
        $this->assertFalse(V::verificable(['found' => true, 'nombres' => 'ROSA', 'apellidos' => 'DE LA CRUZ']));
        $compuesto = ['found' => true, 'nombres' => 'ROSA', 'apellidos' => 'DE LA CRUZ LÓPEZ'];
        $this->assertTrue(V::verificable($compuesto));
        $this->assertTrue(V::coincide('Rosa de la Cruz López', $compuesto));
    }

    public function test_sin_dos_apellidos_la_ia_nunca_ve_datos_y_ofrece_una_persona(): void
    {
        $uno = ['apellidos' => 'PÉREZ'] + self::CLIENTE;
        // Aunque diga el nombre como está en la ficha.
        $b = C::bloqueCliente(C::clienteParaTurno($uno, [['rol' => 'user', 'contenido' => 'Soy Juan Pérez']], '¿Cuánto debo?', false));

        $this->assertStringContainsString('por teléfono no puedes confirmar su identidad', $b);
        $this->assertStringContainsString('comunicarlo con una persona', $b);
        $this->assertStringContainsString('[TRANSFERIR]', $b);
        $this->assertStringNotContainsString('nombre completo del titular', $b, 'no se le pide el nombre: no hay con qué compararlo');
        foreach (['898', 'MEG-00000123-20', 'Fibra', 'suspendido', 'Pérez', 'Carlos', 'noviembre'] as $dato) {
            $this->assertStringNotContainsString($dato, $b, "Sin poder verificar no debe ver «{$dato}».");
        }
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
            $this->assertSame($bueno, (new Troncal(['contexto' => $bueno]))->contextoEntrante([3]), 'grupo-3 activo');
        }
        $this->assertSame('from-trunk', (new Troncal(['contexto' => '']))->contextoEntrante());

        $conGrupo = new Troncal(['contexto' => 'from-internal', 'grupo_entrante_id' => 2]);
        $conGrupo->id = 7;
        $this->assertSame('inbound-trunk-7', $conGrupo->contextoEntrante());
    }
}
