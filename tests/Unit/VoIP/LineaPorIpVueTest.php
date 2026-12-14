<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 14-dic (Irving): Config. VoIP de Campañas, «Por IP, sin contraseña». Corre en Node el código real del
 * componente: lo que manda «Guardar» (por IP nunca va una contraseña, aunque se haya escrito antes de
 * cambiar de opción) y que cambiar de opción cuenta como cambio sin guardar.
 */
class LineaPorIpVueTest extends TestCase
{
    private const VUE = 'resources/js/components/module/cobranza/CobranzaVoipConfig.vue';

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

    public function test_por_ip_no_manda_contrasena_y_cambiar_de_opcion_es_un_cambio(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $vue = file_get_contents(dirname(__DIR__, 3) . '/' . self::VUE);
        $guardar = self::bloque($vue, 'async guardar() {');
        $this->assertNotSame('', $guardar);
        $desde = strpos($vue, 'const FORM_VACIO = {');
        $huella = strpos($vue, 'const huella = ');
        $this->assertNotFalse($desde);
        $this->assertNotFalse($huella);
        $constantes = substr($vue, $desde, strpos($vue, "\n", $huella) - $desde);   // FORM_VACIO … huella

        // Sin la contraseña en pantalla cuando es por IP.
        $this->assertMatchesRegularExpression('/<div v-if="!form\.por_ip" class="cp-campo-grupo">\s*<label for="cvc-secret"/', $vue);

        $js = <<<JS
{$constantes}
const enviados = [];
globalThis.axios = { post: async (url, datos) => { enviados.push(datos); return { data: { ok: true } }; } };
const vm = (form) => ({
    form: { ...FORM_VACIO, sip_host: 'sip.proveedor.test', ...form }, baseUrl: '/cobranza', csrfToken: 'x',
    guardando: false, errors: {}, async cargar() {},
    async guardar() { {$guardar} },
});
(async () => {
    await vm({ por_ip: true, sip_username: 'cuenta', sip_secret: 'escrita-antes' }).guardar();
    await vm({ por_ip: false, sip_username: 'cuenta', sip_secret: '' }).guardar();
    await vm({ por_ip: false, sip_username: 'cuenta', sip_secret: 'clave-nueva' }).guardar();
    console.log(JSON.stringify({
        enviados,
        cambio: huella({ ...FORM_VACIO, por_ip: true }) !== huella(FORM_VACIO),
        porOmision: FORM_VACIO.por_ip,
    }));
})();
JS;
        $archivo = tempnam(sys_get_temp_dir(), 'linea') . '.js';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        [$porIp, $sinEscribir, $conClave] = $r['enviados'];
        $this->assertTrue($porIp['por_ip']);
        $this->assertArrayNotHasKey('sip_secret', $porIp, 'por IP no va contraseña, aunque se haya escrito');
        $this->assertFalse($sinEscribir['por_ip']);
        $this->assertArrayNotHasKey('sip_secret', $sinEscribir, 'vacía: se conserva la guardada');
        $this->assertSame('clave-nueva', $conClave['sip_secret']);
        $this->assertTrue($r['cambio'], 'cambiar de opción marca «Cambios sin guardar»');
        $this->assertFalse($r['porOmision'], 'por omisión, con usuario y contraseña');
    }
}
