<?php

namespace App\Modules\Addons\Seguridad\Services;

/**
 * Lo que MegaISP habla con el agente root (servicio megaisp-seguridad): le deja lo que hay que
 * bloquear en pedido/deseado.json y lee lo que él deja en estado/.
 */
class Agente
{
    /** Más de esto sin latido = el servicio no responde. */
    public const LATIDO_MAX = 60;

    public function dir(string $sub = ''): string
    {
        $base = rtrim((string) config('seguridad.dir', '/var/lib/megaisp-seguridad'), '/');

        return $sub === '' ? $base : "$base/$sub";
    }

    private ?array $estadoCache = null;

    private ?string $estadoClave = null;

    public function estado(): ?array
    {
        $ruta = $this->dir('estado/estado.json');
        clearstatcache(true, $ruta);
        $clave = is_file($ruta) ? $ruta . '@' . filemtime($ruta) . '@' . filesize($ruta) : null;
        if ($clave === null || $clave !== $this->estadoClave) {
            $this->estadoCache = $clave === null ? null : $this->leerJson($ruta);
            $this->estadoClave = $clave;
        }

        return $this->estadoCache;
    }

    public function trafico(): ?array
    {
        return $this->leerJson($this->dir('estado/trafico.json'));
    }

    public function rutaSsh(): string
    {
        return $this->dir('estado/ssh.jsonl');
    }

    /**
     * Cómo está el servicio de protección, para la pantalla.
     *
     * @return array{estado: string, texto: string, latido: ?int, version: ?string, nft_ok: bool, nft_error: ?string, permanentes: int, temporales: int, rechazadas: array, fail2ban: array, deseado_error: ?string, puede_pedir: bool}
     */
    public function resumen(): array
    {
        $e = $this->estado();
        $puedePedir = $this->puedePedir();
        if ($e === null) {
            return [
                'estado' => 'sin_instalar', 'texto' => 'El servicio de protección no está instalado: se ven los ataques, pero los bloqueos no se aplican.',
                'latido' => null, 'version' => null, 'nft_ok' => false, 'nft_error' => null, 'permanentes' => 0, 'temporales' => 0,
                'rechazadas' => [], 'fail2ban' => ['instalado' => false, 'activo' => false, 'jaulas' => []], 'deseado_error' => null,
                'puede_pedir' => $puedePedir, 'bloqueado' => null,
            ];
        }
        $latido = (int) ($e['latido'] ?? 0);
        $vivo = time() - $latido <= self::LATIDO_MAX;
        $nftOk = (bool) ($e['nft']['ok'] ?? false);
        [$estado, $texto] = match (true) {
            ! $vivo   => ['sin_respuesta', 'El servicio de protección no responde desde ' . date('d/m/Y H:i', $latido) . ': los bloqueos ya puestos siguen, pero los nuevos no se aplican.'],
            ! $nftOk  => ['error', 'El servicio de protección corre, pero no pudo aplicar los bloqueos: ' . ($e['nft']['error'] ?? 'error desconocido')],
            ! $puedePedir => ['error', 'MegaISP no puede escribir en ' . $this->dir('pedido') . ': vuelve a correr «Instalar dependencias» del módulo.'],
            default   => ['activo', 'Protección activa'],
        };

        return [
            'estado'        => $estado,
            'texto'         => $texto,
            'latido'        => $latido,
            'version'       => $e['version'] ?? null,
            'nft_ok'        => $nftOk,
            'nft_error'     => $e['nft']['error'] ?? null,
            'permanentes'   => (int) ($e['nft']['permanentes'] ?? 0),
            'temporales'    => (int) ($e['nft']['temporales'] ?? 0),
            'rechazadas'    => array_slice((array) ($e['nft']['rechazadas'] ?? []), 0, 50),
            'bloqueado'     => $e['nft']['bloqueado'] ?? null,
            'aplicado_en'   => $e['nft']['aplicado_en'] ?? null,
            'fail2ban'      => [
                'instalado' => (bool) ($e['fail2ban']['instalado'] ?? false),
                'activo'    => (bool) ($e['fail2ban']['activo'] ?? false),
                'jaulas'    => array_map(fn ($j) => [
                    'nombre'           => $j['nombre'] ?? '',
                    'bloqueadas_ahora' => (int) ($j['bloqueadas_ahora'] ?? 0),
                    'bloqueos_total'   => (int) ($j['bloqueos_total'] ?? 0),
                    'fallos_total'     => (int) ($j['fallos_total'] ?? 0),
                ], (array) ($e['fail2ban']['jaulas'] ?? [])),
            ],
            'deseado_error' => $e['deseado']['error'] ?? null,
            'ssh'           => $e['ssh'] ?? null,
            'puede_pedir'   => $puedePedir,
        ];
    }

    public function vivo(): bool
    {
        $e = $this->estado();

        return $e !== null && time() - (int) ($e['latido'] ?? 0) <= self::LATIDO_MAX;
    }

    public function puedePedir(): bool
    {
        $d = $this->dir('pedido');

        return is_dir($d) && is_writable($d);
    }

    /**
     * Deja el pedido para el agente (escritura atómica: el agente nunca lee un archivo a medias).
     */
    public function pedir(array $deseado): bool
    {
        if (! $this->puedePedir()) {
            return false;
        }
        $ruta = $this->dir('pedido/deseado.json');
        // Igual que el que ya está (sin contar la hora): no se reescribe. Cada archivo nuevo hace
        // que el agente vuelva a cargar los conjuntos de nftables.
        $previo = $this->leerJson($ruta);
        if ($previo !== null && array_diff_key($previo, ['generado' => 1]) === array_diff_key($deseado, ['generado' => 1])) {
            return true;
        }
        $tmp = $ruta . '.' . getmypid() . '.' . bin2hex(random_bytes(3)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($deseado, JSON_UNESCAPED_SLASHES)) === false) {
            return false;
        }
        @chmod($tmp, 0640);

        return @rename($tmp, $ruta);
    }

    private function leerJson(string $ruta): ?array
    {
        if (! is_file($ruta) || ! is_readable($ruta)) {
            return null;
        }
        $d = json_decode((string) @file_get_contents($ruta), true);

        return is_array($d) ? $d : null;
    }
}
