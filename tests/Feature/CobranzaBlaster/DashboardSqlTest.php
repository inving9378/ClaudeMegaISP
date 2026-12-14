<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Models\User;
use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;
use Tests\Feature\CobranzaBlaster\Apoyo\FilasContadas;
use Tests\Feature\CobranzaBlaster\Apoyo\TableroAnterior;

/**
 * 12-dic (decisión de Irving, auditoría #6): el Dashboard de Campañas cargaba en memoria todos los intentos
 * del rango (hasta 366 días) y filtraba y paginaba en PHP. Ahora lo hace la base de datos. Estas pruebas
 * comparan, con los mismos datos, cada respuesta contra la de antes (Apoyo/TableroAnterior, copia del
 * código anterior): mismos números y misma forma. Y que ninguna consulta trae todo el rango.
 *
 * Datos sintéticos; el CDR es una tabla temporal en la base de pruebas (nunca la central).
 */
class DashboardSqlTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    private Carbon $dia;

    private array $c = [];

    private User $conEscuchar;

    private User $sinEscuchar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        // Que la central se vea disponible (con su CDR de mentira).
        $this->app->instance(HistorialLlamadasService::class, new class extends HistorialLlamadasService {
            public function __construct()
            {
            }

            public function centralDisponible(): bool
            {
                return true;
            }
        });
        DB::table('voip_configuracion')->where('id', 1)->update(['tarifa_minuto' => 0.75, 'tarifa_cobro_segundos' => 60]);
        foreach (['cobranza.view', 'cobranza.configure', 'voip.grabaciones.escuchar'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->conEscuchar = $this->usuario(['cobranza.view', 'voip.grabaciones.escuchar']);
        $this->sinEscuchar = $this->usuario(['cobranza.view', 'cobranza.configure']);
        // Lo que ya hay en la base de pruebas no entra al rango de estas pruebas.
        $this->dia = now()->subYears(3)->startOfDay();
        $this->datos();
    }

    private function en(int $dias, string $hora): string
    {
        return $this->dia->copy()->addDays($dias)->format('Y-m-d') . ' ' . $hora;
    }

    private function originate(int $llamada, string $cuando, ?string $uid, ?bool $exito = true): int
    {
        $payload = ['actionid' => 'blaster-' . $llamada, 'channel' => 'PJSIP/prueba'];
        if ($exito !== null) {
            $payload = ['success' => $exito] + $payload;
        }
        if ($uid !== null) {
            $payload['uniqueid'] = $uid;
        }

        return $this->evento($llamada, 'Originate', $payload, $cuando);
    }

    private function resultado(int $llamada, string $evento, string $cuando, ?string $uid): void
    {
        $this->evento($llamada, $evento, $uid !== null ? ['Event' => 'Newstate', 'Uniqueid' => $uid] : ['motivo' => 'se tomó del CDR'], $cuando);
    }

    /** Campañas, llamadas y bitácora con los casos raros del armado de intentos. */
    private function datos(): void
    {
        $a = $this->c['a'] = $this->campana(['nombre' => 'Cobranza A', 'color' => 2, 'max_intentos' => 3]);
        $b = $this->c['b'] = $this->campana(['nombre' => 'Aviso B', 'color' => 5, 'max_intentos' => 2, 'tipo' => 'aviso']);
        $borrada = $this->campana(['nombre' => 'Eliminada', 'deleted_at' => now()]);
        $this->c['d'] = $this->campana(['nombre' => 'Activa sin llamadas']);
        $e = $this->campana(['nombre' => 'Pausada vieja', 'estado' => 'pausada']);

        $jose = $this->cliente('0000000501', '0000000511', 'José', 'Pérez');
        $ana = $this->cliente('0000000502', null, 'Ana', 'Ruiz');
        $luis = $this->cliente('0000000503', null, 'Luis', null);
        $cero = $this->cliente('0000000504', null, '0', null);
        $mar = $this->cliente('0000000520', null, 'Ana María', 'Soto');

        // José, Teléfono 1: no contestó el primero; el segundo contestó y marcó 1 (con su grabación).
        $l1 = $this->llamada($a, $jose, '0000000501', ['estado' => 'contestada', 'monto_vencido' => 150, 'ami_uniqueid' => "cob-9001-2"]);
        $this->originate($l1, $this->en(-2, '10:00:00'), 'cob-9001-1');
        $this->resultado($l1, 'NOANSWER', $this->en(-2, '10:00:40'), 'cob-9001-1');
        $this->originate($l1, $this->en(-1, '11:00:00'), 'cob-9001-2');
        $this->resultado($l1, 'ANSWER', $this->en(-1, '11:00:10'), 'cob-9001-2');
        $this->resultado($l1, 'DTMF', $this->en(-1, '11:00:30'), 'cob-9001-2');
        $this->evento($l1, 'HANGUP', ['Uniqueid' => 'cob-9001-2'], $this->en(-1, '11:02:00'));
        // José, Teléfono 2: falló.
        $l6 = $this->llamada($a, $jose, '0000000511', ['estado' => 'fallida', 'monto_vencido' => 150]);
        $this->originate($l6, $this->en(-1, '11:05:00'), 'cob-9006-1');
        $this->resultado($l6, 'FAILED', $this->en(-1, '11:05:02'), 'cob-9006-1');

        // Ana: el «ocupado» llegó antes que su Originate; el segundo lo resolvió el CDR (sin Uniqueid).
        $l2 = $this->llamada($a, $ana, '0000000502', ['estado' => 'contestada', 'monto_vencido' => 80.5]);
        $this->resultado($l2, 'BUSY', $this->en(-1, '09:59:59'), 'cob-9002-1');
        $this->originate($l2, $this->en(-1, '10:00:00'), 'cob-9002-1');
        $this->originate($l2, $this->en(0, '09:00:00'), 'cob-9002-2');
        $this->resultado($l2, 'ANSWER', $this->en(0, '09:12:00'), null);

        // Luis: se está marcando ahora.
        $l3 = $this->llamada($a, $luis, '0000000503', ['estado' => 'marcando', 'ami_uniqueid' => 'cob-9003-1']);
        $this->originate($l3, $this->en(0, '12:00:00'), 'cob-9003-1');

        // El cliente «0»: un marcado que no salió (sin uniqueid) y otro sin noticia.
        $l4 = $this->llamada($a, $cero, '0000000504', ['estado' => 'no_contesto', 'ami_uniqueid' => 'cob-9004-9']);
        $this->originate($l4, $this->en(-3, '08:00:00'), null, false);
        $this->originate($l4, $this->en(-3, '09:00:00'), 'cob-9004-2');
        // Otro marcado en el mismo segundo que el primero: empatan hora y llamada, decide el evento.
        $this->originate($l4, $this->en(-3, '08:00:00'), 'cob-9004-1');

        // Sin cliente (solo teléfono): no contestó.
        $l5 = $this->llamada($a, null, '0000000505', ['estado' => 'no_contesto']);
        $this->originate($l5, $this->en(-2, '15:00:00'), 'cob-9005-1');
        $this->resultado($l5, 'NOANSWER', $this->en(-2, '15:00:31'), 'cob-9005-1');

        // Uniqueid en null dentro de la bitácora y resultado sin Uniqueid; y un «success» que no viene.
        $l7 = $this->llamada($a, $mar, '0000000520', ['estado' => 'no_contesto']);
        $this->evento($l7, 'Originate', ['success' => true, 'uniqueid' => null], $this->en(-1, '16:00:00'));
        $this->resultado($l7, 'NOANSWER', $this->en(-1, '16:00:45'), null);
        $this->originate($l7, $this->en(-1, '17:00:00'), 'cob-9007-2', null);

        // Un evento de otro Uniqueid que no es de ningún marcado; y un intento fuera del rango (cuenta para el número).
        $l8 = $this->llamada($a, $mar, '0000000520', ['estado' => 'pendiente']);
        $this->originate($l8, $this->en(-30, '10:00:00'), 'cob-9008-1');
        $this->resultado($l8, 'ANSWER', $this->en(-30, '10:00:05'), 'cob-9008-1');
        $this->originate($l8, $this->en(-1, '18:00:00'), 'cob-9008-2');
        $this->resultado($l8, 'ANSWER', $this->en(-1, '18:00:05'), 'cob-otro-1');
        // Ana María, otro número, marcado en el mismo segundo: su último intento es el de número mayor.
        $l9 = $this->llamada($a, $mar, '0000000521', ['estado' => 'pendiente']);
        $this->originate($l9, $this->en(-1, '18:00:00'), 'cob-9009-1');

        // Campaña B: Ana contestó (sin CDR: su costo no se sabe); Ana María no.
        $l10 = $this->llamada($b, $ana, '0000000502', ['estado' => 'contestada']);
        $this->originate($l10, $this->en(-1, '10:30:00'), 'cob-9010-1');
        $this->resultado($l10, 'ANSWER', $this->en(-1, '10:30:05'), 'cob-9010-1');
        $l11 = $this->llamada($b, $mar, '0000000520', ['estado' => 'no_contesto']);
        $this->originate($l11, $this->en(0, '10:30:00'), 'cob-9011-1');
        $this->resultado($l11, 'NOANSWER', $this->en(0, '10:30:30'), 'cob-9011-1');

        // Lo que no entra: una campaña eliminada, una llamada de prueba del Sandbox y lo de fuera del rango.
        $this->originate($this->llamada($borrada, $ana, '0000000502'), $this->en(-1, '10:00:00'), 'cob-9012-1');
        $this->originate($this->llamada($a, null, '0000000599', ['prueba' => 1]), $this->en(-1, '10:00:00'), 'cob-9013-1');
        $this->originate($this->llamada($e, $ana, '0000000502'), $this->en(-40, '10:00:00'), 'cob-9014-1');

        // Volumen: 120 intentos sin contestar en la campaña B el mismo día y hora.
        $volumen = [];
        for ($i = 1; $i <= 120; $i++) {
            $tel = sprintf('0000006%03d', $i);
            $volumen[] = $l = $this->llamada($b, $i % 2 ? $this->cliente($tel) : null, $tel, ['estado' => 'no_contesto']);
            $hora = sprintf('14:%02d:%02d', intdiv($i, 60), $i % 60);
            $this->originate($l, $this->en(-1, $hora), "cob-{$l}-1");
            $this->resultado($l, 'NOANSWER', $this->en(-1, $hora), "cob-{$l}-1");
        }

        $this->cdrDePrueba([
            ['uniqueid' => 'cob-9001-2', 'disposition' => 'ANSWERED', 'billsec' => 95, 'duration' => 100, 'grabacion' => 'rec-9001',
             'start' => $this->en(-1, '11:00:00'), 'end' => $this->en(-1, '11:01:40')],
            ['uniqueid' => 'cob-9002-2', 'disposition' => 'ANSWERED', 'billsec' => 30, 'duration' => 40,
             'start' => $this->en(0, '09:00:00'), 'end' => $this->en(0, '09:00:40')],
        ]);
    }

    /**
     * Mismo arreglo sin importar el orden de las llaves de un objeto JSON (las listas sí en orden). Salvo
     * «realizadas» y «contestadas» de cada día (12-dic): sus llaves (las campañas) van en el orden de antes, el de
     * la gráfica (la más reciente primero); ordenarlas aquí escondía un cambio de ese orden.
     */
    private static function canonico(mixed $v, string $ruta = ''): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        $lista = array_is_list($v);
        foreach ($v as $llave => $valor) {
            $v[$llave] = self::canonico($valor, $ruta . '.' . ($lista ? '*' : $llave));
        }
        if (! $lista && ! preg_match('/^\.por_dia\.\*\.(realizadas|contestadas)$/', $ruta)) {
            ksort($v);
        }

        return $v;
    }

    private function rango(array $q): array
    {
        return [Carbon::parse($q['desde'])->startOfDay(), Carbon::parse($q['hasta'])->endOfDay()];
    }

    private function base(array $q = []): array
    {
        return $q + ['desde' => $this->en(-7, '00:00:00'), 'hasta' => $this->en(1, '00:00:00')];
    }

    private function compara(User $u, string $ruta, array $q): array
    {
        $antes = new TableroAnterior(app(EstadisticasCampanas::class), $u->can('voip.grabaciones.escuchar'), $u->can('cobranza.configure'));
        [$desde, $hasta] = $this->rango($q);
        $oraculo = match ($ruta) {
            'data'     => $antes->data($desde, $hasta, isset($q['campanas']) ? explode(',', $q['campanas']) : []),
            'clientes' => $antes->clientes($desde, $hasta, ['campanas' => isset($q['campanas']) ? explode(',', $q['campanas']) : []] + $q),
            'llamadas' => $antes->llamadas($desde, $hasta, ['campanas' => isset($q['campanas']) ? explode(',', $q['campanas']) : []] + $q),
        };
        $esperado = json_decode(json_encode($oraculo), true);

        $r = $this->actingAs($u)->getJson("/cobranza/dashboard/{$ruta}?" . http_build_query($q))->assertOk();
        $this->assertSame(self::canonico($esperado), self::canonico($r->json()), "{$ruta} " . json_encode($q));

        return $r->json();
    }

    public function test_los_numeros_del_tablero_son_los_de_antes(): void
    {
        $r = $this->compara($this->sinEscuchar, 'data', $this->base());
        // Que la comparación no sea de vacíos: el armado de intentos sí pasó por los casos raros.
        $this->assertSame(136, $r['resumen']['realizadas']);
        $this->assertSame(3, $r['resumen']['contestadas']);
        $this->assertSame(1, $r['resumen']['en_curso']);
        $this->assertSame(1, $r['resumen']['marcaron_1']);
        $this->assertSame(1, $r['resumen']['con_grabacion']);

        $this->compara($this->sinEscuchar, 'data', $this->base(['campanas' => (string) $this->c['a']]));
        $this->compara($this->sinEscuchar, 'data', $this->base(['campanas' => $this->c['a'] . ',' . $this->c['b'] . ',999999']));
        $this->compara($this->conEscuchar, 'data', $this->base(['campanas' => (string) $this->c['d']]));
        $this->compara($this->conEscuchar, 'data', ['desde' => $this->en(-1, '00:00:00'), 'hasta' => $this->en(-1, '00:00:00')]);
        $this->compara($this->conEscuchar, 'data', ['desde' => $this->en(-100, '00:00:00'), 'hasta' => $this->en(-90, '00:00:00')]);
    }

    public function test_cada_dia_las_campanas_van_en_el_orden_de_antes(): void
    {
        // 12-dic: un día en que la campaña más nueva marcó y contestó al último va primero (como antes), no por su
        // número. Sin esto todos los días salían en orden de número y la comparación no lo distinguía.
        $l = $this->llamada($this->c['b'], null, '0000000530', ['estado' => 'contestada']);
        $this->originate($l, $this->en(-1, '19:00:00'), 'cob-9030-1');
        $this->resultado($l, 'ANSWER', $this->en(-1, '19:00:05'), 'cob-9030-1');

        $r = $this->compara($this->sinEscuchar, 'data', $this->base());

        $dia = collect($r['por_dia'])->firstWhere('fecha', substr($this->en(-1, ''), 0, 10));
        $this->assertSame([$this->c['b'], $this->c['a']], array_keys($dia['realizadas']));
        $this->assertSame([$this->c['b'], $this->c['a']], array_keys($dia['contestadas']));
    }

    public function test_los_clientes_son_los_de_antes(): void
    {
        $r = $this->compara($this->conEscuchar, 'clientes', $this->base());
        $this->assertGreaterThan(60, $r['total']);
        foreach ([
            ['contesto' => 'si'], ['contesto' => 'no'], ['buscar' => 'ana'], ['buscar' => 'ANA MAR'], ['buscar' => 'jose'],
            ['buscar' => 'josé'], ['buscar' => '0000000502'], ['buscar' => '0'], ['buscar' => '  50 '], ['buscar' => '%'],
            ['campanas' => (string) $this->c['a']], ['campanas' => (string) $this->c['b'], 'contesto' => 'no', 'por_pagina' => 10, 'pagina' => 3],
            ['por_pagina' => 10, 'pagina' => 2], ['por_pagina' => 10, 'pagina' => 99], ['por_pagina' => 500], ['pagina' => -4],
        ] as $q) {
            $this->compara($this->conEscuchar, 'clientes', $this->base($q));
        }
        $this->compara($this->conEscuchar, 'clientes', ['desde' => $this->en(-100, '00:00:00'), 'hasta' => $this->en(-90, '00:00:00')]);
    }

    public function test_las_llamadas_son_las_de_antes(): void
    {
        $r = $this->compara($this->conEscuchar, 'llamadas', $this->base(['por_pagina' => 10]));
        $this->assertSame(136, $r['total']);
        foreach ([
            ['resultado' => 'contestada'], ['resultado' => 'no_contestadas'], ['resultado' => 'en_curso'], ['resultado' => 'sin_dato'],
            ['resultado' => 'fallida'], ['resultado' => 'ocupado'], ['resultado' => 'otra'], ['marco_1' => 1], ['con_grabacion' => 1], ['con_grabacion' => 1, 'pagina' => 3], ['con_grabacion' => 1, 'resultado' => 'no_contesto'],
            ['dia' => substr($this->en(-1, ''), 0, 10)], ['dia' => 'ayer'], ['buscar' => 'ana'], ['buscar' => '0000000520'],
            ['campanas' => (string) $this->c['a'], 'por_pagina' => 10, 'pagina' => 2], ['por_pagina' => 10, 'pagina' => 14],
            ['por_pagina' => 10, 'pagina' => 7], ['resultado' => 'no_contestadas', 'buscar' => 'ana', 'campanas' => (string) $this->c['b']],
        ] as $q) {
            $this->compara($this->conEscuchar, 'llamadas', $this->base($q));
        }
        $this->compara($this->sinEscuchar, 'llamadas', $this->base(['resultado' => 'contestada']));
    }

    public function test_ninguna_consulta_trae_todo_el_rango(): void
    {
        // Antes se traían todos los eventos de las 136 llamadas del rango (más de 250 filas) para mostrar 10.
        $this->actingAs($this->conEscuchar);
        $this->assertTrue($this->conEscuchar->can('cobranza.view'));   // los permisos ya en memoria
        DB::connection()->getPdo()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [FilasContadas::class, []]);

        foreach (['llamadas' => ['por_pagina' => 10], 'clientes' => ['por_pagina' => 10], 'data' => []] as $ruta => $q) {
            FilasContadas::$consultas = [];
            $this->getJson("/cobranza/dashboard/{$ruta}?" . http_build_query($this->base($q)))->assertOk();
            $this->assertNotEmpty(FilasContadas::$consultas);
            $this->assertLessThanOrEqual(40, FilasContadas::maximoDeCampanas(), "{$ruta}: una consulta trajo demasiadas filas");
        }
    }
}
