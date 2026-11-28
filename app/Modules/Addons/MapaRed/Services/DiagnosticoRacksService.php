<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use Illuminate\Support\Facades\DB;

/**
 * #1714 — diagnóstico de SOLO LECTURA de los equipos que están dentro de racks de sites, contra el modelo nuevo de
 * disposición. Por equipo dice: qué claves del modelo nuevo le faltan, qué arregla solo `mapared:disposicion-reconfigurar`
 * (automático) y qué requiere un dato físico que hay que preguntar (captura humana). No escribe nada en la BD.
 * Reutiliza ReconfigurarDisposicionService::propuesta (no duplica reglas).
 */
class DiagnosticoRacksService
{
    /** Claves del modelo nuevo que se esperan por tipo (las que escribe/lee el motor de disposición). */
    private const ESPERADAS = [
        'organizer' => ['cuadricula', 'columns', 'rows'],
        'router' => ['disposicion'],
        'switch' => ['disposicion'],
        'olt' => ['primera_tarjeta', 'service_cards[].order'],
    ];

    public function __construct(private ReconfigurarDisposicionService $reconf)
    {
    }

    /** @return array<int, array<string, mixed>> un renglón por equipo en rack; agrupar por `site` en quien lo use */
    public function equipos(?int $site = null): array
    {
        $q = MapaRedDevice::query()
            ->whereIn('mapared_devices.type', ReconfigurarDisposicionService::TIPOS)
            ->join('mapared_devices as rack', function ($j) {
                $j->on('rack.id', '=', 'mapared_devices.parent_id')->where('rack.type', 'rack');
            })
            ->select('mapared_devices.*', 'rack.layer_id as site_id', 'rack.id as rack_id', 'rack.name as rack_nombre')
            ->orderBy('rack.layer_id')->orderBy('rack.id')->orderBy('mapared_devices.id');
        if ($site) {
            $q->where('rack.layer_id', $site);
        }

        $filas = [];
        foreach ($q->get() as $e) {
            $filas[] = $this->fila($e);
        }

        return $filas;
    }

    private function fila(MapaRedDevice $e): array
    {
        $data = is_array($e->data) ? $e->data : [];
        $p = $this->reconf->propuesta($e);
        $tipo = (string) $e->type;

        $faltan = [];
        foreach (self::ESPERADAS[$tipo] ?? [] as $k) {
            if ($k === 'service_cards[].order') {
                $sin = array_filter((array) ($data['service_cards'] ?? []), fn ($t) => is_array($t) && ! array_key_exists('order', $t));
                if ($sin) {
                    $faltan[] = $k;
                }
            } elseif (! array_key_exists($k, $data)) {
                $faltan[] = $k;
            }
        }

        $humano = [];
        if ($tipo === 'olt') {
            if (in_array('primera_tarjeta', $faltan, true)) {
                $humano[] = '¿La primera tarjeta es la 0 o la 1 en el rotulado físico?';
            } elseif (! empty($data['primera_tarjeta_supuesta'])) {
                $humano[] = '¿La primera tarjeta es la 0 o la 1 en el rotulado físico? (hoy es un supuesto: '.(int) ($data['primera_tarjeta'] ?? 1).')';
            }
            if (in_array('service_cards[].order', $faltan, true)) {
                $humano[] = '¿Cada tarjeta se numera «0 → 15» o «15 ← 0» de izquierda a derecha?';
            }
        }
        if ($p['estado'] === 'omitido') {
            $humano[] = $tipo === 'organizer'
                ? 'Capturar columnas y filas reales del panel ('.$p['motivo'].').'
                : 'Revisar el equipo: '.$p['motivo'].'.';
        }
        if (in_array($tipo, ['router', 'switch'], true) && $p['estado'] === 'cambia') {
            $humano[] = 'Confirmar en físico: ¿puerto 1 a la izquierda o derecha, e impares arriba o abajo? (se propone izquierda / impares arriba)';
        }

        return [
            'id' => (int) $e->id,
            'tipo' => $tipo,
            'modelo' => $data['model'] ?? $data['modelo'] ?? null,
            'site' => (int) $e->site_id,
            'rack' => (int) $e->rack_id,
            'u' => $e->alto_u !== null ? (int) $e->alto_u : null,
            'estado' => $p['estado'],
            'faltan' => $faltan,
            'automatico' => array_keys($p['cambios']),
            'captura_humana' => $humano,
            'aviso_u' => $p['aviso_u'],
        ];
    }

    /** Resumen genérico por tipo (sin ids ni nombres): apto para la bitácora del repo público. */
    public function resumenPorTipo(array $filas): array
    {
        $r = [];
        foreach ($filas as $f) {
            $t = &$r[$f['tipo']];
            $t ??= ['equipos' => 0, 'automatico' => 0, 'sin_cambio' => 0, 'con_captura_humana' => 0, 'faltan' => []];
            $t['equipos']++;
            $t['automatico'] += $f['estado'] === 'cambia' ? 1 : 0;
            $t['sin_cambio'] += ($f['estado'] === 'sin_cambio' && ! $f['faltan']) ? 1 : 0;
            $t['con_captura_humana'] += $f['captura_humana'] ? 1 : 0;
            foreach ($f['faltan'] as $k) {
                $t['faltan'][$k] = ($t['faltan'][$k] ?? 0) + 1;
            }
            unset($t);
        }
        ksort($r);

        return $r;
    }
}
