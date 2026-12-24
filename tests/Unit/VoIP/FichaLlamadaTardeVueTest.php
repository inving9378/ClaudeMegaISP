<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * Revisión 4 (14-dic): en la ventana del teléfono, la ficha de una llamada que llegaba tarde (la central lenta)
 * se ponía en la llamada siguiente: nombre, saldo y «Verificado» de otro cliente. Corre en Node el código real
 * del componente (cargarFicha y limpiarSesion) con un fetch de mentira que contesta cuando se le pide.
 */
class FichaLlamadaTardeVueTest extends TestCase
{
    private const VUE = 'resources/js/components/megavoz/MegaVozTelefono.vue';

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

    public function test_la_ficha_de_la_llamada_anterior_que_llega_tarde_no_pisa_la_nueva(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $vue = file_get_contents(dirname(__DIR__, 3) . '/' . self::VUE);
        $cargar = self::bloque($vue, 'async cargarFicha(numero) {');
        $limpiar = self::bloque($vue, 'limpiarSesion() {');
        $this->assertNotSame('', $cargar);
        $this->assertNotSame('', $limpiar);

        $js = <<<JS
const pendientes = {};
globalThis.fetch = (url) => new Promise((ok) => { (pendientes[url] ||= []).push((cuerpo, status = 200) => ok({ status, json: async () => cuerpo })); });
const contestar = (n, cuerpo, status) => pendientes['/voip/mi-telefono/ficha/' + n].shift()(cuerpo, status);
globalThis.clearInterval = () => {};
const vm = {
    \$refs: {}, detenerTonoLlamando() {}, soltarMicrofono() {},
    async cargarFicha(numero) { {$cargar} },
    limpiarSesion() { {$limpiar} },
};
(async () => {
    const colgada = vm.cargarFicha('5550000009');        // la central tarda y cuelgan sin otra llamada
    vm.limpiarSesion();
    contestar('5550000009', { found: true, nombre: 'Z' });
    await colgada;
    const sinLlamada = { ficha: vm.fichaCliente, cargando: vm.cargandoFicha };

    const vieja = vm.cargarFicha('5550000001');          // llamada A: la central tarda
    vm.limpiarSesion();                                   // A cuelga
    const nueva = vm.cargarFicha('5550000002');          // llamada B
    contestar('5550000002', { found: true, nombre: 'B' });
    await nueva;
    contestar('5550000001', { found: true, nombre: 'A', verificado: true });
    await vieja;
    const trasColgar = { nombre: vm.fichaCliente && vm.fichaCliente.nombre, cargando: vm.cargandoFicha };

    // Pedir otra vez en la misma llamada: gana la última; la primera, si llega después (aunque sea un 403), no la borra.
    const primera = vm.cargarFicha('5550000003');
    const segunda = vm.cargarFicha('5550000003');
    const [r1, r2] = pendientes['/voip/mi-telefono/ficha/5550000003'];
    r2({ found: true, nombre: 'C' });
    await segunda;
    r1({ message: 'No puedes ver la ficha de este número.' }, 403);
    await primera;
    console.log(JSON.stringify({ sinLlamada, trasColgar, otraVez: vm.fichaCliente && vm.fichaCliente.nombre, aviso: vm.avisoFicha, cargando: vm.cargandoFicha }));
})();
JS;
        $archivo = tempnam(sys_get_temp_dir(), 'ficha') . '.js';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        $this->assertNull($r['sinLlamada']['ficha'], 'tras colgar, la ficha que llega tarde no aparece');
        $this->assertFalse($r['sinLlamada']['cargando']);
        $this->assertSame('B', $r['trasColgar']['nombre'], 'la ficha vieja no pisa la de la llamada nueva');
        $this->assertFalse($r['trasColgar']['cargando']);
        $this->assertSame('C', $r['otraVez']);
        $this->assertSame('', $r['aviso'], 'el 403 viejo no tapa la ficha');
        $this->assertFalse($r['cargando']);
    }
}
