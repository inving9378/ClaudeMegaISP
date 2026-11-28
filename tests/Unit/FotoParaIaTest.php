<?php

namespace Tests\Unit;

use App\Services\Fotos\FotoComunService;
use Intervention\Image\ImageManagerStatic as Image;
use PHPUnit\Framework\TestCase;

class FotoParaIaTest extends TestCase
{
    public function test_reduce_a_1600_en_memoria(): void
    {
        $bytes = (string) Image::canvas(3060, 4080, '#336699')->encode('jpg', 70);
        $r = FotoComunService::paraIa($bytes);
        $med = getimagesizefromstring(base64_decode($r['data']));
        $this->assertSame('image/jpeg', $r['mime']);
        $this->assertSame(1600, max($med[0], $med[1]));
        $this->assertLessThan(strlen($bytes), strlen(base64_decode($r['data'])));
    }

    public function test_foto_chica_no_se_agranda_y_basura_pasa_igual(): void
    {
        $bytes = (string) Image::canvas(400, 300, '#336699')->encode('jpg', 70);
        $med = getimagesizefromstring(base64_decode(FotoComunService::paraIa($bytes)['data']));
        $this->assertSame(400, $med[0]);
        $this->assertSame(base64_encode('no-imagen'), FotoComunService::paraIa('no-imagen')['data']);
    }
}
