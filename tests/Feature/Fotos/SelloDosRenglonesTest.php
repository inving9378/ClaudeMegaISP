<?php

namespace Tests\Feature\Fotos;

use App\Services\Fotos\FotoComunService;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** 30-nov-2026: el sello de la foto de evidencia va en dos renglones (orden y técnico; hora y coordenadas). Sin base. */
class SelloDosRenglonesTest extends TestCase
{
    use CreatesApplication;

    private function blanca(): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'sello') . '.jpg';
        $img = imagecreatetruecolor(1200, 1600);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagejpeg($img, $ruta, 95);
        imagedestroy($img);

        return $ruta;
    }

    /** Brillo (0-255) del pixel a la altura $y, en el borde derecho (donde no llega el texto). */
    private function brillo(string $ruta, int $y): int
    {
        $img = imagecreatefromjpeg($ruta);
        $c = imagecolorat($img, imagesx($img) - 5, $y);
        imagedestroy($img);

        return (int) round(((($c >> 16) & 255) + (($c >> 8) & 255) + ($c & 255)) / 3);
    }

    public function test_dos_renglones_hacen_la_franja_mas_alta_y_uno_queda_igual_que_antes(): void
    {
        $px = (int) round(1200 * FotoComunService::FUENTE_PROPORCION); // 30
        $arribaDeUnRenglon = 1600 - (int) ($px * 1.9) - 10;

        $uno = $this->blanca();
        FotoComunService::procesar($uno, 'Meganet ISP · 30/11/2026 09:04:44 · 19.43260, -99.13320');
        $this->assertGreaterThan(200, $this->brillo($uno, $arribaDeUnRenglon), 'un renglón: arriba de la franja sigue blanco');
        $this->assertLessThan(140, $this->brillo($uno, 1600 - 5), 'un renglón: la franja está al pie');

        $dos = $this->blanca();
        FotoComunService::procesar($dos, "OT #1714 · Técnico de prueba\nMeganet ISP · 30/11/2026 09:04:44 · 19.43260, -99.13320");
        $this->assertLessThan(140, $this->brillo($dos, $arribaDeUnRenglon), 'dos renglones: la franja sube');
        $this->assertGreaterThan(200, $this->brillo($dos, 1600 - (int) ($px * 1.9) - (int) round($px * 1.35) - 10));

        @unlink($uno);
        @unlink($dos);
    }
}
