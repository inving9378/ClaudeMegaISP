<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCuarto;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use App\Modules\Addons\MapaRed\Models\MapaRedRackUnidadLibre;
use App\Modules\Addons\MapaRed\Support\DisposicionLienzo;
use App\Modules\Addons\MapaRed\Support\CascadaRack;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use App\Modules\Addons\MapaRed\Support\UnidadesLibresRack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #1334 (Fase D): también la caja de servicio — splitters, clientes y entradas, 10 px entre ellos.
 *
 * #1331 (Fase A de #1330) — guarda de un solo envío la disposición de los equipos de los racks de
 * un site («Editar disposición» → Guardar). Es el único que escribe rack_u / alto_u / capacidad_u
 * (DevicesController::update las ignora para que una copia vieja no pise lo guardado).
 *
 * Permiso: middleware `mapa_red.escribe:contenido-site` en la ruta (#1336).
 * Valida, sin guardar nada si algo falla (422 con el equipo y el motivo):
 *  - que el elemento sea un site y que cada rack y cada equipo sean de ese site;
 *  - que cada equipo quepa en su rack (1 ≤ U y U + alto − 1 ≤ capacidad);
 *  - que no haya dos equipos encimados en el mismo rack.
 */
class DisposicionController extends Controller
{
    public function update(Request $request, int $site): JsonResponse
    {
        $datos = $request->validate([
            'racks' => ['sometimes', 'array'],
            'racks.*.id' => ['required', 'integer'],
            'racks.*.capacidad_u' => ['sometimes', 'integer', 'min:1', 'max:99'],
            // #1332 — posición del rack en el lienzo y su tamaño dibujado (para revisar encimes).
            'racks.*.position_x' => ['sometimes', 'integer', 'min:0', 'max:20000'],
            'racks.*.position_y' => ['required_with:racks.*.position_x', 'integer', 'min:0', 'max:20000'],
            'racks.*.ancho_px' => ['required_with:racks.*.position_x', 'integer', 'min:1', 'max:20000'],
            'racks.*.alto_px' => ['required_with:racks.*.position_x', 'integer', 'min:1', 'max:20000'],
            // #1334 (Fase D) — caja de servicio: splitters y clientes de la charola en pantalla.
            'dispositivos' => ['sometimes', 'array'],
            'dispositivos.*.id' => ['required', 'integer'],
            'dispositivos.*.position_x' => ['required', 'integer', 'min:0', 'max:20000'],
            'dispositivos.*.position_y' => ['required', 'integer', 'min:0', 'max:20000'],
            'dispositivos.*.ancho_px' => ['required', 'integer', 'min:1', 'max:20000'],
            'dispositivos.*.alto_px' => ['required', 'integer', 'min:1', 'max:20000'],
            // #2231 — posición del splitter en «Banderas» (desplazamiento desde su lugar; nulo = sin mover).
            'splitters_banderas' => ['sometimes', 'array'],
            'splitters_banderas.*.id' => ['required', 'integer'],
            'splitters_banderas.*.dx' => ['present', 'nullable', 'integer', 'between:-3000,3000'],
            'splitters_banderas.*.dy' => ['present', 'nullable', 'integer', 'between:-3000,3000'],
            'entradas' => ['sometimes', 'array'],
            'entradas.*.id' => ['required', 'integer'],
            'entradas.*.position_x' => ['required', 'integer', 'min:0', 'max:20000'],
            'entradas.*.position_y' => ['required', 'integer', 'min:0', 'max:20000'],
            'entradas.*.ancho_px' => ['required', 'integer', 'min:1', 'max:20000'],
            'entradas.*.alto_px' => ['required', 'integer', 'min:1', 'max:20000'],
            // #1332 — cuarto del site (esquina en el origen del lienzo). Al crearlo se pide el ancho real en metros.
            'cuarto' => ['sometimes', 'array'],
            'cuarto.ancho_px' => ['required_with:cuarto', 'integer', 'min:100', 'max:20000'],
            'cuarto.alto_px' => ['required_with:cuarto', 'integer', 'min:100', 'max:20000'],
            'cuarto.metros' => ['nullable', 'numeric', 'min:0.5', 'max:500'],
            'cuarto.holgura_m' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'movidas' => ['sometimes', 'array'],
            'movidas.*' => ['string', 'max:40'],
            'equipos' => ['sometimes', 'array'],
            'equipos.*.id' => ['required', 'integer'],
            'equipos.*.rack_u' => ['required', 'integer', 'min:1', 'max:999'],
            'equipos.*.alto_u' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $layer = MapaRedLayer::findOrFail($site);
        if (! in_array($layer->dialog, ['site', 'service_box', 'junction_box'], true)) {
            return $this->rechazo([['id' => (int) $site, 'motivo' => 'Solo se acomoda el lienzo de un site, una caja de servicio o una mufa.']]);
        }
        // #1334 — en la caja no hay racks, equipos en U ni cuarto: solo splitters, clientes y entradas.
        // #1377 — la mufa se guarda igual que la caja de servicio (entradas + splitters/clientes).
        $esCaja = in_array($layer->dialog, ['service_box', 'junction_box'], true);
        if ($esCaja && (! empty($datos['racks']) || ! empty($datos['equipos']) || isset($datos['cuarto']))) {
            return $this->rechazo([['id' => (int) $site, 'motivo' => 'En una caja o mufa solo se mueven splitters, clientes y entradas.']]);
        }
        if (! $esCaja && (! empty($datos['dispositivos']) || ! empty($datos['splitters_banderas']))) {
            return $this->rechazo([['id' => (int) $site, 'motivo' => 'Los splitters y clientes se acomodan en su caja de servicio.']]);
        }

        $racks = MapaRedDevice::where('layer_id', $layer->id)->where('type', 'rack')->get()->keyBy('id');
        $equipos = MapaRedDevice::where('layer_id', $layer->id)->whereIn('parent_id', $racks->keys())->get()->keyBy('id');

        $errores = [];
        $capacidades = [];
        $posRacks = [];
        $cajas = [];
        foreach ($datos['racks'] ?? [] as $r) {
            if (! $racks->has($r['id'])) {
                $errores[] = ['id' => (int) $r['id'], 'motivo' => 'Ese rack no es de este site.'];
                continue;
            }
            if (isset($r['capacidad_u'])) {
                $capacidades[(int) $r['id']] = (int) $r['capacidad_u'];
            }
            if (isset($r['position_x'])) {
                $posRacks[(int) $r['id']] = ['position_x' => (int) $r['position_x'], 'position_y' => (int) $r['position_y']];
                $cajas[] = ['clave' => 'rack-' . $r['id'], 'tipo' => 'rack', 'nombre' => $this->nombreRack($racks, (int) $r['id']),
                    'x' => (int) $r['position_x'], 'y' => (int) $r['position_y'], 'ancho' => (int) $r['ancho_px'], 'alto' => (int) $r['alto_px']];
            }
        }

        // #1332 — entradas (troncales) del site: mapared_layers_routes.id (llega como route_id a la pantalla).
        $entradasSite = MapaRedLayerRoute::where('layer_id', $layer->id)->get()->keyBy('id');
        $posEntradas = [];
        foreach ($datos['entradas'] ?? [] as $e) {
            if (! $entradasSite->has($e['id'])) {
                $errores[] = ['id' => (int) $e['id'], 'motivo' => 'Esa entrada no es de este site.'];
                continue;
            }
            $posEntradas[(int) $e['id']] = ['position_x' => (int) $e['position_x'], 'position_y' => (int) $e['position_y']];
            $cajas[] = ['clave' => 'entrada-' . $e['id'], 'tipo' => 'entrada', 'nombre' => 'Entrada ' . $entradasSite[$e['id']]->input,
                'x' => (int) $e['position_x'], 'y' => (int) $e['position_y'], 'ancho' => (int) $e['ancho_px'], 'alto' => (int) $e['alto_px']];
        }

        // #1334 — splitters y clientes de la caja (de cualquier charola de esta caja).
        $dispositivosCaja = $esCaja
            ? MapaRedDevice::where('layer_id', $layer->id)->whereIn('type', ['splitter', 'client'])->get()->keyBy('id')
            : collect();
        $posDispositivos = [];
        foreach ($datos['dispositivos'] ?? [] as $d) {
            if (! $dispositivosCaja->has($d['id'])) {
                $errores[] = ['id' => (int) $d['id'], 'tipo' => 'dispositivo', 'motivo' => 'Ese splitter o cliente no es de esta caja.'];
                continue;
            }
            $posDispositivos[(int) $d['id']] = ['position_x' => (int) $d['position_x'], 'position_y' => (int) $d['position_y']];
            $cajas[] = ['clave' => 'dispositivo-' . $d['id'], 'tipo' => 'dispositivo', 'nombre' => $this->nombreDispositivo($dispositivosCaja[$d['id']]),
                'x' => (int) $d['position_x'], 'y' => (int) $d['position_y'], 'ancho' => (int) $d['ancho_px'], 'alto' => (int) $d['alto_px']];
        }

        $posBanderas = [];
        foreach ($datos['splitters_banderas'] ?? [] as $d) {
            if (($dispositivosCaja->get($d['id'])?->type) !== 'splitter') {
                $errores[] = ['id' => (int) $d['id'], 'tipo' => 'dispositivo', 'motivo' => 'Ese splitter no es de esta caja.'];
                continue;
            }
            $posBanderas[(int) $d['id']] = ['banderas_dx' => $d['dx'] === null ? null : (int) $d['dx'], 'banderas_dy' => $d['dy'] === null ? null : (int) $d['dy']];
        }

        // Cuarto: el que llega (crear o cambiar tamaño) o el guardado; sin cuarto no hay límite.
        $cuartoActual = MapaRedCuarto::where('layer_id', $layer->id)->first();
        $cuartoNuevo = $datos['cuarto'] ?? null;
        if ($cuartoNuevo !== null && $cuartoActual === null && empty($cuartoNuevo['metros'])) {
            $errores[] = ['id' => (int) $layer->id, 'tipo' => 'cuarto', 'motivo' => 'Para crear el cuarto falta su ancho real en metros.'];
        }
        $limites = $cuartoNuevo !== null
            ? ['ancho' => (int) $cuartoNuevo['ancho_px'], 'alto' => (int) $cuartoNuevo['alto_px']]
            : ($cuartoActual ? ['ancho' => $cuartoActual->ancho_px, 'alto' => $cuartoActual->alto_px] : null);

        // Solo se revisa lo que se movió (lo que ya estaba encimado de antes no bloquea a los demás).
        $movidas = $datos['movidas'] ?? [];
        $cfg = DisposicionRack::paraPantalla();
        foreach (DisposicionLienzo::conflictos($cajas, $movidas, $cfg['pasillo_px'], $cfg['margen_px'], $cfg['min_px'], $limites) as $c) {
            [$tipo, $id] = array_pad(explode('-', $c['clave'], 2), 2, $layer->id);
            $errores[] = ['id' => (int) $id, 'tipo' => $tipo, 'motivo' => $c['motivo']];
        }

        // Se guarda la posición SOLO de lo que se movió: lo demás llega como obstáculo (un rack que la
        // pantalla separó por estar encimado no se guarda hasta que alguien lo acomode).
        if ($movidas !== []) {
            $posRacks = array_filter($posRacks, fn ($id) => in_array("rack-{$id}", $movidas, true), ARRAY_FILTER_USE_KEY);
            $posEntradas = array_filter($posEntradas, fn ($id) => in_array("entrada-{$id}", $movidas, true), ARRAY_FILTER_USE_KEY);
            $posDispositivos = array_filter($posDispositivos, fn ($id) => in_array("dispositivo-{$id}", $movidas, true), ARRAY_FILTER_USE_KEY);
        } else {
            $posDispositivos = [];
        }

        $nuevos = [];
        foreach ($datos['equipos'] ?? [] as $e) {
            if (! $equipos->has($e['id'])) {
                $errores[] = ['id' => (int) $e['id'], 'motivo' => 'Ese equipo no está en un rack de este site.'];
                continue;
            }
            $nuevos[(int) $e['id']] = ['rack_u' => (int) $e['rack_u'], 'alto_u' => (int) $e['alto_u']];
        }

        // Cada rack se revisa completo: lo que llega en el envío manda; lo que no llega y ya tenía
        // lugar guardado sigue ocupando su lugar (un equipo creado mientras alguien acomodaba).
        // Las U de cada rack se revisan solo si el envío toca equipos o capacidades (mover un rack o
        // una entrada en el lienzo no tiene por qué tropezar con el acomodo de U de otro rack).
        foreach (($nuevos !== [] || $capacidades !== []) ? $racks : [] as $rackId => $rack) {
            $capacidad = $capacidades[$rackId] ?? DisposicionRack::capacidad($rack);
            $delRack = [];
            foreach ($equipos->where('parent_id', $rackId) as $id => $equipo) {
                $pos = $nuevos[$id] ?? ($equipo->rack_u !== null ? ['rack_u' => (int) $equipo->rack_u, 'alto_u' => DisposicionRack::alto($equipo)] : null);
                if ($pos !== null) {
                    $delRack[] = ['id' => (int) $id, 'nombre' => $this->nombre($equipo)] + $pos;
                }
            }
            // #2183 — no se achica un rack dejando unidades libres marcadas fuera de él.
            $finLibres = isset($capacidades[$rackId])
                ? (int) MapaRedRackUnidadLibre::where('rack_id', $rackId)->selectRaw('MAX(unidad_inicial + cantidad - 1) as fin')->value('fin')
                : 0;
            if ($finLibres > $capacidad) {
                $errores[] = ['id' => (int) $rackId, 'rack_id' => (int) $rackId, 'motivo' => "Hay unidades libres marcadas hasta la U {$finLibres}: quítalas o redúcelas antes."];
            }
            foreach (DisposicionRack::validar($delRack, $capacidad) as $error) {
                $errores[] = $error + ['rack_id' => (int) $rackId];
            }
        }

        if ($errores !== []) {
            return $this->rechazo($errores, $equipos);
        }

        DB::transaction(function () use ($racks, $equipos, $capacidades, $nuevos, $posRacks, $posEntradas, $entradasSite, $layer, $cuartoActual, $cuartoNuevo, $posDispositivos, $dispositivosCaja, $posBanderas) {
            foreach ($posBanderas as $id => $pos) {
                $equipo = $dispositivosCaja[$id];
                $previo = ['banderas_dx' => $equipo->banderas_dx, 'banderas_dy' => $equipo->banderas_dy];
                if ($previo !== $pos) {
                    $equipo->forceFill($pos)->save();
                    MapaRedHistorial::registrarEdicion(MapaRedDevice::class, $id, 'banderas_posicion', $previo, $pos);
                }
            }
            if ($cuartoNuevo !== null) {
                $cuarto = $cuartoActual ?? new MapaRedCuarto(['layer_id' => $layer->id]);
                $cuarto->ancho_px = (int) $cuartoNuevo['ancho_px'];
                $cuarto->alto_px = (int) $cuartoNuevo['alto_px'];
                if (! empty($cuartoNuevo['metros'])) {
                    $cuarto->metros_por_px = round((float) $cuartoNuevo['metros'] / (int) $cuartoNuevo['ancho_px'], 6);
                }
                if (isset($cuartoNuevo['holgura_m'])) {
                    $cuarto->holgura_m = (float) $cuartoNuevo['holgura_m'];
                }
                $cuarto->save();
            }
            foreach ($capacidades as $id => $capacidad) {
                $racks[$id]->forceFill(['capacidad_u' => $capacidad])->save();
            }
            foreach ($posRacks as $id => $pos) {
                $racks[$id]->forceFill($pos)->save();
            }
            foreach ($posEntradas as $id => $pos) {
                $entradasSite[$id]->forceFill($pos)->save();
            }
            foreach ($posDispositivos as $id => $pos) {
                $dispositivosCaja[$id]->forceFill($pos)->save();
            }
            foreach ($nuevos as $id => $pos) {
                $equipos[$id]->forceFill($pos)->save();
                // #2183 — un equipo que crece o cambia de U entra en las unidades libres: se recortan.
                UnidadesLibresRack::ocupar((int) $equipos[$id]->parent_id, $pos['rack_u'], $pos['alto_u']);
            }
        });

        // Responde corto: la pantalla ya tiene lo que movió (arrastre directo, decisión de Irving del
        // 12-nov) y la configuración completa del site más cargado pesa ~2.5 MB.
        $respuesta = ['ok' => true, 'cuarto' => MapaRedCuarto::where('layer_id', $layer->id)->first()];
        if ($nuevos !== []) {
            $respuesta['unidades_libres'] = UnidadesLibresRack::delSite((int) $layer->id);
        }

        return response()->json($respuesta);
    }

    /**
     * #2182 — mueve UN equipo a la U pedida de un rack del mismo site (otro rack o el mismo). Solo cambian
     * su rack y su U: puertos, cables, fusiones y rutas no se tocan. Si no cabe, no se mueve nada ni se
     * empuja a nadie. En la misma transacción quedan guardadas (como se ven) las U de los racks de origen
     * y destino, para que sacar o meter un equipo no reacomode a los demás. Deshacer = mover de regreso
     * (con `restaurar_libres` = lo que devolvió `libres_recortadas`, #2183).
     */
    public function mover(Request $request, int $site, int $device): JsonResponse
    {
        $datos = $request->validate([
            'rack_id' => ['required', 'integer'],
            'rack_u' => ['required', 'integer', 'min:1', 'max:999'],
            // #2183 — solo al deshacer: los bloques de unidades libres que el movimiento anterior recortó.
            'restaurar_libres' => ['sometimes', 'array', 'max:99'],
            'restaurar_libres.*.rack_id' => ['required', 'integer'],
            'restaurar_libres.*.unidad_inicial' => ['required', 'integer', 'min:1', 'max:999'],
            'restaurar_libres.*.cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'restaurar_libres.*.etiqueta' => ['nullable', 'string', 'max:40'],
        ]);
        $layer = MapaRedLayer::findOrFail($site);
        if ($layer->dialog !== 'site') {
            return $this->rechazo([['id' => $site, 'motivo' => 'Solo se mueven equipos entre los racks de un site.']]);
        }

        return DB::transaction(function () use ($layer, $device, $datos) {
            $racks = MapaRedDevice::where('layer_id', $layer->id)->where('type', 'rack')->lockForUpdate()->get()->keyBy('id');
            $equipos = MapaRedDevice::where('layer_id', $layer->id)->whereIn('parent_id', $racks->keys())->lockForUpdate()->get()->keyBy('id');

            $equipo = $equipos->get($device);
            $destino = $racks->get((int) $datos['rack_id']);
            if (! $equipo || ! $destino) {
                return $this->rechazo([['id' => $device, 'motivo' => ! $equipo ? 'Ese equipo no está en un rack de este site.' : 'Ese rack no es de este site.']]);
            }
            $origen = $racks[$equipo->parent_id];

            // Dónde se ve cada equipo ANTES de mover (guardado o calculado).
            $layout = [];
            foreach (collect([$origen, $destino])->unique('id') as $rack) {
                $layout += DisposicionRack::layoutEfectivo($equipos->where('parent_id', $rack->id)->map(fn ($e) => [
                    'id' => (int) $e->id, 'type' => (string) $e->type, 'rack_u' => $e->rack_u, 'alto_u' => DisposicionRack::alto($e),
                ])->values()->all(), DisposicionRack::capacidad($rack));
            }

            $antes = ['rack_id' => (int) $origen->id, 'rack_u' => $layout[$device]['rack_u']];
            $u = (int) $datos['rack_u'];
            $alto = $layout[$device]['alto_u'];
            $otros = $equipos->where('parent_id', $destino->id)->where('id', '!=', $device)
                ->map(fn ($e) => ['id' => (int) $e->id, 'nombre' => $this->nombre($e), 'rack_u' => $layout[$e->id]['rack_u'], 'alto_u' => $layout[$e->id]['alto_u']])->values()->all();
            // #2971 — lo que se encime se empuja en cascada; solo se rechaza si algo se sale del rack.
            $cascada = CascadaRack::calcular($otros, $u, $alto, DisposicionRack::capacidad($destino));
            if (! $cascada['ok']) {
                return $this->rechazo([['id' => $device, 'motivo' => $cascada['motivo']]], $equipos, 'No se movió el equipo: ');
            }
            foreach ($cascada['empujados'] as $p) {
                $layout[$p['id']]['rack_u'] = $p['rack_u'];
            }

            $cambiados = [];
            foreach ($layout as $id => $lugar) {
                $e = $equipos[$id];
                $nuevo = (int) $id === $device
                    ? ['parent_id' => (int) $destino->id, 'rack_u' => $u, 'alto_u' => $alto]
                    : ['parent_id' => (int) $e->parent_id, 'rack_u' => $lugar['rack_u'], 'alto_u' => $lugar['alto_u']];
                $previo = ['parent_id' => (int) $e->parent_id, 'rack_u' => $e->rack_u, 'alto_u' => $e->alto_u];
                if ($previo !== $nuevo) {
                    $e->forceFill($nuevo)->save();
                    MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $id, 'rack_posicion', $previo, $nuevo);
                }
                $cambiados[] = ['id' => (int) $id] + $nuevo;
            }

            // #2183 — el equipo entra en las unidades libres del destino: el hueco se reduce o desaparece.
            $recortados = UnidadesLibresRack::ocupar((int) $destino->id, $u, $alto);
            foreach ($cascada['empujados'] as $p) {
                $recortados = array_merge($recortados, UnidadesLibresRack::ocupar((int) $destino->id, $p['rack_u'], $layout[$p['id']]['alto_u']));
            }
            foreach ($datos['restaurar_libres'] ?? [] as $bloque) {
                if ($racks->has((int) $bloque['rack_id'])) {
                    UnidadesLibresRack::restaurar($racks[(int) $bloque['rack_id']], $bloque);
                }
            }

            return response()->json(['ok' => true, 'equipos' => $cambiados, 'antes' => $antes,
                'empujados' => $cascada['empujados'], 'libres_recortadas' => $recortados, 'unidades_libres' => UnidadesLibresRack::delSite((int) $layer->id)]);
        });
    }

    /**
     * #2971 — vista previa de mover(): a quién empujaría poner el equipo en esa U. No escribe nada.
     * Responde {ok, motivo, empujados:[{id,nombre,rack_u_antes,rack_u}]}.
     */
    public function vistaPreviaMover(Request $request, int $site, int $device): JsonResponse
    {
        $datos = $request->validate(['rack_id' => ['required', 'integer'], 'rack_u' => ['required', 'integer', 'min:1', 'max:999']]);
        $layer = MapaRedLayer::findOrFail($site);
        $racks = MapaRedDevice::where('layer_id', $layer->id)->where('type', 'rack')->get()->keyBy('id');
        $equipos = MapaRedDevice::where('layer_id', $layer->id)->whereIn('parent_id', $racks->keys())->get()->keyBy('id');
        $equipo = $equipos->get($device);
        $destino = $racks->get((int) $datos['rack_id']);
        if ($layer->dialog !== 'site' || ! $equipo || ! $destino) {
            return response()->json(['ok' => false, 'motivo' => 'Ese equipo o ese rack no es de este site.', 'empujados' => []]);
        }
        $layout = DisposicionRack::layoutEfectivo($equipos->where('parent_id', $destino->id)->where('id', '!=', $device)->map(fn ($e) => [
            'id' => (int) $e->id, 'type' => (string) $e->type, 'rack_u' => $e->rack_u, 'alto_u' => DisposicionRack::alto($e),
        ])->values()->all(), DisposicionRack::capacidad($destino));
        $otros = [];
        foreach ($layout as $id => $lugar) {
            $otros[] = ['id' => (int) $id, 'nombre' => $this->nombre($equipos[$id])] + $lugar;
        }

        return response()->json(CascadaRack::calcular($otros, (int) $datos['rack_u'], DisposicionRack::alto($equipo), DisposicionRack::capacidad($destino)));
    }

    private function rechazo(array $errores, $equipos = null, string $prefijo = 'No se guardó la disposición: '): JsonResponse
    {
        foreach ($errores as &$e) {
            $e['nombre'] = $equipos && $equipos->has($e['id']) ? $this->nombre($equipos[$e['id']]) : null;
        }

        return response()->json([
            'message' => $prefijo . $errores[0]['motivo'],
            'errores' => $errores,
        ], 422);
    }

    private function nombreRack($racks, int $id): string
    {
        $posicion = $racks->keys()->search($id);

        return 'Rack - ' . (($posicion === false ? 0 : $posicion) + 1);
    }

    private function nombreDispositivo(MapaRedDevice $d): string
    {
        return $d->type === 'client' ? 'Cliente #' . $d->id : $this->nombre($d);
    }

    private function nombre(MapaRedDevice $equipo): string
    {
        return trim((string) $equipo->name) !== '' ? (string) $equipo->name : ucfirst((string) $equipo->type) . ' #' . $equipo->id;
    }
}
