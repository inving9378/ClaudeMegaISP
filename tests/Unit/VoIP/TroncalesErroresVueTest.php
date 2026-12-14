<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 12-dic (revisión): con «Solo salientes» el campo «Dónde timbran las llamadas que entran» no se ve, y un
 * error del servidor en grupo_entrante_id no salía en ninguna parte (iba a ese campo escondido). Ahora va
 * al aviso de arriba. Corre en Node el código real del componente: lo que hace con un 422.
 */
class TroncalesErroresVueTest extends TestCase
{
    private const VUE = 'resources/js/components/module/voip/VoipTroncales.vue';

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

    /** @return array{errores: array<string, string>, errorModal: string} */
    private function al422(string $direccion, array $errores): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $al422 = self::bloque(file_get_contents(dirname(__DIR__, 3) . '/' . self::VUE), 'if (res.status === 422) {');
        $this->assertNotSame('', $al422, 'el formulario atiende el 422');

        $js = 'const ctx = { guardando: true, errores: {}, errorModal: "", form: ' . json_encode(['direccion' => $direccion]) . ', enfocarPrimerError() {} };'
            . '(function (res) {' . $al422 . '}).call(ctx, ' . json_encode(['status' => 422, 'datos' => ['message' => 'Revisa los datos.', 'errors' => $errores]]) . ');'
            . 'console.log(JSON.stringify({ errores: ctx.errores, errorModal: ctx.errorModal }));';
        $archivo = tempnam(sys_get_temp_dir(), 'troncales');
        file_put_contents($archivo, $js);
        exec(escapeshellarg($node) . ' ' . escapeshellarg($archivo) . ' 2>&1', $salida, $codigo);
        @unlink($archivo);
        $this->assertSame(0, $codigo, implode("\n", $salida));

        return json_decode(implode("\n", $salida), true);
    }

    public function test_con_solo_salientes_el_error_del_grupo_se_ve_arriba(): void
    {
        $aviso = 'Ese grupo está apagado: solo un grupo activo puede recibir las llamadas de una troncal.';

        $r = $this->al422('saliente', ['grupo_entrante_id' => [$aviso]]);

        $this->assertSame($aviso, $r['errorModal']);
    }

    public function test_con_el_campo_a_la_vista_va_en_su_campo(): void
    {
        $aviso = 'Ese grupo está apagado: solo un grupo activo puede recibir las llamadas de una troncal.';

        foreach (['entrante', 'ambas'] as $direccion) {
            $r = $this->al422($direccion, ['grupo_entrante_id' => [$aviso], 'nombre' => ['Ya hay una troncal con ese nombre.']]);

            $this->assertSame($aviso, $r['errores']['grupo_entrante_id'], $direccion);
            $this->assertSame('', $r['errorModal'], "{$direccion}: no se repite arriba");
        }
    }

    public function test_los_errores_sin_campo_siguen_arriba(): void
    {
        $r = $this->al422('entrante', ['contexto' => ['«grupo-7» no es un grupo activo.']]);

        $this->assertSame('«grupo-7» no es un grupo activo.', $r['errorModal']);
    }
}
