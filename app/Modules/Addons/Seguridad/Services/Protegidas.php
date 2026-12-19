<?php

namespace App\Modules\Addons\Seguridad\Services;

use App\Modules\Addons\Seguridad\Models\Confiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que nunca se bloquea. El agente root vuelve a revisar lo suyo (la máquina y sus redes),
 * pero aquí se rechaza antes, con el motivo a la vista.
 *
 *   - siempre: reservadas (127/8, ::1, enlace local, multicast), las IPs y redes del servidor, las
 *     IPs confiables del panel, los proveedores de las troncales y la red de la oficina
 *     (`voip:ips-confiables`), y la IP de quien está bloqueando;
 *   - además, en lo automático: las redes privadas y la de los clientes (CGNAT 100.64/10). A mano
 *     sí se pueden bloquear (salvo la red del propio servidor).
 */
class Protegidas
{
    private const RESERVADAS = ['0.0.0.0/8', '127.0.0.0/8', '169.254.0.0/16', '224.0.0.0/4', '255.255.255.255/32', '::/128', '::1/128', 'fe80::/10', 'ff00::/8'];

    private const PRIVADAS = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', 'fc00::/7'];

    /** Lista leída hace poco: vence sola para que un proceso largo (el recolector) vea las confiables nuevas. */
    private ?array $cache = null;

    private int $cacheEn = 0;

    private const VIGENCIA_SEG = 30;

    public function __construct(private Agente $agente)
    {
    }

    /** @return string|null por qué no se puede bloquear (null = sí se puede) */
    public function motivo(array $red, bool $automatico = false, ?string $ipQuienPide = null): ?string
    {
        foreach ($this->lista($automatico) as $p) {
            if (Red::traslapan($p['red'], $red)) {
                return $p['nombre'];
            }
        }
        if ($ipQuienPide !== null && ($tuya = Red::parsear($ipQuienPide)) && Red::traslapan($tuya, $red)) {
            return "es tu IP actual ({$tuya['texto']})";
        }

        return null;
    }

    /** @return list<array{red: array, nombre: string, tipo: string}> */
    public function lista(bool $automatico = false): array
    {
        if ($this->cache === null || time() - $this->cacheEn > self::VIGENCIA_SEG) {
            $out = [];
            foreach (self::RESERVADAS as $r) {
                $out[] = ['red' => Red::parsear($r), 'nombre' => "dirección reservada ($r)", 'tipo' => 'reservada'];
            }
            foreach ((array) ($this->agente->estado()['red_local'] ?? []) as $r) {
                if ($red = Red::parsear((string) ($r['red'] ?? ''))) {
                    $out[] = ['red' => $red, 'nombre' => ($r['tipo'] ?? '') === 'propia' ? "IP del servidor ({$red['texto']})" : "red del servidor ({$red['texto']})", 'tipo' => 'servidor'];
                }
            }
            foreach ($this->proveedores() as $p) {
                if ($red = Red::parsear($p)) {
                    $out[] = ['red' => $red, 'nombre' => "proveedor de telefonía u oficina ({$red['texto']})", 'tipo' => 'voip'];
                }
            }
            if (Schema::hasTable('seguridad_confiables')) {
                foreach (Confiable::orderBy('ip')->get() as $c) {
                    if ($red = Red::parsear($c->ip)) {
                        $out[] = ['red' => $red, 'nombre' => "IP confiable ({$red['texto']}" . ($c->nota ? ": {$c->nota}" : '') . ')', 'tipo' => 'confiable'];
                    }
                }
            }
            $this->cache = $out;
            $this->cacheEn = time();
        }
        if (! $automatico) {
            return $this->cache;
        }
        $privadas = array_map(fn ($r) => ['red' => Red::parsear($r), 'nombre' => "red privada o de clientes ($r): solo se bloquea a mano", 'tipo' => 'privada'], self::PRIVADAS);

        return array_merge($this->cache, $privadas);
    }

    /**
     * Proveedores de las troncales y red de la oficina, de VoIP (`voip:ips-confiables`). Se
     * guarda una hora: resuelve nombres por DNS.
     *
     * @return list<string>
     */
    public function proveedores(): array
    {
        return Cache::remember('seguridad:proveedores-voip', 3600, function () {
            if (! array_key_exists('voip:ips-confiables', Artisan::all())) {
                return [];
            }
            try {
                Artisan::call('voip:ips-confiables');
            } catch (\Throwable) {
                return [];
            }

            return array_values(array_filter(array_map('trim', explode("\n", Artisan::output())), fn ($l) => Red::parsear($l) !== null));
        });
    }

    /** Lo que el agente también debe respetar (él ya conoce la máquina y sus redes). */
    public function paraAgente(): array
    {
        return array_values(array_unique(array_map(
            fn ($p) => $p['red']['texto'],
            array_filter($this->lista(), fn ($p) => in_array($p['tipo'], ['voip', 'confiable'], true)),
        )));
    }

    public function olvidar(): void
    {
        $this->cache = null;
    }
}
