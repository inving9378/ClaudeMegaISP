<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Nomenclatura\NomenclaturaCliente;
use App\Modules\Addons\MapaRed\Services\LigaClienteRedService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #1621 — auditoría de SOLO LECTURA de la nomenclatura de clientes (tabla nomenclatures).
 * Reporta: formato inválido y zona inexistente en el site (mapared_devices_ports.zone + data.zonas.codigo).
 * El puerto vs razón del splitter queda «sin determinar»: no hay liga confiable cliente → puerto NAP → splitter.
 * Salida: conteos e ids (id de nomenclatura, client_id). Nunca nombres, direcciones ni teléfonos.
 */
class NomenclaturaAuditarCommand extends Command
{
    protected $signature = 'mapared:nomenclatura-auditar {--site= : id del site (capa) para validar zonas contra él} {--limite=0 : máximo de filas a recorrer (0 = todas)} {--ids=20 : máximo de ids a listar por tipo} {--contra-liga : compara contra la liga real cliente→NAP→PON (LigaClienteRedService, #1631); sin --limite recorre máx. 500 filas}';

    protected $description = '#1621: audita (solo lectura) la nomenclatura de clientes: formato, zona existente y puerto.';

    public function handle(): int
    {
        $nom = new NomenclaturaCliente();
        $limite = max(0, (int) $this->option('limite'));
        $maxIds = max(0, (int) $this->option('ids'));
        $zonas = $this->zonasValidas($this->option('site'));
        $contraLiga = (bool) $this->option('contra-liga');
        if ($contraLiga && $limite === 0) {
            $limite = 500;
        }
        $liga = $contraLiga ? new LigaClienteRedService() : null;
        $l = ['puerto_fuera_de_razon' => [], 'caja_distinta' => [], 'zona_distinta' => []];
        $nl = ['puerto_fuera_de_razon' => 0, 'caja_distinta' => 0, 'zona_distinta' => 0, 'sin_determinar' => 0, 'ligados' => 0];

        $total = 0;
        $c = ['formato_invalido' => [], 'zona_inexistente' => [], 'puerto_sin_determinar' => 0];
        $n = ['formato_invalido' => 0, 'zona_inexistente' => 0];

        $q = DB::table('nomenclatures')->select('id', 'client_id', 'name')->orderBy('id');
        foreach ($q->lazyById(2000) as $fila) {
            if ($limite > 0 && $total >= $limite) {
                break;
            }
            $total++;
            $p = $nom->descomponer((string) $fila->name);
            if ($p === null) {
                $n['formato_invalido']++;
                if (count($c['formato_invalido']) < $maxIds) {
                    $c['formato_invalido'][] = "{$fila->id}/{$fila->client_id}";
                }
                continue;
            }
            if ($liga) {
                $this->compararContraLiga($liga, $fila, $p, $nl, $l, $maxIds);
            } else {
                $c['puerto_sin_determinar']++;
            }
            if ($zonas !== null && ! isset($zonas[strtoupper($p['distrito'])][$p['zona']])) {
                $n['zona_inexistente']++;
                if (count($c['zona_inexistente']) < $maxIds) {
                    $c['zona_inexistente'][] = "{$fila->id}/{$fila->client_id}";
                }
            }
        }

        $this->info("== Auditoría de nomenclatura (#1621, solo lectura) — filas recorridas: {$total} ==");
        $this->line("Formato inválido: {$n['formato_invalido']}");
        $this->listar($c['formato_invalido']);
        if ($zonas === null) {
            $this->line('Zona inexistente: sin determinar (ningún site con código de distrito y zonas configuradas).');
        } else {
            $this->line("Zona inexistente en el site: {$n['zona_inexistente']}");
            $this->listar($c['zona_inexistente']);
        }
        if ($liga) {
            $this->line("Contra la liga (#1632): ligados {$nl['ligados']}, sin determinar {$nl['sin_determinar']}");
            $this->line("Puerto mayor que la razón del splitter: {$nl['puerto_fuera_de_razon']}");
            $this->listar($l['puerto_fuera_de_razon']);
            $this->line("Caja distinta a la de la liga: {$nl['caja_distinta']}");
            $this->listar($l['caja_distinta']);
            $this->line("Zona distinta a la de la liga: {$nl['zona_distinta']}");
            $this->listar($l['zona_distinta']);
        } else {
            $this->line("Puerto vs razón del splitter: sin determinar en {$c['puerto_sin_determinar']} (no hay liga confiable cliente → puerto de NAP → splitter).");
        }

        return self::SUCCESS;
    }

    /** Solo lectura. Sin liga o sin dato comparable cuenta como «sin determinar»; nunca se afirma sin evidencia. */
    private function compararContraLiga(LigaClienteRedService $svc, object $fila, array $p, array &$n, array &$ids, int $maxIds): void
    {
        // #3296: nomenclatures.client_id es clients.id; los puertos del mapa guardan la ficha.
        $ficha = $fila->client_id ? DB::table('client_main_information')->where('client_id', $fila->client_id)->whereNull('deleted_at')->orderBy('id')->value('id') : null;
        $res = $ficha ? $svc->paraCliente((int) $ficha) : null;
        $liga = $res['liga'] ?? null;
        if (! $liga) {
            $n['sin_determinar']++;

            return;
        }
        $n['ligados']++;
        $marca = "{$fila->id}/{$fila->client_id}";
        $anota = function (string $k) use (&$n, &$ids, $maxIds, $marca) {
            $n[$k]++;
            if (count($ids[$k]) < $maxIds) {
                $ids[$k][] = $marca;
            }
        };
        if (preg_match('/^1:(\d+)$/', (string) $liga['splitter_razon'], $m) && $p['puerto'] > (int) $m[1]) {
            $anota('puerto_fuera_de_razon');
        }
        if ($liga['caja_layer_id']) {
            $txt = (string) DB::table('mapared_layers')->where('id', $liga['caja_layer_id'])->value('text');
            if (preg_match('/(\d+)\s*$/', $txt, $m) && (int) $m[1] !== $p['caja']) {
                $anota('caja_distinta');
            }
        }
        if ($liga['pon_puerto_id']) {
            $z = (string) DB::table('mapared_devices_ports')->where('id', $liga['pon_puerto_id'])->value('zone');
            if (preg_match('/(\d+)$/', $z, $m) && (int) $m[1] !== $p['zona']) {
                $anota('zona_distinta');
            }
        }
    }

    private function listar(array $ids): void
    {
        if ($ids) {
            $this->line('  ids (nomenclatura/cliente): ' . implode(', ', $ids));
        }
    }

    /** @return array<string, array<int, true>>|null  [DISTRITO][numero zona] => true, o null si no hay base. */
    private function zonasValidas(mixed $siteId): ?array
    {
        $sites = DB::table('mapared_layers')->where('dialog', 'site');
        if ($siteId !== null && $siteId !== '') {
            $sites->where('id', (int) $siteId);
        }
        $mapa = [];
        foreach ($sites->get(['id', 'data']) as $site) {
            $d = json_decode((string) $site->data, true);
            $codigo = strtoupper((string) ($d['zonas']['codigo'] ?? ''));
            if ($codigo === '') {
                continue;
            }
            $puertos = DB::table('mapared_devices_ports')->where('type', 'out')->whereNotNull('zone')
                ->whereIn('device_id', DB::table('mapared_devices')->where('layer_id', $site->id)->where('type', 'olt')->select('id'))
                ->pluck('zone');
            foreach ($puertos as $z) {
                if (preg_match('/(\d+)$/', (string) $z, $m)) {
                    $mapa[$codigo][(int) $m[1]] = true;
                }
            }
        }

        return $mapa ?: null;
    }
}
