<?php

namespace Tests\Feature\Fotos;

use App\Services\Fotos\FotoComunService;
use PHPUnit\Framework\TestCase;

/** Item #1733 — FotoComunService con imágenes sintéticas de 12 MP generadas aquí (sin BD ni fotos reales). */
class FotoComunServiceTest extends TestCase
{
    private function sintetica(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($i = 0; $i < 200; $i++) {
            imagefilledellipse($im, random_int(0, $w), random_int(0, $h), random_int(50, 600), random_int(50, 600),
                imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        $ruta = tempnam(sys_get_temp_dir(), 'f2') . '.jpg';
        imagejpeg($im, $ruta, 95);
        imagedestroy($im);

        return $ruta;
    }

    public function test_reduce_12mp_a_1600_y_pesa_menos(): void
    {
        $ruta = $this->sintetica(4000, 3000);
        $antes = filesize($ruta);
        $r = FotoComunService::procesar($ruta, 'Meganet ISP · prueba');
        $this->assertNotNull($r);
        [$w, $h] = getimagesize($ruta);
        $this->assertSame(1600, max($w, $h));
        $this->assertSame($antes, $r['bytes_original']);
        $this->assertSame(filesize($ruta), $r['bytes']);
        $this->assertLessThan($antes, $r['bytes']);
        echo "\nANTES {$antes} B (4000x3000) → DESPUÉS {$r['bytes']} B ({$w}x{$h})\n";
        $this->assertArrayHasKey('exif_json', $r);
        @unlink($ruta);
    }

    public function test_foto_chica_no_se_agranda_y_archivo_invalido_queda_intacto(): void
    {
        $ruta = $this->sintetica(800, 600);
        FotoComunService::procesar($ruta);
        $this->assertSame([800, 600], array_slice(getimagesize($ruta), 0, 2));
        @unlink($ruta);

        $txt = tempnam(sys_get_temp_dir(), 'f2');
        file_put_contents($txt, 'no es imagen');
        $this->assertNull(FotoComunService::procesar($txt));
        $this->assertSame('no es imagen', file_get_contents($txt));
        @unlink($txt);
    }
}
