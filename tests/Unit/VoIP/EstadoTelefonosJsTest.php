<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 18-dic: Extensiones y Grupos de timbrado tardaban en ver a quien acababa de conectarse (consultaban cada 30 s
 * y, al cargar, antes de que el teléfono web de la misma pestaña terminara de registrarse), y «Verificar» decía
 * «online» junto a «Desconectada». Corre en Node el código real de estadoTelefonos.js y de verificar(), y revisa
 * que las dos pantallas y el teléfono web lo usen.
 */
class EstadoTelefonosJsTest extends TestCase
{
    private const MODULO = 'resources/js/components/module/voip/estadoTelefonos.js';
    private const EXTENSIONES = 'resources/js/components/module/voip/VoipExtensiones.vue';
    private const GRUPOS = 'resources/js/components/module/voip/VoipGruposTimbrado.vue';
    private const TELEFONO = 'resources/js/components/megavoz/MegaVozTelefono.vue';

    private static function raiz(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function bloque(string $codigo, string $inicio): string
    {
        $i = strpos($codigo, $inicio);
        if ($i === false) {
            return '';
        }
        $i += strlen($inicio);
        for ($nivel = 1, $j = $i; $j < strlen($codigo) && $nivel > 0; $j++) {
            $nivel += ['{' => 1, '}' => -1][$codigo[$j]] ?? 0;
        }

        return substr($codigo, $i, $j - $i - 1);
    }

    private function node(string $js): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $archivo = tempnam(sys_get_temp_dir(), 'estados') . '.mjs';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    public function test_consulta_al_empezar_cada_vuelta_al_registrarse_y_al_volver_a_la_pestana(): void
    {
        $modulo = json_encode('file://' . self::raiz() . '/' . self::MODULO);
        $r = $this->node(<<<JS
const { vigilarEstados, avisarRegistro, CADA_MS, EVENTO_REGISTRO } = await import({$modulo});
const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
const ventana = new EventTarget();
const documento = new EventTarget();
documento.visibilityState = 'visible';
let veces = 0;
const detalles = [];
ventana.addEventListener(EVENTO_REGISTRO, (e) => detalles.push(e.detail));

const parar = vigilarEstados(() => { veces++; }, { ventana, documento, cadaMs: 40 });
const r = { alEmpezar: veces };
avisarRegistro(2012, true, ventana);
await espera(5);
r.alRegistrarse = veces;
await espera(100);
r.conVueltas = veces;
documento.visibilityState = 'hidden';
const oculta = veces;
await espera(130);
r.ocultaSinConsultar = veces - oculta;
documento.visibilityState = 'visible';
documento.dispatchEvent(new Event('visibilitychange'));   // oculta no había ninguna en vuelo: sale enseguida
r.alVolver = veces - oculta;
parar();
const parada = veces;
avisarRegistro('2012', false, ventana);
documento.dispatchEvent(new Event('visibilitychange'));
await espera(100);
r.despuesDeParar = veces - parada;
r.detalles = detalles;
r.cadaMs = CADA_MS;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(1, $r['alEmpezar'], 'consulta al montar');
        $this->assertSame(2, $r['alRegistrarse'], 'consulta en cuanto el teléfono web se registra');
        $this->assertGreaterThanOrEqual(3, $r['conVueltas'], 'sigue consultando cada vuelta');
        $this->assertSame(0, $r['ocultaSinConsultar'], 'con la pestaña oculta no consulta');
        $this->assertSame(1, $r['alVolver'], 'consulta al volver a la pestaña');
        $this->assertSame(0, $r['despuesDeParar'], 'al salir de la pantalla deja de consultar');
        $this->assertSame([['numero' => '2012', 'registrado' => true], ['numero' => '2012', 'registrado' => false]], $r['detalles']);
        $this->assertSame(10000, $r['cadaMs']);
    }

    /** Revisión: con una consulta en vuelo, los avisos se juntan en una sola más, que sale al terminar la primera. */
    public function test_una_sola_consulta_a_la_vez_y_la_ultima_sale_despues(): void
    {
        $modulo = json_encode('file://' . self::raiz() . '/' . self::MODULO);
        $r = $this->node(<<<JS
const { vigilarEstados, avisarRegistro } = await import({$modulo});
const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
const ventana = new EventTarget();
const documento = new EventTarget();
documento.visibilityState = 'visible';
let enVuelo = 0, maximo = 0;
const eventos = [];
const cargar = async () => {
    const n = eventos.filter((e) => e.startsWith('empieza')).length + 1;
    enVuelo++; maximo = Math.max(maximo, enVuelo); eventos.push('empieza ' + n);
    await espera(200);
    enVuelo--; eventos.push('termina ' + n);
};
const parar = vigilarEstados(cargar, { ventana, documento, cadaMs: 30 });
await espera(10);
avisarRegistro('2012', true, ventana);          // llega con la del arranque en vuelo
avisarRegistro('2012', false, ventana);
avisarRegistro('2012', true, ventana);
await espera(60);                                // y pasan vueltas del intervalo con ella en vuelo
const r = { mientras: [...eventos] };
await espera(400);                               // la 1.ª termina a los 200 ms y la 2.ª a los 400
r.despues = eventos.slice(0, 4);
r.maximo = maximo;
parar();
const alParar = eventos.length;
await espera(500);
r.trasParar = eventos.length - alParar;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['empieza 1'], $r['mientras'], 'con una en vuelo no sale otra');
        $this->assertSame(['empieza 1', 'termina 1', 'empieza 2', 'termina 2'], $r['despues'], 'la del aviso sale al terminar la anterior');
        $this->assertSame(1, $r['maximo'], 'nunca dos a la vez');
        $this->assertLessThanOrEqual(1, $r['trasParar'], 'al salir de la pantalla no empieza ninguna nueva');
    }

    /** Revisión: en Grupos, si una consulta falla después de otra buena, avisa y no deja el verde viejo. */
    public function test_grupos_avisa_si_una_consulta_falla_despues_de_otra_buena(): void
    {
        $vue = file_get_contents(self::raiz() . '/' . self::GRUPOS);
        $cargar = self::bloque($vue, 'async cargarEstados() {');
        $this->assertNotSame('', $cargar);

        $r = $this->node(<<<JS
const respuestas = [
    async () => ({ ok: true, json: async () => ({ conectadas: ['2012'] }) }),
    async () => ({ ok: false, json: async () => ({ error: 'x' }) }),
    async () => ({ ok: true, json: async () => ({ conectadas: ['2012'] }) }),
    async () => { throw new Error('sin red'); },
];
globalThis.fetch = async () => respuestas.shift()();
const vm = {
    baseUrl: '/voip', conectadas: [], estadosCargados: false, headers() { return {}; },
    async cargarEstados() { {$cargar} },
};
const pasos = [];
for (let i = 0; i < 4; i++) { await vm.cargarEstados(); pasos.push([vm.conectadas, vm.estadosCargados]); }
console.log(JSON.stringify(pasos));
JS);

        $this->assertSame([[['2012'], true], [[], false], [['2012'], true], [[], false]], $r);
    }

    public function test_verificar_vuelve_a_consultar_la_lista(): void
    {
        $vue = file_get_contents(self::raiz() . '/' . self::EXTENSIONES);
        $verificar = self::bloque($vue, 'async verificar(e) {');
        $this->assertNotSame('', $verificar);

        $r = $this->node(<<<JS
const orden = [];
globalThis.fetch = async (url) => { orden.push('verificar ' + url); return { json: async () => ({ ok: true, estado: 'online' }) }; };
const VERIFICACION_MS = 1000;
const vm = {
    baseUrl: '/voip', verificando: null, verificaciones: {}, conectadas: [], estadosCargados: null,
    headers() { return {}; },
    async cargarEstados() { orden.push('estados'); this.conectadas = ['2012']; this.estadosCargados = true; },
    async verificar(e) { {$verificar} },
};
await vm.verificar({ id: 7, numero: '2012' });
const { estado, numero, conectada } = vm.verificaciones[7];
console.log(JSON.stringify({ orden, estado, numero, conectada, verificando: vm.verificando }));
JS);

        $this->assertSame(['verificar /voip/extensiones/7/verificar', 'estados'], $r['orden']);
        $this->assertSame(['online', '2012', true], [$r['estado'], $r['numero'], $r['conectada']], 'con lo que dice la lista ya al día');
        $this->assertNull($r['verificando']);
    }

    public function test_las_pantallas_y_el_telefono_web_lo_usan(): void
    {
        foreach ([self::EXTENSIONES, self::GRUPOS] as $archivo) {
            $vue = file_get_contents(self::raiz() . '/' . $archivo);
            $this->assertStringContainsString("import { vigilarEstados } from './estadoTelefonos.js';", $vue, $archivo);
            $this->assertStringContainsString('this.dejarDeVigilar = vigilarEstados(() => this.cargarEstados());', self::bloque($vue, 'mounted() {'), $archivo);
            $this->assertMatchesRegularExpression('/(unmounted|beforeUnmount)\(\) \{\s*this\.dejarDeVigilar\?\.\(\);/', $vue, $archivo);
            $this->assertStringNotContainsString('30000', $vue, $archivo);
        }

        $telefono = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $this->assertStringContainsString("import { avisarRegistro } from '../module/voip/estadoTelefonos.js';", $telefono);
        $this->assertMatchesRegularExpression("/ua\.on\('registered', \(\) => \{[^}]*avisarRegistro\(cred\.numero, true\);/", $telefono);
        $this->assertMatchesRegularExpression("/ua\.on\('unregistered', \(\) => \{[^}]*avisarRegistro\(cred\.numero, false\);/", $telefono);
        $this->assertMatchesRegularExpression("/ua\.on\('registrationFailed', \(\) => \{[^}]*avisarRegistro\(cred\.numero, false\);/", $telefono);
    }
}
