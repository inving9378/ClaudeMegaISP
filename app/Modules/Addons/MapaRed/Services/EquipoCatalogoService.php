<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Item #1399 (M-S3) — alta de un equipo desde el catálogo: ubica en el rack sin traslape de U e
 * instancia los puertos desde la plantilla del modelo (conector, vista y posición incluidos).
 */
class EquipoCatalogoService
{
    /** Tipo del catálogo → tipo de equipo que ya entiende el mapa; el resto conserva su tipo. */
    private const TIPO_DEVICE = ['organizador' => 'organizer'];

    /** Ocupación actual del rack, como [[u inicial, alto], ...]. */
    public function ocupados(MapaRedDevice $rack): array
    {
        $capacidad = DisposicionRack::capacidad($rack);
        $hermanos = MapaRedDevice::where('parent_id', $rack->id)->get();
        $layout = DisposicionRack::layoutEfectivo($hermanos->map(fn ($h) => [
            'id' => (int) $h->id, 'type' => (string) $h->type, 'rack_u' => $h->rack_u, 'alto_u' => DisposicionRack::alto($h),
        ])->values()->all(), $capacidad);

        return array_map(fn ($p) => [$p['rack_u'], $p['alto_u']], array_values($layout));
    }

    /** Primera U libre donde cabe $alto en el rack, o null si no hay espacio. */
    public function proponerU(MapaRedDevice $rack, int $alto): ?int
    {
        return DisposicionRack::primerHuecoLibre($this->ocupados($rack), $alto, DisposicionRack::capacidad($rack));
    }

    /** Otros racks del mismo nivel con espacio para $alto U (sugerencia cuando el elegido está lleno). */
    public function racksConEspacio(MapaRedDevice $rack, int $alto): array
    {
        return MapaRedDevice::where('type', 'rack')->where('id', '!=', $rack->id)
            ->when($rack->layer_id, fn ($q) => $q->where('layer_id', $rack->layer_id))
            ->get()
            ->filter(fn ($r) => $this->proponerU($r, $alto) !== null)
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values()->all();
    }

    /**
     * @param  array{nombre?:string, rack_u?:int, alto_u?:int, conector?:string, puertos_usados?:int, transceiver?:string}  $datos
     */
    public function crear(MapaRedEquipoModelo $modelo, MapaRedDevice $rack, array $datos): MapaRedDevice
    {
        if ($rack->type !== 'rack') {
            throw new InvalidArgumentException('El equipo solo se agrega dentro de un rack.');
        }
        $conector = $datos['conector'] ?? null;
        if ($conector !== null && ! in_array($conector, MapaRedEquipoModelo::CONECTORES, true)) {
            throw new InvalidArgumentException('Conector no válido.');
        }

        $alto = max(1, (int) ($datos['alto_u'] ?? $modelo->alto_u));
        $capacidad = DisposicionRack::capacidad($rack);
        $ocupados = $this->ocupados($rack);
        $u = isset($datos['rack_u']) ? (int) $datos['rack_u'] : $this->proponerU($rack, $alto);

        if ($u === null || $u < 1 || $u + $alto - 1 > $capacidad) {
            throw new InvalidArgumentException('El rack no tiene espacio para este equipo.');
        }
        foreach ($ocupados as [$ini, $h]) {
            if ($u <= $ini + $h - 1 && $ini <= $u + $alto - 1) {
                throw new InvalidArgumentException('Las U elegidas se traslapan con otro equipo.');
            }
        }

        return DB::transaction(function () use ($modelo, $rack, $datos, $alto, $u, $conector) {
            $equipo = MapaRedDevice::create([
                'name' => $datos['nombre'] ?? $modelo->nombre,
                'type' => self::TIPO_DEVICE[$modelo->tipo] ?? $modelo->tipo,
                'parent_id' => $rack->id,
                'layer_id' => $rack->layer_id,
                'data' => ['modelo' => $modelo->nombre] + $this->cuadriculaOrganizador($modelo),
            ]);
            $equipo->forceFill(['rack_u' => $u, 'alto_u' => $alto, 'modelo_id' => $modelo->id])->save();
            $this->instanciarPuertos($equipo, $modelo, $conector, $datos['puertos_usados'] ?? null, $datos['transceiver'] ?? null);

            return $equipo->load('ports');
        });
    }

    /** Organizador: guarda columnas/filas (puertos del frente en filas de 12) para dibujarlo en cuadrícula. */
    private function cuadriculaOrganizador(MapaRedEquipoModelo $modelo): array
    {
        if ($modelo->tipo !== 'organizador') {
            return [];
        }
        $n = (int) $modelo->plantillas->where('vista', 'frente')->sum('cantidad');
        if ($n < 1) {
            return [];
        }
        $cols = min(12, $n);

        return ['columns' => $cols, 'rows' => (int) ceil($n / $cols)];
    }

    /** Un puerto por cada uno de la plantilla, con el conector por defecto del grupo (o el elegido). */
    public function instanciarPuertos(MapaRedDevice $equipo, MapaRedEquipoModelo $modelo, ?string $conector = null, ?int $usados = null, ?string $transceiver = null): int
    {
        $ahora = now();
        $filas = [];
        foreach ($modelo->plantillas as $p) {
            for ($i = 0; $i < $p->cantidad; $i++) {
                $numero = $p->numeracion_inicio + $i;
                $filas[] = [
                    'name' => $p->grupo . ' ' . ($numero <= 9 ? '0' . $numero : $numero),
                    'type' => 'in',
                    'device_id' => $equipo->id,
                    'conector_tipo' => $conector ?? $p->conector_defecto,
                    'transceiver' => $transceiver,
                    'estado' => 'libre',
                    'vista' => $p->vista,
                    'pos_x' => round($p->pos_x + $i * $p->separacion, 2),
                    'pos_y' => $p->pos_y,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
        }
        if ($usados !== null) {
            foreach (array_slice(array_keys($filas), 0, max(0, $usados)) as $k) {
                $filas[$k]['estado'] = 'usado';
            }
        }
        foreach (array_chunk($filas, 200) as $lote) {
            MapaRedDevicePort::insert($lote);
        }

        return count($filas);
    }
}
