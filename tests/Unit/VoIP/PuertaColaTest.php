<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use PHPUnit\Framework\TestCase;

/**
 * 24-dic (auditoría de extensiones que no suenan): la puerta de un grupo que es cola. «Libre» no cuenta a quien
 * tiene el teléfono timbrando: mientras una primera llamada les timbraba a todos, la segunda encontraba «cero
 * libres» y se iba al respaldo aunque todo el grupo estuviera sin atender a nadie. Ahora, si nadie está libre
 * pero alguno está timbrando, entra a la cola y espera su turno (como mucho el tiempo de timbre). Con todos en
 * llamada o desconectados sigue igual: respaldo directo, sin encolar.
 *
 * Estas líneas se probaron tal cual en un Asterisk 22.11 aparte, con una cola de tres miembros a los que se les
 * cambió el estado a mano: todos libres, uno libre, todos timbrando, solo el primero o el último timbrando → entra;
 * todos en llamada, desconectados, en espera, «timbrando ya en llamada», sin miembros → respaldo. Aquí se cuida
 * que no cambien sin querer. Sin BD.
 */
class PuertaColaTest extends TestCase
{
    public function test_la_puerta_deja_entrar_si_hay_alguien_libre_o_timbrando(): void
    {
        $this->assertSame([
            ' same = n,GotoIf($[${QUEUE_MEMBER(cola_7,ready)} > 0]?con_agente)',
            ' same = n,Set(COLA_MIEMBROS=${QUEUE_MEMBER_LIST(cola_7)})',
            ' same = n(otro_miembro),GotoIf($["${COLA_MIEMBROS}" = ""]?sin_agente)',
            ' same = n,Set(COLA_MIEMBRO=${CUT(COLA_MIEMBROS,\,,1)})',
            ' same = n,Set(COLA_MIEMBROS=${CUT(COLA_MIEMBROS,\,,2-)})',
            ' same = n,GotoIf($["${DEVICE_STATE(${COLA_MIEMBRO})}" = "RINGING"]?con_agente:otro_miembro)',
            ' same = n(con_agente),Queue(cola_7,t,,,25)',
        ], DialplanGeneratorService::lineasPuertaCola('cola_7', 25));
    }

    public function test_el_plan_del_grupo_usa_la_puerta_y_conserva_el_respaldo_sin_encolar(): void
    {
        $codigo = file_get_contents(dirname(__DIR__, 3) . '/app/Modules/Addons/VoIP/Services/DialplanGeneratorService.php');
        $i = strpos($codigo, 'private function buildColaExten(');
        $this->assertNotFalse($i);
        $cola = substr($codigo, $i, strpos($codigo, "\n    }\n", $i) - $i);

        // La puerta, luego lo que pasa si nadie contestó en la cola, y la etiqueta a la que cae quien no entra.
        $this->assertMatchesRegularExpression(
            '/\.\.\.self::lineasPuertaCola\(\$nombreCola, \$ringTime\),\s*" same = n,Goto\(s,fallback\)",\s*" same = n\(sin_agente\),NoOp\(/',
            $cola
        );
        $this->assertStringNotContainsString('?con_agente:sin_agente', $cola, 'la puerta vieja (libres o nada) ya no está');
        // El conmutador de Campañas usa la misma regla (ConmutadorCampanasTest): no hay otra revisión suelta.
        $this->assertSame(2, substr_count($codigo, 'self::lineasHayQuienAtienda('));
        $this->assertSame(1, substr_count($codigo, '${QUEUE_MEMBER('), 'la revisión de la cola vive en un solo lugar');
    }
}
