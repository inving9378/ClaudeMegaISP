<?php

namespace App\Modules\Addons\Talento\Services;

/**
 * #1711 (R2) — calidad de foto SIN IA, con GD: borrosa, oscura, cortada y huella perceptual (dHash 64 bits).
 * Solo lee la imagen; no la modifica ni guarda su contenido.
 */
class EvidenciaFotoCalidad
{
    public const DEFECTOS = [
        'min_lado_px' => 480,       // por debajo, la foto está recortada/miniatura
        'brillo_min' => 40,         // media de luminancia 0-255
        'nitidez_min' => 40.0,      // varianza del laplaciano (sobre 128 px)
        'banda_vacia_max' => 0.35,  // fracción de un borde que puede ser negro/uniforme
    ];

    /** 30-nov-2026 (Irving): la foto oscura, tapada o movida se rechaza al subirla. Sin fila = encendido. */
    public const CLAVE_RECHAZAR = 'talento_fotos_rechazar_malas';

    public static function rechazoActivo(): bool
    {
        return (\Illuminate\Support\Facades\DB::table('settings')->where('key', self::CLAVE_RECHAZAR)->value('value') ?? '1') !== '0';
    }

    /**
     * 4-dic-2026: por qué la foto no sirve, medida en su centro: 'oscura', 'borrosa' (movida, borrosa o tapada) o null
     * si sirve o no se pudo revisar. La usan la evidencia de las órdenes y la foto de los pines.
     */
    public function motivoRechazo(string $ruta, array $parametros = []): ?string
    {
        try {
            $a = $this->analizarCentro($ruta);
        } catch (\Throwable) {
            return null;
        }
        if (! $a) {
            return null;
        }
        $p = $parametros + self::DEFECTOS;

        return $a['brillo'] < (float) $p['brillo_min'] ? 'oscura' : ($a['nitidez'] < (float) $p['nitidez_min'] ? 'borrosa' : null);
    }

    public static function guardarRechazo(bool $activo): bool
    {
        \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(['key' => self::CLAVE_RECHAZAR], ['value' => $activo ? '1' : '0', 'updated_at' => now()]);

        return self::rechazoActivo();
    }

    /**
     * Brillo y nitidez del CENTRO de la foto (del 5 al 95 % de ancho y del 12 al 82 % de alto): sin el logo de arriba
     * ni el sello de abajo, que agregan bordes nítidos a una foto tapada. null si no se puede leer.
     * @return array{brillo:float,nitidez:float}|null
     */
    public function analizarCentro(string $ruta): ?array
    {
        if (! is_file($ruta) || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $bin = @file_get_contents($ruta);
        $img = $bin === false ? false : @imagecreatefromstring($bin);
        if (! $img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $centro = imagecrop($img, ['x' => (int) ($w * 0.05), 'y' => (int) ($h * 0.12), 'width' => max(1, (int) ($w * 0.9)), 'height' => max(1, (int) ($h * 0.7))]);
        imagedestroy($img);
        if (! $centro) {
            return null;
        }
        $g = $this->gris($centro, 128, max(3, (int) round(128 * imagesy($centro) / max(1, imagesx($centro)))));
        imagedestroy($centro);

        return ['brillo' => round($this->brillo($g), 1), 'nitidez' => round($this->nitidez($g), 1)];
    }

    /** @return array{ancho:int,alto:int,brillo:float,nitidez:float,banda_vacia:float,hash:string}|null null si no se puede leer */
    public function analizar(string $ruta): ?array
    {
        if (! is_file($ruta) || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $bin = @file_get_contents($ruta);
        $img = $bin === false ? false : @imagecreatefromstring($bin);
        if (! $img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $g = $this->gris($img, 128, max(1, (int) round(128 * $h / max(1, $w))));
        imagedestroy($img);

        return [
            'ancho' => $w, 'alto' => $h,
            'brillo' => round($this->brillo($g), 1),
            'nitidez' => round($this->nitidez($g), 1),
            'banda_vacia' => round($this->bandaVacia($g), 3),
            'hash' => $this->dhashDe($g),
        ];
    }

    /** Huella perceptual hexadecimal de 16 caracteres, o null si no se lee la imagen. */
    public function hash(string $ruta): ?string
    {
        return $this->analizar($ruta)['hash'] ?? null;
    }

    public static function distancia(string $a, string $b): int
    {
        $n = 0;
        for ($i = 0; $i < 16; $i++) {
            $n += substr_count(decbin(hexdec($a[$i]) ^ hexdec($b[$i])), '1');
        }

        return $n;
    }

    /** @return array<int,array<int,int>> matriz [y][x] de luminancia */
    private function gris($img, int $w, int $h): array
    {
        $r = imagecreatetruecolor($w, $h);
        imagecopyresampled($r, $img, 0, 0, 0, 0, $w, $h, imagesx($img), imagesy($img));
        $m = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($r, $x, $y);
                $m[$y][$x] = (int) round((0.299 * (($c >> 16) & 255)) + (0.587 * (($c >> 8) & 255)) + (0.114 * ($c & 255)));
            }
        }
        imagedestroy($r);

        return $m;
    }

    private function brillo(array $g): float
    {
        $s = 0;
        $n = 0;
        foreach ($g as $fila) {
            $s += array_sum($fila);
            $n += count($fila);
        }

        return $n ? $s / $n : 0.0;
    }

    /** Varianza del laplaciano: baja = borrosa. */
    private function nitidez(array $g): float
    {
        $h = count($g);
        $w = count($g[0] ?? []);
        if ($h < 3 || $w < 3) {
            return 0.0;
        }
        $v = [];
        for ($y = 1; $y < $h - 1; $y++) {
            for ($x = 1; $x < $w - 1; $x++) {
                $v[] = $g[$y - 1][$x] + $g[$y + 1][$x] + $g[$y][$x - 1] + $g[$y][$x + 1] - 4 * $g[$y][$x];
            }
        }
        $m = array_sum($v) / count($v);
        $s = 0.0;
        foreach ($v as $x) {
            $s += ($x - $m) ** 2;
        }

        return $s / count($v);
    }

    /** Mayor fracción, entre los cuatro bordes, de filas/columnas consecutivas desde el borde casi negras o uniformes. */
    private function bandaVacia(array $g): float
    {
        $h = count($g);
        $w = count($g[0]);
        $uniforme = function (array $linea): bool {
            return (max($linea) - min($linea)) < 6;
        };
        $filas = array_values($g);
        $cols = [];
        for ($x = 0; $x < $w; $x++) {
            $cols[] = array_column($g, $x);
        }
        $cuenta = function (array $lineas) use ($uniforme): int {
            $n = 0;
            foreach ($lineas as $l) {
                if (! $uniforme($l)) {
                    break;
                }
                $n++;
            }

            return $n;
        };

        return max(
            $cuenta($filas) / $h,
            $cuenta(array_reverse($filas)) / $h,
            $cuenta($cols) / $w,
            $cuenta(array_reverse($cols)) / $w,
        );
    }

    private function dhashDe(array $g128): string
    {
        // Reducir a 9x8 promediando bloques de la matriz de grises.
        $h = count($g128);
        $w = count($g128[0]);
        $p = [];
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 9; $x++) {
                $x0 = (int) floor($x * $w / 9);
                $x1 = max($x0 + 1, (int) floor(($x + 1) * $w / 9));
                $y0 = (int) floor($y * $h / 8);
                $y1 = max($y0 + 1, (int) floor(($y + 1) * $h / 8));
                $s = 0;
                $n = 0;
                for ($j = $y0; $j < min($y1, $h); $j++) {
                    for ($i = $x0; $i < min($x1, $w); $i++) {
                        $s += $g128[$j][$i];
                        $n++;
                    }
                }
                $p[$y][$x] = $n ? $s / $n : 0;
            }
        }
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= $p[$y][$x] > $p[$y][$x + 1] ? '1' : '0';
            }
        }
        $hex = '';
        foreach (str_split($bits, 4) as $n) {
            $hex .= dechex(bindec($n));
        }

        return $hex;
    }
}
