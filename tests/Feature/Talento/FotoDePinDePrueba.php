<?php

namespace Tests\Feature\Talento;

use Illuminate\Http\UploadedFile;

/**
 * 4-dic-2026: el pin no se guarda sin su foto, y la foto lisa no pasa la revisión (oscura, tapada o movida). Esta es
 * una foto con detalle (cuadros) para las pruebas que solo necesitan crear un pin. Datos sintéticos.
 */
trait FotoDePinDePrueba
{
    protected function fotoDePin(): UploadedFile
    {
        $img = imagecreatetruecolor(600, 800);
        $claro = imagecolorallocate($img, 200, 210, 190);
        $oscuro = imagecolorallocate($img, 40, 60, 70);
        for ($y = 0; $y < 800; $y += 30) {
            for ($x = 0; $x < 600; $x += 30) {
                imagefilledrectangle($img, $x, $y, $x + 29, $y + 29, (($x + $y) / 30) % 2 ? $oscuro : $claro);
            }
        }
        ob_start();
        imagejpeg($img, null, 90);
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent('pin.jpg', ob_get_clean());
    }
}
