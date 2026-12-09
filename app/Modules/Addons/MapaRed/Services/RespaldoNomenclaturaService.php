<?php

namespace App\Modules\Addons\MapaRed\Services;

/**
 * #2391 (Nomenclatura F4, 2/3) — volcado previo de las 5 tablas que toca el ligado por lotes, a una carpeta
 * fuera del repo. Falla (null) si la carpeta no existe, no se puede escribir o el volcado queda vacío.
 */
class RespaldoNomenclaturaService
{
    public const TABLAS = ['nomenclatures', 'client_additional_information', 'mapared_devices', 'mapared_devices_ports', 'mapared_devices_ports_connections'];

    public function dirPorDefecto(): string
    {
        return rtrim((string) config('mapared.nomenclatura_respaldo_dir'), '/');
    }

    /** @return array{ok:bool,archivo:?string,error:?string} */
    public function respaldar(?string $dir = null, string $sello = null): array
    {
        return $this->respaldarTablas(self::TABLAS, $dir, $sello);
    }

    /**
     * #2461 — el mismo volcado para cualquier lista de tablas (lo usa `mapared:respaldar-tablas`).
     *
     * @param  string[]  $tablas
     * @return array{ok:bool,archivo:?string,error:?string}
     */
    public function respaldarTablas(array $tablas, ?string $dir = null, string $sello = null): array
    {
        $dir = rtrim($dir ?: $this->dirPorDefecto(), '/');
        if (! is_dir($dir) || ! is_writable($dir)) {
            return ['ok' => false, 'archivo' => null, 'error' => "La carpeta de respaldo no existe o no se puede escribir: $dir"];
        }
        $archivo = $dir.'/respaldo-'.($sello ?: date('Ymd-His')).'.sql.gz';
        $c = config('database.connections.mysql');
        $cmd = sprintf('set -o pipefail; MYSQL_PWD=%s mysqldump --single-transaction --no-tablespaces -h %s -u %s %s %s | gzip > %s',
            escapeshellarg((string) $c['password']), escapeshellarg((string) $c['host']), escapeshellarg((string) $c['username']),
            escapeshellarg((string) $c['database']), implode(' ', array_map('escapeshellarg', $tablas)), escapeshellarg($archivo));
        exec('bash -c '.escapeshellarg($cmd), $o, $rc);
        if ($rc !== 0 || ! is_file($archivo) || filesize($archivo) < 100) {
            @unlink($archivo);

            return ['ok' => false, 'archivo' => null, 'error' => 'El volcado de las '.count($tablas).' tablas falló o quedó vacío.'];
        }
        @chmod($archivo, 0640);

        return ['ok' => true, 'archivo' => $archivo, 'error' => null];
    }
}
