<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Repositories\MapaRedDeviceRepository;
use App\Modules\Addons\MapaRed\Services\NomenclaturaCajaServicioService;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use App\Modules\Addons\MapaRed\Support\LayerConfig;
use App\Modules\Addons\MapaRed\Support\TipoConector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Espejo de App\Modules\Addons\Mapas\Controllers\Geo\DevicesController, apuntando a
 * los modelos mapared_* (MR-06a-2, item #9990334). Ver docs/mapared-mr06-checklist-paridad-item-942.md
 * sección 1.
 */
class DevicesController extends Controller
{
    use LayerConfig;

    /** #1331 — columnas que solo escribe DisposicionController. */
    private const CAMPOS_DISPOSICION = ['rack_u', 'alto_u', 'capacidad_u'];

    protected $repository;

    public function __construct()
    {
        $this->repository = new MapaRedDeviceRepository();
    }

    /**
     * #1331: sin los campos de U. #1663: la disposición de puertos (filas, origen, orden) se guarda normalizada con el
     * gemelo PHP del motor único, así la pantalla y el servidor siempre leen lo mismo.
     */
    private function datosNormalizados(Request $request): array
    {
        // #2220: `tipo_conector` no es columna del equipo; se aplica a sus puertos después de guardar.
        // #2231: `colores_cola` se aplica a los puertos después de guardar.
        $datos = $request->except([...self::CAMPOS_DISPOSICION, 'tipo_conector', 'colores_cola']);
        if (isset($datos['data']['disposicion']) && is_array($datos['data']['disposicion'])) {
            $datos['data']['disposicion'] = DisposicionRack::normalizarDisposicion($datos['data']['disposicion']);
            unset($datos['data']['disposicion_supuesta']); // #1790: guardada por una persona = ya no es supuesto
        }
        // #1673: origen del panel (ODF fuera de modo buffer): solo «izq» o «der»; en modo buffer de 12 no aplica.
        if (isset($datos['data']) && is_array($datos['data']) && array_key_exists('origen_panel', $datos['data'])) {
            $datos['data']['origen_panel'] = DisposicionRack::normalizarOrigenPanel($datos['data']['origen_panel'], ! empty($datos['data']['buffer12']));
        }

        // #1609: olt_id solo vale en equipos tipo olt y existentes en `olts`; si no, null.
        $datos = $this->sinOltInvalida($datos);

        return $datos;
    }

    /**
     * #2029: si la persona cambió el primer número de tarjeta, deja de ser supuesto (así la regla por defecto no lo pisa).
     * Guardar sin cambiarlo (p. ej. solo el nombre) no lo confirma.
     */
    private function sinSupuestoCorregido(MapaRedDevice $equipo, array $datos): array
    {
        if (isset($datos['data']['primera_tarjeta'], $equipo->data['primera_tarjeta'])
            && (int) $datos['data']['primera_tarjeta'] !== (int) $equipo->data['primera_tarjeta']) {
            unset($datos['data']['primera_tarjeta_supuesta']);
        }

        return $datos;
    }

    /** #1609 — olt_id solo aplica a equipos tipo olt y debe existir en `olts`; si no, se guarda null. */
    private function sinOltInvalida(array $datos): array
    {
        if (! array_key_exists('olt_id', $datos)) {
            return $datos;
        }
        $id = (int) $datos['olt_id'];
        $datos['olt_id'] = ($id > 0 && ($datos['type'] ?? 'olt') === 'olt'
            && \App\Modules\Addons\GestionRed\Models\Olt::whereKey($id)->exists()) ? $id : null;

        return $datos;
    }

    public function store(Request $request)
    {
        // #1331 — las U del rack solo las decide la disposición: el equipo nuevo va a la primera
        // U libre (si el rack ya tiene disposición guardada), nunca a lo que mande la pantalla.
        $pulido = $this->pulidoPedido($request);
        $colas = $this->colasPedidas($request);
        $object = $this->repository->create($this->datosNormalizados($request));
        DisposicionRack::ubicarNuevo($object);
        $object->createPorts();
        $this->aplicarPulido($object, $pulido);
        $this->aplicarColas($object, $colas);
        $object->load('ports');
        $this->ligarPuertosConEquipo($object);
        return $this->conNomenclatura($object, response()->json($object));
    }

    public function update(Request $request, $id)
    {
        $object = $this->repository->find($id);
        abort_if(! $object, 404); // #1370: 404 si ya no existe
        $pulido = $this->pulidoPedido($request);
        $colas = $this->colasPedidas($request);
        // #1331 — editar un equipo no toca sus U: una copia vieja en pantalla no pisa lo guardado.
        // #2182 — el rack de un equipo solo cambia con «mover»; una copia vieja en pantalla no lo regresa.
        $datos = $this->sinSupuestoCorregido($object, $this->datosNormalizados($request));
        if ($object->parent_id) {
            unset($datos['parent_id']);
        }
        $object = $this->repository->update($object, $datos);
        $object->createPorts();
        $this->aplicarPulido($object, $pulido);
        $this->aplicarColas($object, $colas);
        $layer = $object->layer ?? $object->device->layer;

        // #2407: layerConfig() ya es una respuesta JSON; volver a envolverla (#2332) mandaba {headers, original, exception}
        // y la caja se quedaba en blanco al editar o invertir un equipo.
        return $this->conNomenclatura($object, $this->layerConfig($layer));
    }

    /**
     * #2332 — un splitter nuevo o cambiado en una caja de clientes completa sus puertos de nomenclatura. Los avisos
     * viajan en una cabecera para no cambiar el cuerpo que la pantalla ya espera.
     */
    private function conNomenclatura(MapaRedDevice $equipo, $respuesta)
    {
        if ($equipo->type !== 'splitter') {
            return $respuesta;
        }
        $r = app(NomenclaturaCajaServicioService::class)->alCambiarSplitter($equipo->layer_id ?? $equipo->device?->layer_id);
        if (! empty($r['avisos'])) {
            $respuesta->headers->set('X-Aviso-Nomenclatura', rawurlencode(implode(' ', $r['avisos'])));
        }

        return $respuesta;
    }

    /** #2220 — tipo de conector elegido para el equipo completo (apc|upc); sin el campo no se toca ningún puerto. */
    private function pulidoPedido(Request $request): ?string
    {
        return $request->validate(['tipo_conector' => 'nullable|in:' . implode(',', TipoConector::VALORES)])['tipo_conector'] ?? null;
    }

    private function aplicarPulido(MapaRedDevice $equipo, ?string $pulido): void
    {
        if ($pulido !== null) {
            TipoConector::aplicar($equipo, $pulido);
            $equipo->unsetRelation('ports');
        }
    }

    /**
     * #2231 — color del splitter y de cada cola ({número de salida: color TIA-598 1–12 o null}). Sin el campo
     * no se toca ningún puerto.
     */
    private function colasPedidas(Request $request): ?array
    {
        return $request->validate([
            'color_splitter' => 'sometimes|in:blanco,pintado',
            'colores_cola' => 'sometimes|nullable|array',
            'colores_cola.*' => 'nullable|integer|between:1,12',
        ])['colores_cola'] ?? null;
    }

    private function aplicarColas(MapaRedDevice $equipo, ?array $colas): void
    {
        if ($colas === null || $equipo->type !== 'splitter') {
            return;
        }
        foreach ($equipo->ports()->where('type', '!=', 'in')->get() as $puerto) {
            $numero = (int) $puerto->name;
            if (array_key_exists($numero, $colas)) {
                $puerto->update(['color_cola' => $colas[$numero]]);
            }
        }
        $equipo->unsetRelation('ports');
    }

    public function destroy($id)
    {
        $object = MapaRedDevice::find($id);
        $layer = $object->layer ?? $object->device->layer;
        DB::transaction(function () use ($id, $object) {
            $connections = MapaRedDevicePortConnection::whereHasMorph('from', [MapaRedDevicePort::class], function ($query) use ($id, $object) {
                if ($object->type === 'rack') {
                    $query->whereIn('device_id', $object->devices->pluck('id'));
                } else {
                    $query->where('device_id', $id);
                }
            })->orWhereHasMorph('to', [MapaRedDevicePort::class], function ($query) use ($id, $object) {
                if ($object->type === 'rack') {
                    $query->whereIn('device_id', $object->devices->pluck('id'));
                } else {
                    $query->where('device_id', $id);
                }
            })->with('from', 'to')->get()->unique('id');
            MapaRedDevicePortConnection::whereIn('id', $connections->pluck('id'))->delete();
            $object->delete();
        });
        return $this->layerConfig($layer);
    }

    public function savePort(Request $request, $id)
    {
        $object = MapaRedDevicePort::find($id);
        // #2830 — SFP activos: valores permitidos (nullable = legacy simple/SC/APC).
        $request->validate([
            'transceiver' => 'sometimes|nullable|in:vacio,dual,simple',
            'conector_forma' => 'sometimes|nullable|in:LC,SC',
            'pulido' => 'sometimes|nullable|in:UPC,APC',
            // #2893 — diseñador de puertos (posición, etiqueta y tipo guardados por puerto).
            'fila' => 'sometimes|nullable|integer|min:1|max:50',
            'columna' => 'sometimes|nullable|integer|min:1|max:100',
            'etiqueta' => 'sometimes|nullable|string|max:60',
            'tipo_puerto' => 'sometimes|nullable|in:sfp,cobre,consola',
        ]);
        $object->fill($request->all());
        $object->save();
        return response()->json($object);
    }

    /** #1582 — enciende/apaga la lámpara de un puerto de la placa. */
    public function encenderPuerto(Request $request, int $portId)
    {
        $data = $request->validate(['encendido' => 'required|boolean']);
        $port = MapaRedDevicePort::findOrFail($portId);
        $port->encendido = (bool) $data['encendido'];
        $port->save();

        return response()->json(['id' => $port->id, 'encendido' => (bool) $port->encendido]);
    }

    public function addPorts(Request $request, $id)
    {
        $object = MapaRedDevice::with('ports')->find($id);
        $ports = [];
        $date = now();
        $data = $request->ports;
        $current_data = $object->data;
        $new_ports = $data['wan_ports'] ?? 0;
        $current_ports = $current_data['wan_ports'] ?? 0;
        $start = $current_ports === 0 ? 1 : $current_ports + 1;
        $end = $current_ports === 0 ? $new_ports : $current_ports + $new_ports;
        for ($i = $start; $i <= $end; $i++) {
            $ports[] = [
                'name' => $i <= 9 ? ('0' . $i) : $i,
                'type' => 'in',
                'device_id' => $id,
                'transfer' => null,
                'transfer_type' => null,
                'card' => null,
                'created_at' => $date,
                'updated_at' => $date,
            ];
        }
        $current_data['wan_ports'] = $end;

        $new_ports = $data['console_ports'] ?? 0;
        $current_ports = $current_data['console_ports'] ?? 0;
        $start = $current_ports === 0 ? 1 : $current_ports + 1;
        $end = $current_ports === 0 ? $new_ports : $current_ports + $new_ports;
        for ($i = $start; $i <= $end; $i++) {
            $ports[] = [
                'name' => $i <= 9 ? ('0' . $i) : $i,
                'type' => 'console',
                'device_id' => $id,
                'transfer' => null,
                'transfer_type' => null,
                'card' => null,
                'created_at' => $date,
                'updated_at' => $date,
            ];
        }
        $current_data['console_ports'] = $end;

        $cards = $data['service_cards'] ?? [];
        $current_cards = $current_data['service_cards'];
        $start = count($current_cards);
        for ($i = 0; $i < count($cards); $i++) {
            $start++;
            for ($j = 0; $j < $cards[$i]['ports']; $j++) {
                $ports[] = [
                    'name' => $j <= 9 ? ('0' . $j) : $j,
                    'type' => 'out',
                    'device_id' => $id,
                    'transfer' => null,
                    'transfer_type' => null,
                    'card' => $start,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];
            }
            $current_cards[] = $cards[$i];
        }
        $current_data['service_cards'] = $current_cards;
        if (count($ports) !== 0) {
            MapaRedDevicePort::insert($ports);
            $object->data = $current_data;
            $object->save();
        }
        $layer = $object->layer ?? $object->device->layer;
        return $this->layerConfig($layer);
    }

    public function changeCardOLTDirection(Request $request, $id)
    {
        $object = MapaRedDevice::find($id);
        $data = $object->data;
        $data['service_cards'][$request->card]['order'] = $request->order;
        $object->data = $data;
        $object->save();
        $layer = $object->layer;
        return $this->layerConfig($layer);
    }
}
