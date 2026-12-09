<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Support\Red\SoloLectura;

/**
 * #2461 — candado doble para que los comandos de datos del mapa escriban fuera de dev.
 *
 * En dev (APP_ENV=local y sin ninguna señal de producción) no hace nada: el trabajo diario no cambia.
 * En cualquier otro entorno, `--aplicar` y las reversas solo escriben si se cumplen las tres:
 *   (a) la variable temporal MAPARED_PERMITIR_APLICAR_PRODUCCION=true en el .env (apagada por defecto);
 *   (b) la confirmación escrita en el comando: --confirmar-produccion="APLICAR EN PRODUCCION";
 *   (c) un respaldo de las tablas que el comando escribe, tomado con `mapared:respaldar-tablas` hace menos de
 *       `respaldo_minutos` y que se verifica al momento (tamaño, sha256 y gzip -t).
 * La simulación no pasa por aquí: sin --aplicar ningún comando escribe. No se cambia APP_ENV de producción.
 * Cada intento en un entorno protegido (negado, autorizado y su resultado) queda en la bitácora.
 */
class CandadoAplicarProduccion
{
    public const FRASE = 'APLICAR EN PRODUCCION';

    /** true = entorno protegido: escribir exige las tres llaves. */
    public function protegido(): bool
    {
        // «testing» cuenta como dev: la suite corre solo contra megaisp_test (guard de la base de pruebas).
        return ! app()->environment(['local', 'testing']) || SoloLectura::esProduccion();
    }

    public function base(): string
    {
        return (string) config('database.connections.'.config('database.default').'.database');
    }

    public function entorno(): string
    {
        return 'APP_ENV='.app()->environment().' · base '.$this->base();
    }

    public function dirRespaldos(): string
    {
        return rtrim((string) config('mapared.aplicar_produccion.respaldo_dir'), '/');
    }

    public function minutos(): int
    {
        return max(1, (int) config('mapared.aplicar_produccion.respaldo_minutos', 60));
    }

    /**
     * Lo que falta para poder escribir; vacío = se puede.
     *
     * @param  string[]  $tablas
     * @return string[]
     */
    public function motivos(string $comando, ?string $confirmacion, array $tablas): array
    {
        $m = [];
        if (! config('mapared.aplicar_produccion.permitir')) {
            $m[] = 'Falta la variable temporal MAPARED_PERMITIR_APLICAR_PRODUCCION=true en el .env (luego: php artisan config:clear).';
        }
        if (trim((string) $confirmacion) !== self::FRASE) {
            $m[] = 'Falta la confirmación escrita: --confirmar-produccion="'.self::FRASE.'".';
        }
        if (! $this->respaldoVigente($tablas)) {
            $m[] = sprintf('No hay un respaldo verificado de %s con menos de %d minutos en %s. Tómalo con: php artisan mapared:respaldar-tablas --para=%s',
                implode(', ', $tablas), $this->minutos(), $this->dirRespaldos(), $comando);
        }

        return $m;
    }

    /**
     * El respaldo más reciente de esta base que cubre todas las tablas, dentro del umbral y verificado.
     *
     * @param  string[]  $tablas
     * @return array<string,mixed>|null  el manifiesto (con 'manifiesto' = su ruta)
     */
    public function respaldoVigente(array $tablas): ?array
    {
        $dir = $this->dirRespaldos();
        $limite = time() - $this->minutos() * 60;
        $mejor = null;
        foreach (glob($dir.'/respaldo-*.json') ?: [] as $f) {
            $m = json_decode((string) @file_get_contents($f), true);
            if (! is_array($m) || ($m['base'] ?? null) !== $this->base()) {
                continue;
            }
            $creado = strtotime((string) ($m['creado'] ?? '')) ?: 0;
            if ($creado < $limite || $creado > time() + 60 || array_diff($tablas, (array) ($m['tablas'] ?? []))) {
                continue;
            }
            if (($mejor['_creado'] ?? 0) >= $creado || ! $this->integro($m, $dir, $limite)) {
                continue;
            }
            $mejor = $m + ['manifiesto' => $f, '_creado' => $creado];
        }
        if ($mejor) {
            unset($mejor['_creado']);
        }

        return $mejor;
    }

    /** El archivo existe en la carpeta de respaldos, no es más viejo que el umbral y su tamaño, sha256 y gzip cuadran. */
    private function integro(array $m, string $dir, int $limite): bool
    {
        $a = (string) ($m['archivo'] ?? '');
        if ($a === '' || ! is_file($a) || realpath(dirname($a)) !== realpath($dir) || filemtime($a) < $limite) {
            return false;
        }
        if (filesize($a) !== (int) ($m['bytes'] ?? -1) || hash_file('sha256', $a) !== ($m['sha256'] ?? '')) {
            return false;
        }
        exec('gzip -t '.escapeshellarg($a).' 2>/dev/null', $o, $rc);

        return $rc === 0;
    }

    /** Bitácora de cada intento en un entorno protegido: archivo de líneas JSON + activity_log (log_name mapared-aplicar). */
    public function registrar(string $comando, string $evento, array $datos = []): void
    {
        $usuario = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;
        $fila = ['ts' => now()->toIso8601String(), 'evento' => $evento, 'comando' => $comando, 'entorno' => app()->environment(),
            'base' => $this->base(), 'usuario_sistema' => $usuario ?: get_current_user(), 'sudo_user' => getenv('SUDO_USER') ?: null,
            'host' => gethostname() ?: null] + $datos;
        $archivo = (string) config('mapared.aplicar_produccion.bitacora');
        if ($archivo !== '') {
            @file_put_contents($archivo, json_encode($fila, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);
        }
        try {
            activity('mapared-aplicar')->withProperties($fila)->log("{$evento}: {$comando}");
        } catch (\Throwable $e) {
            // la línea del archivo ya quedó; sin activity_log no se frena el comando
        }
    }
}
