<?php

namespace App\Modules\Addons\GestionRed\Olt\Conectores\SmartOlt;

use App\Modules\Addons\GestionRed\Olt\Contratos\VocabularioOlt;
use App\Modules\Addons\GestionRed\Olt\Estados;
use Illuminate\Database\Eloquent\Builder;

class VocabularioSmartOlt implements VocabularioOlt
{
    private const ESTADOS = [
        'Online' => Estados::EN_LINEA,
        'LOS' => Estados::CORTE,
        'Power fail' => Estados::SIN_ENERGIA,
        'Offline' => Estados::FUERA_DE_LINEA,
    ];

    private const SENALES = [
        'Very good' => Estados::SENAL_BUENA,
        'Warning' => Estados::SENAL_ADVERTENCIA,
        'Critical' => Estados::SENAL_CRITICA,
    ];

    private const MODOS = [
        'Routing' => Estados::MODO_ENRUTADOR,
        'Bridging' => Estados::MODO_PUENTE,
    ];

    private const DESHABILITADA = 'Disabled';

    public function estado(?string $estado, ?string $estadoAdministrativo): string
    {
        if ($estadoAdministrativo === self::DESHABILITADA) {
            return Estados::DESHABILITADA;
        }

        return self::ESTADOS[$estado] ?? Estados::DESCONOCIDO;
    }

    public function senal(?string $senal): string
    {
        return self::SENALES[$senal] ?? Estados::SENAL_SIN_DATO;
    }

    public function modo(?string $modo): ?string
    {
        return self::MODOS[$modo] ?? null;
    }

    public function activado(?string $valor): bool
    {
        return $valor === 'Enabled';
    }

    /** SmartOLT entrega «31 days, 12:48» (o solo «12:48»). */
    public function tiempoEncendida(?string $valor): ?int
    {
        if (! preg_match('/^\s*(?:(\d+)\s*days?\s*,?\s*)?(?:(\d+):(\d{2})(?::\d{2})?)?\s*$/i', (string) $valor, $m)) {
            return null;
        }
        $segundos = (int) ($m[1] ?? 0) * 86400 + (int) ($m[2] ?? 0) * 3600 + (int) ($m[3] ?? 0) * 60;

        return $segundos > 0 ? $segundos : null;
    }

    /** SmartOLT entrega «48°C»; el cero es «sin lectura». */
    public function temperatura(?string $valor): ?float
    {
        if (! preg_match('/-?\d+(\.\d+)?/', (string) $valor, $m)) {
            return null;
        }

        return (float) $m[0] != 0.0 ? (float) $m[0] : null;
    }

    public function filtrarEstados(Builder $consulta, array $estados): void
    {
        $consulta->where(function (Builder $q) use ($estados) {
            $q->whereRaw('1 = 0');
            foreach ($estados as $estado) {
                if ($estado === Estados::DESHABILITADA) {
                    $q->orWhere('administrative_status', self::DESHABILITADA);
                    continue;
                }
                $q->orWhere(function (Builder $o) use ($estado) {
                    $o->where(fn (Builder $a) => $a->whereNull('administrative_status')
                        ->orWhere('administrative_status', '!=', self::DESHABILITADA));
                    $this->coincide($o, 'status', $estado, self::ESTADOS, Estados::DESCONOCIDO);
                });
            }
        });
    }

    public function filtrarSenales(Builder $consulta, array $senales): void
    {
        $this->filtrarPorMapa($consulta, 'signal', $senales, self::SENALES, Estados::SENAL_SIN_DATO);
    }

    public function filtrarModos(Builder $consulta, array $modos): void
    {
        $consulta->whereIn('mode', array_keys(array_intersect(self::MODOS, $modos)));
    }

    private function filtrarPorMapa(Builder $consulta, string $columna, array $pedidos, array $mapa, string $resto): void
    {
        $consulta->where(function (Builder $q) use ($columna, $pedidos, $mapa, $resto) {
            $q->whereRaw('1 = 0');
            foreach ($pedidos as $pedido) {
                $q->orWhere(fn (Builder $o) => $this->coincide($o, $columna, $pedido, $mapa, $resto));
            }
        });
    }

    /** $resto agrupa todo lo que no está en el mapa, incluido el nulo. */
    private function coincide(Builder $consulta, string $columna, string $pedido, array $mapa, string $resto): void
    {
        if ($pedido === $resto) {
            $consulta->where(fn (Builder $q) => $q->whereNull($columna)->orWhereNotIn($columna, array_keys($mapa)));

            return;
        }
        $consulta->whereIn($columna, array_keys($mapa, $pedido, true));
    }
}
