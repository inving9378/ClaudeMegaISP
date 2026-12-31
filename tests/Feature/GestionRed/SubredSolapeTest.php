<?php

namespace Tests\Feature\GestionRed;

use App\Models\Network;
use App\Rules\SubredSinSolape;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Validator;
use Tests\CreatesApplication;

/** #3710: solape de subredes IPv4. Datos inventados (rango 198.51.100.0/24 de documentación). */
class SubredSolapeTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function ok(string $ip, $bm, ?int $ignorar = null): bool
    {
        return Validator::make(['network' => $ip], ['network' => [new SubredSinSolape($bm, $ignorar)]])->passes();
    }

    private function existente(): Network
    {
        return Network::create(['title' => 'Prueba solape', 'network' => '198.51.100.0', 'bm' => '24', 'type_of_use' => 'Estatico']);
    }

    public function test_rechaza_solape_real()
    {
        $this->existente();
        $this->assertFalse($this->ok('198.51.100.128', 25));  // contenida
        $this->assertFalse($this->ok('198.51.100.0', 24));    // igual
        $this->assertFalse($this->ok('198.51.0.0', 16));      // la contiene
    }

    public function test_permite_adyacente_y_ajena()
    {
        $this->existente();
        $this->assertTrue($this->ok('198.51.101.0', 24));
        $this->assertTrue($this->ok('198.51.99.0', 24));
        $this->assertTrue($this->ok('203.0.113.0', 24));
    }

    public function test_al_editar_ignora_la_propia()
    {
        $n = $this->existente();
        $this->assertTrue($this->ok('198.51.100.0', 24, $n->id));
        $this->assertFalse($this->ok('198.51.100.0', 24));
    }
}
