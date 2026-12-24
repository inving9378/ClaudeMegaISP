<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\EtiquetaCaja;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * #3366 — distrito, zona y número de una caja de clientes con el mismo criterio que el ligado
 * (LigarNomenclaturaCajasService::cajasPorClave): zona+caja del nombre y si no de sus datos; distrito de sus
 * datos, del nombre o de la carpeta «DISTRITO <n>». Solo lectura.
 */
class EtiquetaCajaService
{
    private ?Collection $carpetas = null;

    public function __construct(private LigarNomenclaturaCajasService $ligas)
    {
    }

    /** @param object $capa fila de mapared_layers con nombre_gen, data y project_id */
    public function etiqueta(object $capa): string
    {
        $p = $this->partes($capa);

        return EtiquetaCaja::formato($p['distrito'], $p['zona'], $p['caja']);
    }

    /** @return array{distrito:?int,zona:?int,caja:?int,agresiva:bool,distrito_contradictorio:bool} */
    public function partes(object $capa): array
    {
        $data = json_decode((string) $capa->data, true) ?: [];
        [$distNombre, $clave, $agresiva] = NomenclaturaCaja::leer($capa->nombre_gen);
        // Nombre sin clave estricta: datos de la caja y, al final, la clave amplia («Z1C2 PEN»).
        if (! $clave && ! isset($data['zona'], $data['caja'])) {
            $clave = ReclasificarProyectosARedService::clave($capa->nombre_gen);
        }
        if (preg_match('/^Z(\d+)C(\d+)$/', (string) $clave, $m)) {
            [$zona, $caja] = [(int) $m[1], (int) $m[2]];
        } else {
            $zona = $this->numero($data['zona'] ?? null);
            $caja = $this->numero($data['caja'] ?? null);
        }
        $distDatos = $this->numero($data['distrito'] ?? null);
        $distrito = $distDatos ?? $this->numero($distNombre)
            ?? $this->numero($this->ligas->distritoDeCarpeta($capa->project_id, $this->carpetas($capa->project_id)));

        return [
            'distrito' => $distrito,
            'zona' => $zona,
            'caja' => $caja,
            'agresiva' => $agresiva,
            'distrito_contradictorio' => $distDatos !== null && $distNombre !== null && $distDatos !== (int) $distNombre,
        ];
    }

    private function numero(mixed $v): ?int
    {
        return is_numeric($v) && (int) $v > 0 ? (int) $v : null;
    }

    private function carpetas(mixed $projectId): Collection
    {
        if (! $projectId) {
            return collect();
        }

        return $this->carpetas ??= DB::table('mapared_proyects')->get(['id', 'parent_id', 'name'])->keyBy('id');
    }
}
