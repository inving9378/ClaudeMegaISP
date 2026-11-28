<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\DisposicionLienzo;
use PHPUnit\Framework\TestCase;

/**
 * #1332 — la copia JavaScript de las reglas del lienzo (helper/lienzoSite.js, la que avisa al soltar)
 * da lo mismo que la PHP (Support/DisposicionLienzo.php, la que valida al guardar). Corre el JS real.
 */
class MapaRedLienzoJsTest extends TestCase
{
    private static ?array $r = null;

    private function r(): array
    {
        if (self::$r !== null) {
            return self::$r;
        }
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/lienzoSite.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");

        return self::$r = json_decode($salida, true);
    }

    private function rack(int $id, int $x, int $y, int $ancho = 200, int $alto = 300): array
    {
        return ['clave' => "rack-{$id}", 'tipo' => 'rack', 'nombre' => "Rack - {$id}", 'x' => $x, 'y' => $y, 'ancho' => $ancho, 'alto' => $alto];
    }

    private function entrada(int $id, int $x, int $y): array
    {
        return ['clave' => "entrada-{$id}", 'tipo' => 'entrada', 'nombre' => "Entrada {$id}", 'x' => $x, 'y' => $y, 'ancho' => 150, 'alto' => 100];
    }

    public function test_los_conflictos_son_iguales_en_js_y_php(): void
    {
        $c = fn (array $cajas, array $movidas, ?array $cuarto = null) => DisposicionLienzo::conflictos($cajas, $movidas, 80, 10, 20, $cuarto);
        $casos = [
            'encima' => $c([$this->rack(1, 20, 20), $this->rack(2, 100, 20)], ['rack-2']),
            'pasillo_79' => $c([$this->rack(1, 20, 20), $this->rack(2, 299, 20)], ['rack-2']),
            'pasillo_80' => $c([$this->rack(1, 20, 20), $this->rack(2, 300, 20)], ['rack-2']),
            'entrada_10' => $c([$this->rack(1, 20, 20), $this->entrada(5, 230, 20)], ['entrada-5']),
            'entrada_5' => $c([$this->rack(1, 20, 20), $this->entrada(5, 225, 20)], ['entrada-5']),
            'orilla' => $c([$this->rack(1, 10, 20)], ['rack-1']),
            'solo_movido' => $c([$this->rack(1, 20, 20), $this->rack(2, 20, 20), $this->rack(3, 600, 20)], ['rack-3']),
            'fuera_cuarto' => $c([$this->rack(1, 400, 20)], ['rack-1'], ['ancho' => 500, 'alto' => 400]),
            'dentro_cuarto' => $c([$this->rack(1, 280, 20)], ['rack-1'], ['ancho' => 500, 'alto' => 400]),
            'entrada_fuera_cuarto' => $c([$this->entrada(5, 900, 20)], ['entrada-5'], ['ancho' => 500, 'alto' => 400]),
            'cuarto_chico' => $c([$this->rack(1, 280, 20)], ['cuarto'], ['ancho' => 400, 'alto' => 400]),
        ];
        foreach ($casos as $clave => $php) {
            $this->assertSame($php, $this->r()[$clave], $clave);
        }
    }

    public function test_ajuste_a_cuadricula_y_primer_hueco(): void
    {
        $this->assertSame([130, 20, 30], $this->r()['ajustar']);
        $this->assertSame(['x' => 20, 'y' => 20], $this->r()['hueco_vacio']);
        // Junto al rack 1 (termina en 220) más el pasillo de 80.
        $this->assertSame(['x' => 300, 'y' => 20], $this->r()['hueco_al_lado']);
        // Si a la derecha ya no cabe, va debajo (termina en 320) más el pasillo.
        $this->assertSame(['x' => 20, 'y' => 400], $this->r()['hueco_abajo']);
    }
}
