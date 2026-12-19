<?php

namespace App\Modules\Addons\Seguridad\Services\Fuentes;

use Illuminate\Support\Facades\DB;

/**
 * Lee de un log solo lo nuevo desde la vez anterior (posición e inodo en seguridad_lecturas).
 *
 * Aguanta la rotación: si el archivo cambió de inodo, primero termina el anterior (si sigue sin
 * comprimir junto a él: «.1» o «-AAAAMMDD») y luego empieza el nuevo desde el principio. Si el
 * archivo se truncó (copytruncate), vuelve a empezar. La primera vez solo lee el final
 * (`$inicial` bytes) para no recorrer un log de gigas.
 */
class LectorIncremental
{
    /**
     * @return array{lineas: list<string>, bytes: int, error: ?string}
     */
    public function leer(string $fuente, string $ruta, int $max = 32 * 1024 * 1024, int $inicial = 8 * 1024 * 1024): array
    {
        clearstatcache(true, $ruta);
        if (! is_file($ruta)) {
            return ['lineas' => [], 'bytes' => 0, 'error' => 'no existe'];
        }
        if (! is_readable($ruta)) {
            return ['lineas' => [], 'bytes' => 0, 'error' => 'sin permiso de lectura'];
        }
        $st = stat($ruta);
        $previo = DB::table('seguridad_lecturas')->where('fuente', $fuente)->first();
        $texto = '';

        if ($previo === null || $previo->inodo === null) {
            $pos = max(0, $st['size'] - $inicial);
            [$bloque, $leido] = $this->bloque($ruta, $pos, $max);
            // Empezando a media línea: se descarta ese pedazo.
            if ($pos > 0 && ($nl = strpos($bloque, "\n")) !== false) {
                $bloque = substr($bloque, $nl + 1);
            }
            $texto = $bloque;
            $pos += $leido;
        } elseif ((int) $previo->inodo !== (int) $st['ino']) {
            $anterior = $this->rotado($ruta, (int) $previo->inodo);
            if ($anterior !== null) {
                [$bloque] = $this->bloque($anterior, (int) $previo->posicion, $max);
                $texto = $bloque;
            }
            [$bloque, $leido] = $this->bloque($ruta, 0, max(0, $max - strlen($texto)));
            $texto .= $bloque;
            $pos = $leido;
        } else {
            $pos = (int) $previo->posicion;
            if ($st['size'] < $pos) {
                $pos = 0;
            }
            [$bloque, $leido] = $this->bloque($ruta, $pos, $max);
            $texto = $bloque;
            $pos += $leido;
        }

        DB::table('seguridad_lecturas')->updateOrInsert(
            ['fuente' => $fuente],
            ['inodo' => $st['ino'], 'posicion' => $pos, 'updated_at' => now()],
        );

        $lineas = $texto === '' ? [] : explode("\n", rtrim($texto, "\n"));

        return ['lineas' => $lineas, 'bytes' => strlen($texto), 'error' => null];
    }

    /**
     * Desde $pos hasta $max bytes, cortado en la última línea completa.
     *
     * @return array{0: string, 1: int} [texto, bytes consumidos]
     */
    private function bloque(string $ruta, int $pos, int $max): array
    {
        if ($max <= 0) {
            return ['', 0];
        }
        $fh = @fopen($ruta, 'rb');
        if (! $fh) {
            return ['', 0];
        }
        fseek($fh, $pos);
        $datos = (string) fread($fh, $max);
        fclose($fh);
        $fin = strrpos($datos, "\n");
        if ($fin === false) {
            return ['', 0];
        }

        return [substr($datos, 0, $fin + 1), $fin + 1];
    }

    private function rotado(string $ruta, int $inodo): ?string
    {
        $candidatos = array_merge([$ruta . '.1', $ruta . '.0'], glob($ruta . '-[0-9]*') ?: []);
        foreach ($candidatos as $c) {
            if (str_ends_with($c, '.gz') || ! is_file($c) || ! is_readable($c)) {
                continue;
            }
            $st = @stat($c);
            if ($st && (int) $st['ino'] === $inodo) {
                return $c;
            }
        }

        return null;
    }
}
