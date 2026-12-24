<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 12-dic: el formulario de grupos de timbrado mostraba los errores del servidor como la lista cruda de
 * Laravel (["Ya existe…"]), y los de los campos sin lugar propio (miembros, estrategia…) no se veían.
 * Corre en Node el código real del componente: lo que hace con un 422 y la lista de «otros errores».
 */
class GruposTimbradoErroresVueTest extends TestCase
{
    private const VUE = 'resources/js/components/module/voip/VoipGruposTimbrado.vue';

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

    private function correr(array $errores): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $vue = file_get_contents(dirname(__DIR__, 3) . '/' . self::VUE);
        $al422 = self::bloque($vue, 'if (r?.status === 422) {');
        $otros = self::bloque($vue, 'otrosErrores() {');
        $this->assertNotSame('', $al422, 'el formulario atiende el 422');

        $js = 'const ctx = { errores: {} };'
            . '(function (body) {' . $al422 . '}).call(ctx, ' . json_encode(['message' => 'Revisa los datos.', 'errors' => $errores]) . ');'
            . 'let otros = null;'
            . ($otros !== '' ? 'otros = (function () {' . $otros . '}).call(ctx);' : '')
            . 'console.log(JSON.stringify({ errores: ctx.errores, otros }));';
        $archivo = tempnam(sys_get_temp_dir(), 'grupos');
        file_put_contents($archivo, $js);
        exec(escapeshellarg($node) . ' ' . escapeshellarg($archivo) . ' 2>&1', $salida, $codigo);
        @unlink($archivo);
        $this->assertSame(0, $codigo, implode("\n", $salida));

        return json_decode(implode("\n", $salida), true);
    }

    public function test_cada_campo_muestra_su_primer_mensaje_como_texto(): void
    {
        $r = $this->correr([
            'nombre'    => ['Ya existe un grupo con ese nombre.', 'Otro mensaje'],
            'ring_time' => ['El tiempo de timbrado va de 5 a 120 segundos.'],
            'activo'    => ['Este grupo recibe las llamadas de la troncal «Proveedor».'],
        ]);

        $this->assertSame('Ya existe un grupo con ese nombre.', $r['errores']['nombre']);
        $this->assertSame('El tiempo de timbrado va de 5 a 120 segundos.', $r['errores']['ring_time']);
        $this->assertSame('Este grupo recibe las llamadas de la troncal «Proveedor».', $r['errores']['activo']);
        $this->assertSame([], $r['otros'], 'los que tienen su lugar no se repiten abajo');
    }

    public function test_los_errores_sin_lugar_propio_tambien_se_ven(): void
    {
        $r = $this->correr(['miembros.0.id' => ['Esa extensión ya no existe.'], 'estrategia' => ['Elige una estrategia de la lista.']]);

        $this->assertSame(['Esa extensión ya no existe.', 'Elige una estrategia de la lista.'], $r['otros']);
    }

    public function test_cada_campo_con_lugar_lo_muestra_en_la_pantalla(): void
    {
        $vue = file_get_contents(dirname(__DIR__, 3) . '/' . self::VUE);
        foreach (['nombre', 'ring_time', 'activo'] as $campo) {
            $this->assertStringContainsString("{{ errores.{$campo} }}", $vue, $campo);
        }
        $this->assertStringContainsString('v-for="(m, i) in otrosErrores"', $vue);
        $this->assertStringNotContainsString('[].concat(errores', $vue);
    }
}
