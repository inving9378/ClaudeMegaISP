<?php

use App\Modules\Addons\MapaRed\Controllers\BusquedaController;
use App\Modules\Addons\MapaRed\Controllers\CableAltaRapidaController;
use App\Modules\Addons\MapaRed\Controllers\CatalogosController;
use App\Modules\Addons\MapaRed\Controllers\EquiposCatalogoController;
use App\Modules\Addons\MapaRed\Controllers\CoberturaController;
use App\Modules\Addons\MapaRed\Controllers\CoberturaExternaController;
use App\Modules\Addons\MapaRed\Controllers\CoberturaDeclaradaController;
use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Controllers\ConvertirRedPrincipalController;
use App\Modules\Addons\MapaRed\Controllers\DevicesController;
use App\Modules\Addons\MapaRed\Controllers\DisposicionController;
use App\Modules\Addons\MapaRed\Controllers\ReconfigurarDisposicionController;
use App\Modules\Addons\MapaRed\Controllers\UnidadesLibresController;
use App\Modules\Addons\MapaRed\Controllers\CajaInfoController;
use App\Modules\Addons\MapaRed\Controllers\SiteInfoController;
use App\Modules\Addons\MapaRed\Controllers\SiteRejillasController;
use App\Modules\Addons\MapaRed\Controllers\SiteAsignacionesController;
use App\Modules\Addons\MapaRed\Controllers\SiteTroncalesController;
use App\Modules\Addons\MapaRed\Controllers\EntradasOdfController;
use App\Modules\Addons\MapaRed\Controllers\BandejaLlegadaController;
use App\Modules\Addons\MapaRed\Controllers\DropAltaRapidaController;
use App\Modules\Addons\MapaRed\Controllers\DropFibraComparativoController;
use App\Modules\Addons\MapaRed\Controllers\DuctoTunelAltaRapidaController;
use App\Modules\Addons\MapaRed\Controllers\EmpalmesController;
use App\Modules\Addons\MapaRed\Controllers\EnlacesController;
use App\Modules\Addons\MapaRed\Controllers\EnlacesServicioController;
use App\Modules\Addons\MapaRed\Controllers\FotosController;
use App\Modules\Addons\MapaRed\Controllers\HilosController;
use App\Modules\Addons\MapaRed\Controllers\ImpactoController;
use App\Modules\Addons\MapaRed\Controllers\ImportadorController;
use App\Modules\Addons\MapaRed\Controllers\KMZController;
use App\Modules\Addons\MapaRed\Controllers\LayersController;
use App\Modules\Addons\MapaRed\Controllers\MapaRedController;
use App\Modules\Addons\MapaRed\Controllers\MaterialSiteController;
use App\Modules\Addons\MapaRed\Controllers\NapAltaRapidaController;
use App\Modules\Addons\MapaRed\Controllers\NapOcupacionController;
use App\Modules\Addons\MapaRed\Controllers\NapSaludController;
use App\Modules\Addons\MapaRed\Controllers\ProyectExportController;
use App\Modules\Addons\MapaRed\Controllers\ProyectsController;
use App\Modules\Addons\MapaRed\Controllers\SectoresController;
use App\Modules\Addons\MapaRed\Controllers\ServiceBoxController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red', [MapaRedController::class, 'index'])
    ->name('mapa-red.index');

// Item #1649 (cajas F-E) — QR por caja: la ficha va CON LOGIN (nunca pública). Redirige al mapa enfocando la caja.
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red/c/{codigo}', [\App\Modules\Addons\MapaRed\Controllers\CajaQrController::class, 'ficha'])
    ->name('mapa-red.caja-qr');

// Item #1652 (cajas F-E2) — etiquetas imprimibles (QR + nombre + código) de las cajas con código de un site.
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red/cajas/etiquetas', [\App\Modules\Addons\MapaRed\Controllers\CajaQrController::class, 'etiquetas'])
    ->name('mapa-red.cajas-etiquetas');

// #2530 (Z2) — vista de SOLO zonas de cobertura publicadas (rol Vendedor), separada del mapa de red:
// fuera de /mapa-red/** a propósito, con su propio permiso `mapared.zona_cobertura.view`.
Route::middleware(['web', 'auth', 'check_route_permission'])->prefix('zonas-cobertura')->group(function () {
    Route::get('/', [\App\Modules\Addons\MapaRed\Controllers\ZonasCoberturaVistaController::class, 'index'])->name('zonas-cobertura.index');
    Route::get('/api/zonas', [\App\Modules\Addons\MapaRed\Controllers\ZonasCoberturaVistaController::class, 'zonas'])->name('zonas-cobertura.api.zonas');
    Route::get('/api/consultar', [\App\Modules\Addons\MapaRed\Controllers\ZonasCoberturaVistaController::class, 'consultar'])->name('zonas-cobertura.api.consultar');
});

// MR-08 Fase 3 (item #9990534) — página dedicada de administración de catálogos,
// separada del mapa (decisión ya tomada por Irving en el item padre #9990505, q1).
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red/catalogos', [MapaRedController::class, 'catalogos'])
    ->name('mapa-red.catalogos');

// #3149 — reporte de drops instalados sin cliente (solo lectura).
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red/drops-sin-cliente', [\App\Modules\Addons\MapaRed\Controllers\DropsCajaController::class, 'pantallaSinCliente'])
    ->name('mapa-red.drops-sin-cliente');

// #1405 (M-S3 F3) — pantalla de administración del catálogo de equipos.
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red/equipos-catalogo', [MapaRedController::class, 'equiposCatalogo'])
    ->name('mapa-red.equipos-catalogo');

// MR-19 Fase 1 (item #9990565) — export PDF de la carta de empalme, fuera del prefix api
// porque sirve el binario directo (download), no JSON.
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/mapa-red/empalmes/carta-pdf', [EmpalmesController::class, 'cartaPdf'])
    ->name('mapa-red.empalmes.carta-pdf');

/*
 * MR-06a-2 (item #9990334) — port de ConnectionsController + DevicesController al
 * namespace MapaRed, apuntando a los modelos mapared_* (NO a los legacy map_*).
 * Rutas NUEVAS y aditivas bajo /mapa-red/api/*; las rutas viejas /maps/* (módulo Mapas)
 * quedan intactas. Gateadas por el mismo permiso mapa_red_view (patrón /mapa-red/**
 * en config/route_permission.php ya las cubre).
 *
 * MR-06a-4 (item #9990336) suma el bloque de LayersController al mismo grupo.
 * `devicesFromRack` NO se porta: no existe en el controller original (ruta rota sin caller).
 *
 * Item #1336 — mapa_red_view sobre la URL no distingue verbo, así que cada ruta que escribe
 * pide además `mapa_red.escribe:<grupo>` (permisos por grupo en Support\PermisoEscritura).
 * Las que ya traían su propio permiso (catálogos, cobertura declarada, enlaces, fotos, órdenes)
 * y los POST que solo consultan (configuration, avaiables-*, previews…) se quedan como estaban.
 */
/*
| Item #1159 — consulta PÚBLICA de cobertura para sistemas de fuera (el asistente Sofía, en Vercel).
| SIN `web`/`auth`/`check_route_permission`: sin sesión ni cookies. La protege una clave Bearer
| (`api_externo_claves`, alcance «cobertura», se crea con `php artisan api-externo:clave crear`)
| más un límite por IP y otro por clave. Contesta solo {cobertura, distancia_m}.
*/
Route::middleware([
    'throttle:' . config('api_externo.limite_por_ip_minuto', 120) . ',1,api-externo-ip',
    'clave.externa:cobertura',
])->get('/api/externo/cobertura', [CoberturaExternaController::class, 'consultar'])
    ->name('api-externo.cobertura');

Route::middleware(['web', 'auth', 'check_route_permission'])->prefix('mapa-red/api')->group(function () {
    Route::get('/zones', [ConnectionsController::class, 'zones'])->name('mapa-red.api.zones');

    Route::post('/connections', [ConnectionsController::class, 'store'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.store');
    Route::put('/connections/{connection}', [ConnectionsController::class, 'update'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.update');
    Route::delete('/connections/{connection}', [ConnectionsController::class, 'destroy'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.destroy');
    Route::post('/connections/{id}/restaurar', [ConnectionsController::class, 'restaurar'])->whereNumber('id')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.restaurar');
    Route::post('/layers/{siteId}/connections/quitar-varias', [ConnectionsController::class, 'quitarVarias'])->whereNumber('siteId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.quitar-varias');
    Route::post('/layers/{siteId}/connections/restaurar-varias', [ConnectionsController::class, 'restaurarVarias'])->whereNumber('siteId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.restaurar-varias');
    Route::post('/connections/dual', [ConnectionsController::class, 'conectarDual'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.dual');
    Route::post('/connections/dual/lado', [ConnectionsController::class, 'conectarLadoDual'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.dual.lado');
    Route::post('/connections-multiple/{id}', [ConnectionsController::class, 'connectionsMultiple'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections-multiple');
    Route::post('/connections/cut/{id}', [ConnectionsController::class, 'cutConnections'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.connections.cut');

    Route::post('/devices', [DevicesController::class, 'store'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.store');
    Route::put('/devices/{device}', [DevicesController::class, 'update'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.update');
    Route::delete('/devices/{device}', [DevicesController::class, 'destroy'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.destroy');
    Route::post('/devices/save-port/{id}', [DevicesController::class, 'savePort'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.save-port');
    // #1582 (F3 de #1565) — lámpara de encendido del puerto (guardado inmediato; Deshacer = otro PUT).
    Route::put('/device-ports/{portId}/encendido', [DevicesController::class, 'encenderPuerto'])->whereNumber('portId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.device-ports.encendido');
    // #1608 — liga de un equipo OLT del mapa con el módulo OLTs (sugerencia por nombre + confirmación; nunca
    // automática). Los datos de la OLT salen del contrato FuenteDatosOlt (hoy alimentado por SmartOLT).
    Route::get('/devices/{id}/olt', [\App\Modules\Addons\MapaRed\Controllers\OltLigaController::class, 'show'])->whereNumber('id')->name('mapa-red.api.devices.olt');
    Route::put('/devices/{id}/olt', [\App\Modules\Addons\MapaRed\Controllers\OltLigaController::class, 'ligar'])->whereNumber('id')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.olt.ligar');
    // #1615 — zonas por puerto PON (código del site + prefijo + número), únicas por site; sin migración.
    Route::put('/device-ports/{portId}/zona', [\App\Modules\Addons\MapaRed\Controllers\ZonasController::class, 'puerto'])->whereNumber('portId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.device-ports.zona');
    Route::post('/layers/{siteId}/zonas', [\App\Modules\Addons\MapaRed\Controllers\ZonasController::class, 'lote'])->whereNumber('siteId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.zonas');
    Route::put('/layers/{siteId}/zonas-config', [\App\Modules\Addons\MapaRed\Controllers\ZonasController::class, 'config'])->whereNumber('siteId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.zonas-config');
    // #1625 — auditoría de solo lectura del número de caja por zona (sin patrón, repetidos, zona inexistente).
    Route::get('/cajas/auditoria', [\App\Modules\Addons\MapaRed\Controllers\CajasZonaController::class, 'auditar'])->name('mapa-red.api.cajas.auditoria');
    // #1650 (cajas F-A2) — pendientes de nombre de caja: propuesta por zona (solo lectura) y cambio de UN nombre.
    Route::get('/cajas/pendientes-nombre', [\App\Modules\Addons\MapaRed\Controllers\CajasNombreController::class, 'pendientes'])->name('mapa-red.api.cajas.pendientes-nombre');
    Route::get('/cajas/{layerId}/propuesta-nombre', [\App\Modules\Addons\MapaRed\Controllers\CajasNombreController::class, 'propuesta'])->whereNumber('layerId')->name('mapa-red.api.cajas.propuesta-nombre');
    Route::put('/cajas/{layerId}/nombre', [\App\Modules\Addons\MapaRed\Controllers\CajasNombreController::class, 'nombre'])->whereNumber('layerId')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.cajas.nombre');
    Route::post('/devices/add-ports/{id}', [DevicesController::class, 'addPorts'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.add-ports');
    Route::post('/devices/change-card-olt-direction/{id}', [DevicesController::class, 'changeCardOLTDirection'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.devices.change-card-olt-direction');

    /*
     * MR-06a-3 (item #9990335) — port de KMZController. La ruta vieja /maps/kmz (módulo
     * Mapas) queda intacta escribiendo en map_* (sigue siendo el motor vivo hasta que
     * MR-05 migre los datos); esta es aditiva y apunta a mapared_*.
     */
    Route::post('/kmz/{id}', [KMZController::class, 'loadKMZ'])->middleware('mapa_red.escribe:kmz')->name('mapa-red.api.kmz.load-with-parent');
    Route::post('/kmz', [KMZController::class, 'loadKMZ'])->middleware('mapa_red.escribe:kmz')->name('mapa-red.api.kmz.load');

    // #3095 — órdenes de Talento desde elementos de Proyectos (crear va por el alta de Talento).
    Route::get('/layers/{id}/ordenes', [\App\Modules\Addons\MapaRed\Controllers\OrdenDesdeMapaController::class, 'ficha'])->whereNumber('id')->name('mapa-red.api.layers.ordenes');
    Route::get('/orden-elementos', [\App\Modules\Addons\MapaRed\Controllers\OrdenDesdeMapaController::class, 'elementos'])->middleware('permission:mapared_generar_orden')->name('mapa-red.api.orden-elementos');

    Route::middleware('permission:mapared_convertir_red')->group(function () {
        Route::get('/ordenes/{ordenTipo}/{ordenId}/elementos', [ConvertirRedPrincipalController::class, 'elementos'])->name('mapa-red.api.ordenes.elementos');
        Route::post('/ordenes/{ordenTipo}/{ordenId}/elementos/{layerId}/convertir', [ConvertirRedPrincipalController::class, 'convertir'])->name('mapa-red.api.ordenes.convertir');
        Route::post('/ordenes/{ordenTipo}/{ordenId}/elementos/{layerId}/revertir', [ConvertirRedPrincipalController::class, 'revertir'])->name('mapa-red.api.ordenes.revertir');
    });

    Route::get('/layers', [LayersController::class, 'index']);
    // #2534 — proyecto activo del usuario (destino por defecto de lo que dibuja). Cada quien el suyo.
    Route::get('/proyecto-activo', [\App\Modules\Addons\MapaRed\Controllers\ProyectoActivoController::class, 'show'])->name('mapa-red.api.proyecto-activo');
    Route::put('/proyecto-activo', [\App\Modules\Addons\MapaRed\Controllers\ProyectoActivoController::class, 'update'])->name('mapa-red.api.proyecto-activo.update');
    Route::post('/layers', [LayersController::class, 'store'])->middleware('mapa_red.escribe:elemento-add');
    Route::put('/layers/{id}', [LayersController::class, 'update'])->middleware('mapa_red.escribe:elemento-edit');
    Route::patch('/layers/{id}', [LayersController::class, 'update'])->middleware('mapa_red.escribe:elemento-edit');
    Route::delete('/layers/{id}', [LayersController::class, 'destroy'])->middleware('mapa_red.escribe:elemento-remove');

    Route::post('/layers/configuration/{id}', [LayersController::class, 'configuration']);
    // #1338 — conexiones de un equipo al encender su ojo (o un lote para «Mostrar todos»). Solo consulta.
    Route::get('/layers/{id}/conexiones', [LayersController::class, 'conexiones'])->whereNumber('id')->name('mapa-red.api.layers.conexiones');
    // #1331 — «Editar disposición» → Guardar: U de cada equipo en sus racks (un solo envío por site).
    Route::put('/layers/{site}/disposicion', [DisposicionController::class, 'update'])->whereNumber('site')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.disposicion');
    // #2182 — mover un equipo a otro rack del site (o a otra U del mismo); sus conexiones no se tocan.
    Route::post('/layers/{site}/equipos/{device}/mover-rack', [DisposicionController::class, 'mover'])->whereNumber(['site', 'device'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.equipos.mover-rack');
    // #2971 — vista previa del reacomodo en cascada (a quién empuja); no escribe.
    Route::post('/layers/{site}/equipos/{device}/mover-rack/vista-previa', [DisposicionController::class, 'vistaPreviaMover'])->whereNumber(['site', 'device'])->name('mapa-red.api.layers.equipos.mover-rack.vista-previa');
    // #2183 — bloques de unidades libres de los racks del site (no son equipos).
    Route::get('/layers/{site}/unidades-libres', [UnidadesLibresController::class, 'index'])->whereNumber('site')->name('mapa-red.api.layers.unidades-libres');
    Route::post('/layers/{site}/unidades-libres', [UnidadesLibresController::class, 'store'])->whereNumber('site')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.unidades-libres.crear');
    Route::put('/layers/{site}/unidades-libres/{unidad}', [UnidadesLibresController::class, 'update'])->whereNumber(['site', 'unidad'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.unidades-libres.cambiar');
    Route::delete('/layers/{site}/unidades-libres/{unidad}', [UnidadesLibresController::class, 'destroy'])->whereNumber(['site', 'unidad'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.unidades-libres.quitar');
    // #1397 — pestaña «Información» del site.
    Route::get('/layers/{site}/info', [SiteInfoController::class, 'show'])->whereNumber('site')->name('mapa-red.api.layers.info');
    Route::put('/layers/{site}/info', [SiteInfoController::class, 'update'])->whereNumber('site')->middleware('mapa_red.escribe:elemento-edit')->name('mapa-red.api.layers.info.update');
    // #2410 — ficha de la caja de empalme (junction_box).
    Route::get('/layers/{caja}/caja-info', [CajaInfoController::class, 'show'])->whereNumber('caja')->name('mapa-red.api.layers.caja-info');
    Route::put('/layers/{caja}/caja-info', [CajaInfoController::class, 'update'])->whereNumber('caja')->middleware('mapa_red.escribe:caja-info')->name('mapa-red.api.layers.caja-info.update');
    // #3298 — potencia de llegada por hilo en la caja de empalme: últimas por caja, historial por hilo y captura en lote.
    Route::get('/layers/{caja}/potencia-hilos', [\App\Modules\Addons\MapaRed\Controllers\PotenciaHiloController::class, 'index'])->whereNumber('caja')->name('mapa-red.api.layers.potencia-hilos');
    Route::get('/layers/{caja}/potencia-hilos/{hilo}/historial', [\App\Modules\Addons\MapaRed\Controllers\PotenciaHiloController::class, 'historial'])->whereNumber(['caja', 'hilo'])->name('mapa-red.api.layers.potencia-hilos.historial');
    Route::post('/layers/{caja}/potencia-hilos', [\App\Modules\Addons\MapaRed\Controllers\PotenciaHiloController::class, 'store'])->whereNumber('caja')->middleware('mapa_red.escribe:caja-info')->name('mapa-red.api.layers.potencia-hilos.store');
    // #3229 — catálogo de modelos de caja. Se lee con mapa_red_view; administrarlo pide editar cajas. Sin borrado.
    Route::get('/modelos-caja', [\App\Modules\Addons\MapaRed\Controllers\ModelosCajaController::class, 'index'])->name('mapa-red.api.modelos-caja');
    Route::post('/modelos-caja', [\App\Modules\Addons\MapaRed\Controllers\ModelosCajaController::class, 'store'])->middleware('mapa_red.escribe:modelos-caja')->name('mapa-red.api.modelos-caja.store');
    Route::put('/modelos-caja/orden', [\App\Modules\Addons\MapaRed\Controllers\ModelosCajaController::class, 'ordenar'])->middleware('mapa_red.escribe:modelos-caja')->name('mapa-red.api.modelos-caja.orden');
    Route::put('/modelos-caja/{modelo}', [\App\Modules\Addons\MapaRed\Controllers\ModelosCajaController::class, 'update'])->whereNumber('modelo')->middleware('mapa_red.escribe:modelos-caja')->name('mapa-red.api.modelos-caja.update');
    // #2781 — raquetas de las troncales dibujadas (para pintarlas) y cable de una troncal (lo crea si falta).
    Route::get('/rutas/raquetas', [\App\Modules\Addons\MapaRed\Controllers\RaquetasController::class, 'porRutas'])->name('mapa-red.api.rutas.raquetas');
    Route::post('/rutas/{ruta}/cable', [\App\Modules\Addons\MapaRed\Controllers\RaquetasController::class, 'cableDeRuta'])->whereNumber('ruta')->middleware('mapa_red.escribe:caja-info')->name('mapa-red.api.rutas.cable');
    // #2796 — raquetas (reserva de fibra) de un cable; mismo candado que editar cajas.
    Route::get('/cables/{cable}/raquetas', [\App\Modules\Addons\MapaRed\Controllers\RaquetasController::class, 'index'])->whereNumber('cable')->name('mapa-red.api.cables.raquetas');
    Route::post('/cables/{cable}/raquetas', [\App\Modules\Addons\MapaRed\Controllers\RaquetasController::class, 'store'])->whereNumber('cable')->middleware('mapa_red.escribe:caja-info')->name('mapa-red.api.cables.raquetas.store');
    Route::put('/cables/{cable}/raquetas/{raqueta}', [\App\Modules\Addons\MapaRed\Controllers\RaquetasController::class, 'update'])->whereNumber(['cable', 'raqueta'])->middleware('mapa_red.escribe:caja-info')->name('mapa-red.api.cables.raquetas.update');
    Route::delete('/cables/{cable}/raquetas/{raqueta}', [\App\Modules\Addons\MapaRed\Controllers\RaquetasController::class, 'destroy'])->whereNumber(['cable', 'raqueta'])->middleware('mapa_red.escribe:caja-info')->name('mapa-red.api.cables.raquetas.destroy');
    // #1398 (M-S2) — entradas de fibra, rejillas y rutas de cable del site.
    Route::get('/layers/{site}/rejillas', [SiteRejillasController::class, 'index'])->whereNumber('site')->name('mapa-red.api.site.rejillas');
    Route::middleware('mapa_red.escribe:contenido-site')->whereNumber(['site', 'entrada', 'rejilla'])->group(function () {
        Route::post('/layers/{site}/entradas-site', [SiteRejillasController::class, 'guardarEntrada']);
        Route::put('/layers/{site}/entradas-site/{entrada}', [SiteRejillasController::class, 'guardarEntrada']);
        Route::delete('/layers/{site}/entradas-site/{entrada}', [SiteRejillasController::class, 'borrarEntrada']);
        Route::post('/layers/{site}/rejillas', [SiteRejillasController::class, 'guardarRejilla']);
        Route::put('/layers/{site}/rejillas/{rejilla}', [SiteRejillasController::class, 'guardarRejilla']);
        Route::delete('/layers/{site}/rejillas/{rejilla}', [SiteRejillasController::class, 'borrarRejilla']);
        Route::post('/layers/{site}/rutas-rejilla', [SiteRejillasController::class, 'enrutar']);
        Route::put('/layers/{site}/rutas-rejilla/{conexion}/manual', [SiteRejillasController::class, 'guardarRutaManual'])->whereNumber('conexion');
        Route::delete('/layers/{site}/rutas-rejilla/{conexion}/manual', [SiteRejillasController::class, 'rutaAutomatica'])->whereNumber('conexion');
    });

    // #1400 (M-S4) — troncales del site, vista frente/atrás.
    Route::get('/layers/{site}/troncales', [SiteTroncalesController::class, 'index'])->whereNumber('site')->name('mapa-red.api.site.troncales');
    Route::post('/layers/{site}/troncales/vincular', [SiteTroncalesController::class, 'vincular'])->whereNumber('site')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.site.troncales.vincular');

    // #1438 (M-S8 F1) — asignación hilo→puerto (planeado/instalado, historial).
    Route::get('/layers/{site}/asignaciones', [SiteAsignacionesController::class, 'index'])->whereNumber('site');
    // #1953 — conexión trasera consecutiva al soltar la punta (vista previa, conectar, deshacer persistente).
    Route::post('/layers/{site}/conexion-trasera/previsualizar', [SiteAsignacionesController::class, 'previsualizarConexion'])->whereNumber('site');
    Route::middleware('mapa_red.escribe:contenido-site')->whereNumber('site')->group(function () {
        Route::post('/layers/{site}/conexion-trasera', [SiteAsignacionesController::class, 'conectarTrasero']);
        Route::post('/layers/{site}/conexion-trasera/deshacer', [SiteAsignacionesController::class, 'deshacerConexionTrasera']);
    });
    // #2779 (F1b de #2766) — bandeja de llegada: llave OFF = 404, permiso mapa_red_trazar dentro del controller.
    Route::prefix('/layers/{site}/bandeja-llegada')->whereNumber('site')->group(function () {
        Route::post('/conectar-buffer', [BandejaLlegadaController::class, 'conectarBuffer']);
        Route::post('/conectar-hilo', [BandejaLlegadaController::class, 'conectarHilo']);
        Route::post('/desconectar', [BandejaLlegadaController::class, 'desconectar']);
        Route::put('/perdida', [BandejaLlegadaController::class, 'perdida']);
    });
    // #1903 — troncales a <= radio (m) de las coordenadas del site. Solo lectura.
    Route::get('/layers/{site}/troncales-cercanas', [SiteAsignacionesController::class, 'troncalesCercanas'])->whereNumber('site');
    Route::get('/layers/{site}/asignaciones/resumen', [SiteAsignacionesController::class, 'resumen'])->whereNumber('site');
    Route::get('/layers/{site}/asignaciones/historial', [SiteAsignacionesController::class, 'historial'])->whereNumber('site');
    // #1478 (M-S8 F2a) — entradas con cable/tubos/hilos y ruta por rejillas con largo.
    Route::get('/layers/{site}/entradas-detalle', [SiteAsignacionesController::class, 'entradas'])->whereNumber('site');
    // #2067 — tramos ducto → puerto trasero para el lienzo.
    Route::get('/layers/{site}/ducto-lineas', [SiteAsignacionesController::class, 'lineasDucto'])->whereNumber('site');
    Route::get('/layers/{site}/entradas-site/{entrada}/ruta-propuesta', [SiteAsignacionesController::class, 'proponerRuta'])->whereNumber(['site', 'entrada']);
    // #1499 (M-S9 F4b) — datos del latiguillo.
    Route::get('/layers/{site}/latiguillos/{conexion}', [SiteAsignacionesController::class, 'latiguillo'])->whereNumber(['site', 'conexion']);
    Route::middleware('mapa_red.escribe:contenido-site')->whereNumber(['site', 'conexion'])->group(function () {
        Route::put('/layers/{site}/latiguillos/{conexion}', [SiteAsignacionesController::class, 'guardarLatiguillo']);
        Route::post('/layers/{site}/latiguillos/{conexion}/estado', [SiteAsignacionesController::class, 'marcarLatiguillo']);
    });
    Route::middleware('mapa_red.escribe:contenido-site')->whereNumber(['site', 'entrada'])->group(function () {
        Route::put('/layers/{site}/entradas-site/{entrada}/cable', [SiteAsignacionesController::class, 'conectarEntrada']);
        Route::post('/layers/{site}/entradas-site/{entrada}/ruta', [SiteAsignacionesController::class, 'guardarRuta']);
        Route::post('/layers/{site}/asignaciones', [SiteAsignacionesController::class, 'asignar']);
        Route::post('/layers/{site}/asignaciones/desasignar', [SiteAsignacionesController::class, 'desasignar']);
        Route::post('/layers/{site}/asignaciones/marcar', [SiteAsignacionesController::class, 'marcar']);
        Route::post('/layers/{site}/asignaciones/fusion', [SiteAsignacionesController::class, 'fusion']); // #2178
        Route::post('/layers/{site}/asignaciones/deshacer', [SiteAsignacionesController::class, 'deshacer']);
    });
    // #2050 — el plan de todos los ODF del site en una llamada (lo pide el lienzo al encender o ver atrás).
    Route::get('/layers/{site}/entradas-odf', [EntradasOdfController::class, 'delSite'])->whereNumber('site')->name('mapa-red.api.site.entradas-odf');
    // #1680 (E3) — plan de entradas al ODF: entrada + troncal + rango de hilos y desfase (JSON del ODF, sin migración).
    Route::get('/layers/{site}/equipos/{device}/entradas-odf', [EntradasOdfController::class, 'show'])->whereNumber(['site', 'device'])->name('mapa-red.api.equipos.entradas-odf');
    Route::put('/layers/{site}/equipos/{device}/entradas-odf', [EntradasOdfController::class, 'update'])->whereNumber(['site', 'device'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.equipos.entradas-odf.update');
    // #1401 (M-S5) — acercamiento a un equipo: equipo, vecinos del rack, puertos y conexiones en una petición.
    Route::get('/layers/{site}/equipos/{device}/acercamiento', [\App\Modules\Addons\MapaRed\Controllers\AcercamientoController::class, 'show'])->whereNumber(['site', 'device'])->name('mapa-red.api.equipos.acercamiento');
    Route::get('/layers/{id}/resumen', [LayersController::class, 'resumen'])->name('mapa-red.api.layers.resumen');
    Route::get('/layers/{id}/historial', [LayersController::class, 'historial'])->name('mapa-red.api.layers.historial');
    Route::post('/layers/convert-from-project/{id}', [LayersController::class, 'convertLayersFromProject'])->middleware('mapa_red.escribe:carpeta-edit');
    Route::post('/layers/convert-from-layer/{id}', [LayersController::class, 'convertLayerFromLayer'])->middleware('mapa_red.escribe:carpeta-edit');
    Route::post('/layers/convert-from-tickeds', [LayersController::class, 'convertLayersFromTickeds'])->middleware('mapa_red.escribe:carpeta-edit');
    Route::post('/layers/destroy-multiple', [LayersController::class, 'destroyMultiple'])->middleware('mapa_red.escribe:elemento-remove');
    Route::post('/layers/coords/{id}', [LayersController::class, 'coords'])->middleware('mapa_red.escribe:elemento-edit');
    Route::post('/layers/avaiables-routes/{id}', [LayersController::class, 'avaiablesRoutes']);
    Route::post('/layers/avaiables-routes', [LayersController::class, 'avaiablesRoutes']);
    Route::post('/layers/assign-routes/{id}', [LayersController::class, 'assignRoutes'])->middleware('mapa_red.escribe:contenido-site');
    Route::post('/layers/create-input/{id}', [LayersController::class, 'createInput'])->middleware('mapa_red.escribe:contenido-site');
    Route::post('/layers/update-input/{id}', [LayersController::class, 'updateInput'])->middleware('mapa_red.escribe:contenido-site');
    Route::post('/layers/update-markers-distance-from-route/{id}', [LayersController::class, 'updateMarkersDistanceFromRoute'])->middleware('mapa_red.escribe:contenido-site');
    // #2177 — lado, orden y capacidad de las entradas de una caja.
    Route::put('/layers/{id}/entradas-colocacion', [\App\Modules\Addons\MapaRed\Controllers\EntradasColocacionController::class, 'update'])->whereNumber('id')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.entradas-colocacion');
    Route::delete('/layers/unassign-route/{id}', [LayersController::class, 'unassignRoute'])->middleware('mapa_red.escribe:contenido-site');
    Route::post('/layers/change-route-position/{id}', [LayersController::class, 'changeRoutePosition'])->middleware('mapa_red.escribe:contenido-site');
    Route::post('/change-classification', [LayersController::class, 'changeClassification'])->middleware('mapa_red.escribe:clasificacion');
    Route::post('/client-to-service-box/{client}/{box}', [LayersController::class, 'addClientToServiceBox'])->middleware('mapa_red.escribe:caja-servicio');
    Route::post('/projects/move-marker/{node}/{to}', [LayersController::class, 'moveMarker'])->middleware('mapa_red.escribe:carpeta-edit');
    Route::post('/projects/move-marker/{node}', [LayersController::class, 'moveMarker'])->middleware('mapa_red.escribe:carpeta-edit');

    // MR-06a-5 (item #9990337) — port de ProyectsController + ServiceBoxController.
    // EXCLUYE ServiceBoxController::savePort (sin caller en frontend, confirmado MR-01c).
    Route::post('/projects/get-clients', [ProyectsController::class, 'clients'])->name('mapa-red.api.projects.get-clients');
    Route::post('/projects/clients-without-project', [ProyectsController::class, 'clientsWithoutProject'])->name('mapa-red.api.projects.clients-without-project');
    // #1948 — árbol lateral: conteos por nivel, hijos paginados y grupos (zona/colonia/segmento). Solo lectura.
    Route::get('/arbol/conteos', [\App\Modules\Addons\MapaRed\Controllers\ArbolLateralController::class, 'conteos'])->name('mapa-red.api.arbol.conteos');
    Route::get('/arbol/hijos', [\App\Modules\Addons\MapaRed\Controllers\ArbolLateralController::class, 'hijos'])->name('mapa-red.api.arbol.hijos');
    Route::get('/arbol/grupos', [\App\Modules\Addons\MapaRed\Controllers\ArbolLateralController::class, 'grupos'])->name('mapa-red.api.arbol.grupos');
    Route::get('/arbol/grupos/{agrupar}/{grupo}/elementos', [\App\Modules\Addons\MapaRed\Controllers\ArbolLateralController::class, 'elementos'])->name('mapa-red.api.arbol.elementos');
    Route::get('/projects/children', [ProyectsController::class, 'children'])->name('mapa-red.api.projects.children');
    Route::get('/projects', [ProyectsController::class, 'index'])->name('mapa-red.api.projects.index');
    // #2225 — árbol ligero (esqueleto) y coordenadas/datos a pedido. Solo lectura.
    Route::get('/projects/esqueleto', [ProyectsController::class, 'esqueleto'])->name('mapa-red.api.projects.esqueleto');
    Route::get('/projects/detalle', [ProyectsController::class, 'detalle'])->name('mapa-red.api.projects.detalle');
    Route::get('/projects/zona', [ProyectsController::class, 'zona'])->name('mapa-red.api.projects.zona');
    Route::post('/projects', [ProyectsController::class, 'store'])->middleware('mapa_red.escribe:carpeta-add')->name('mapa-red.api.projects.store');
    Route::put('/projects/{project}', [ProyectsController::class, 'update'])->middleware('mapa_red.escribe:carpeta-edit')->name('mapa-red.api.projects.update');
    Route::delete('/projects/{project}', [ProyectsController::class, 'destroy'])->middleware('mapa_red.escribe:carpeta-remove')->name('mapa-red.api.projects.destroy');
    Route::post('/projects/move-folder/{node}/{to}', [ProyectsController::class, 'moveFolder'])->middleware('mapa_red.escribe:carpeta-edit')->name('mapa-red.api.projects.move-folder-to');
    Route::post('/projects/move-folder/{node}', [ProyectsController::class, 'moveFolder'])->middleware('mapa_red.escribe:carpeta-edit')->name('mapa-red.api.projects.move-folder');

    // MR-25 Fase 4 (item #9990445) — exportadores de un proyecto (D21): KML, GeoJSON, BOM XLSX.
    // La carta de empalme PDF del mismo DoD ya existe aparte (MR-19, #9990565, scoped por
    // elemento contenedor): GET /mapa-red/empalmes/carta-pdf.
    Route::get('/projects/{id}/export/kml', [ProyectExportController::class, 'kml'])->name('mapa-red.api.projects.export.kml');
    Route::get('/projects/{id}/export/geojson', [ProyectExportController::class, 'geojson'])->name('mapa-red.api.projects.export.geojson');
    Route::get('/projects/{id}/export/bom', [ProyectExportController::class, 'bom'])->name('mapa-red.api.projects.export.bom');

    Route::post('/service-box/selected-clients/{id}', [ServiceBoxController::class, 'getSelectedClients'])->name('mapa-red.api.service-box.selected-clients');
    Route::post('/service-box/avaiables-clients', [ServiceBoxController::class, 'getAvaiablesClients'])->name('mapa-red.api.service-box.avaiables-clients');
    Route::post('/service-box/remove-clients', [ServiceBoxController::class, 'removeClients'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.service-box.remove-clients');
    Route::post('/service-box/remove-client/{id}', [ServiceBoxController::class, 'removeClient'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.service-box.remove-client');
    Route::post('/service-box/add-clients/{id}', [ServiceBoxController::class, 'addClients'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.service-box.add-clients');
    Route::post('/service-box/remove-client-from-drop/{id}', [ServiceBoxController::class, 'removeClientFromDrop'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.service-box.remove-client-from-drop');

    // MR-11 (item #947) — hilos como entidad propia, ocupación por cable.
    Route::get('/cables/{cable}/hilos', [HilosController::class, 'porCable'])->name('mapa-red.api.hilos.por-cable');
    Route::put('/hilos/{id}', [HilosController::class, 'update'])->middleware('mapa_red.escribe:ruta-edit')->name('mapa-red.api.hilos.update');

    // MR-14 (item #950) — enlace de servicio cliente/ONT ↔ puerto de NAP ↔ hilo.
    Route::get('/enlaces-servicio/por-nap', [EnlacesServicioController::class, 'porNap'])->name('mapa-red.api.enlaces-servicio.por-nap');
    Route::post('/enlaces-servicio', [EnlacesServicioController::class, 'store'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.enlaces-servicio.store');
    Route::put('/enlaces-servicio/{id}', [EnlacesServicioController::class, 'update'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.enlaces-servicio.update');

    // MR-21 (item #957) — semáforo de salud por NAP alimentado por MultiOLT (D18).
    Route::get('/naps/salud', [NapSaludController::class, 'dashboard'])->name('mapa-red.api.naps.salud');
    Route::get('/naps/salud-lote', [NapSaludController::class, 'lote'])->name('mapa-red.api.naps.salud-lote');
    Route::put('/naps/{layerId}/potencia-instalacion', [NapSaludController::class, 'actualizarPotenciaInstalacion'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.naps.potencia-instalacion');
    Route::get('/naps/{layerId}/potencia-historial', [NapSaludController::class, 'potenciaHistorial'])->name('mapa-red.api.naps.potencia-historial');

    // 16-dic-2026 (pedido de Irving) — velocidad del cliente en su caja: su plan y «Medir ahora» en su MikroTik (solo lectura).
    Route::get('/clientes/{clientId}/velocidad', [\App\Modules\Addons\MapaRed\Controllers\VelocidadClienteController::class, 'show'])->whereNumber('clientId')->name('mapa-red.api.clientes.velocidad');
    Route::post('/clientes/{clientId}/velocidad/medir', [\App\Modules\Addons\MapaRed\Controllers\VelocidadClienteController::class, 'medir'])->whereNumber('clientId')->name('mapa-red.api.clientes.velocidad.medir');
    // Item #1235 — potencia por cliente y de la caja de servicio.
    Route::get('/service-box/{layerId}/potencia', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'show'])->name('mapa-red.api.service-box.potencia');
    // Item #3059 — estado del halo de potencia por caja, en lote (?ids=1,2,3).
    Route::get('/service-box/potencia-halo', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'halo'])->name('mapa-red.api.service-box.potencia-halo');
    // Item #2809 (F1b de #2806) — potencia esperada vs real de la caja (PotenciaCajaCalculoService); mismo grupo y permiso que la ruta de arriba.
    Route::get('/service-box/{layerId}/potencia-calculo', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'calculo'])->whereNumber('layerId')->name('mapa-red.api.service-box.potencia-calculo');
    // Item #2874 (F2 de #2861) — historial trimestral de potencia de la caja; mismo grupo y permiso (ver cajas).
    Route::get('/service-box/{layerId}/potencia-historial-trimestral', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'historialTrimestral'])->whereNumber('layerId')->name('mapa-red.api.service-box.potencia-historial-trimestral');
    // Item #3074 — serie mensual de las capturas guardadas; mismo grupo que la trimestral.
    Route::get('/service-box/{layerId}/potencia-historial-mensual', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'historialMensual'])->whereNumber('layerId')->name('mapa-red.api.service-box.potencia-historial-mensual');
    // #3025 (fase 3 de #3019) — «Guardar antes/después»: lectura en cola + captura. Permiso propio (route_permission, #3024).
    Route::get('/cajas/{layerId}/ordenes', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'ordenes'])->whereNumber('layerId')->name('mapa-red.api.cajas.ordenes'); // #3071
    Route::get('/cajas/{layerId}/ordenes-fotos', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'fotosOrdenes'])->whereNumber('layerId')->name('mapa-red.api.cajas.ordenes-fotos'); // #3256
    // #3231/#3232 — comentarios del historial: comenta quien puede editar esa caja; cada quien cambia solo los suyos.
    Route::post('/cajas/{layerId}/comentarios', [\App\Modules\Addons\MapaRed\Controllers\CajaComentarioController::class, 'store'])->whereNumber(['layerId'])->middleware('mapa_red.escribe:caja-comentarios')->name('mapa-red.api.cajas.comentarios.crear');
    Route::put('/cajas/{layerId}/comentarios/{id}', [\App\Modules\Addons\MapaRed\Controllers\CajaComentarioController::class, 'update'])->whereNumber(['layerId', 'id'])->middleware('mapa_red.escribe:caja-comentarios')->name('mapa-red.api.cajas.comentarios.editar');
    Route::delete('/cajas/{layerId}/comentarios/{id}', [\App\Modules\Addons\MapaRed\Controllers\CajaComentarioController::class, 'destroy'])->whereNumber(['layerId', 'id'])->middleware('mapa_red.escribe:caja-comentarios')->name('mapa-red.api.cajas.comentarios.quitar');
    Route::post('/cajas/{layerId}/potencia/capturas', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'capturar'])->whereNumber('layerId')->name('mapa-red.api.cajas.potencia.capturas.crear');
    Route::get('/cajas/{layerId}/potencia/capturas', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'capturas'])->whereNumber('layerId')->name('mapa-red.api.cajas.potencia.capturas');
    Route::get('/cajas/{layerId}/potencia/capturas/estado/{token}', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'estadoCaptura'])->whereNumber('layerId')->name('mapa-red.api.cajas.potencia.capturas.estado');
    // #3026 — comparativa antes/después por cliente; mismo grupo y permiso de lectura que potencia-calculo.
    Route::get('/service-box/{layerId}/potencia-comparativa', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'comparativa'])->whereNumber('layerId')->name('mapa-red.api.service-box.potencia-comparativa');
    Route::put('/service-box/puertos/{portId}/potencia-inicial', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'corregirInicial'])->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.service-box.potencia-inicial');

    // MR-20 (item #956) — semáforo de ocupación de puertos por NAP (D16).
    Route::get('/naps/ocupacion-lote', [NapOcupacionController::class, 'lote'])->name('mapa-red.api.naps.ocupacion-lote');
    Route::get('/cajas/trazabilidad-lote', [\App\Modules\Addons\MapaRed\Controllers\TrazabilidadCajasController::class, 'lote'])->name('mapa-red.api.cajas.trazabilidad-lote');

    // MR-18 (item #954) — presupuesto óptico automático desde el trazo.
    Route::get('/enlaces-servicio/{id}/presupuesto-optico', [EnlacesServicioController::class, 'presupuestoOptico'])->name('mapa-red.api.enlaces-servicio.presupuesto-optico');

    // MR-16 Fase 1 (item #9990468) — trazo cliente→OLT listo para dibujar en el mapa.
    Route::get('/enlaces-servicio/{id}/trazo', [EnlacesServicioController::class, 'trazo'])->name('mapa-red.api.enlaces-servicio.trazo');

    // Item #1237 — lámpara: recorrido de la fibra de un cliente (diagrama) hasta la OLT, solo lectura.
    Route::get('/lampara/cliente/{clientId}', [\App\Modules\Addons\MapaRed\Controllers\LamparaController::class, 'cliente'])->whereNumber('clientId')->name('mapa-red.api.lampara.cliente');
    // Item #1447 (M4 F1b) — resumen del puerto PON (solo lectura; mismo permiso mapa_red_view vía /mapa-red/**).
    Route::get('/puertos-pon/{id}', [\App\Modules\Addons\MapaRed\Controllers\PuertoPonController::class, 'show'])->whereNumber('id')->name('mapa-red.api.puertos-pon.show');
    // Item #1367 — lámpara por puerto OLT: abanico aguas abajo (solo lectura).
    Route::get('/puertos/{puertoId}/lampara', [\App\Modules\Addons\MapaRed\Controllers\LamparaController::class, 'puerto'])->whereNumber('puertoId')->name('mapa-red.api.puertos.lampara');

    // Item #1947 — ruta encendida completa (arriba hasta la OLT, abajo hasta la última caja), solo lectura.
    Route::get('/rutas-encendidas/puerto/{puertoId}', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'puerto'])->whereNumber('puertoId')->name('mapa-red.api.rutas-encendidas.puerto');
    Route::get('/rutas-encendidas/caja/{layerId}', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'caja'])->whereNumber('layerId')->name('mapa-red.api.rutas-encendidas.caja');
    // #2176 — sentido de la luz en las uniones de la caja (vista «Banderas»), solo lectura.
    Route::get('/rutas-encendidas/caja/{layerId}/pasos', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'pasos'])->whereNumber('layerId')->name('mapa-red.api.rutas-encendidas.caja-pasos');
    Route::get('/rutas-encendidas/hilo/{hiloId}', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'hilo'])->whereNumber('hiloId')->name('mapa-red.api.rutas-encendidas.hilo');
    Route::get('/rutas-encendidas/hilos/{ids}', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'hilos'])->where('ids', '[0-9]{1,10}(,[0-9]{1,10}){0,143}')->name('mapa-red.api.rutas-encendidas.hilos');
    Route::get('/rutas-encendidas/zona/{ref}', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'zona'])->where('ref', '[A-Za-z0-9]{1,20}')->name('mapa-red.api.rutas-encendidas.zona');

    // #2186 — clientes sin ubicación de una ruta encendida (lista y CSV). Permiso propio: lleva nombres de clientes.
    Route::get('/rutas-sin-ubicacion/{tipo}/{ref}', [\App\Modules\Addons\MapaRed\Controllers\RutaEncendidaController::class, 'sinUbicacion'])
        ->where(['tipo' => 'puerto|caja|hilo|hilos|zona', 'ref' => '[A-Za-z0-9,]{1,1600}'])
        ->middleware('permission:mapa_red.clientes_sin_ubicacion.ver')->name('mapa-red.api.rutas-sin-ubicacion');

    // Item #1624 (luz F1) — ruta iluminada desde un puerto PON, como árbol ordenado (solo lectura).
    Route::get('/ruta-luz/puerto/{portId}', [\App\Modules\Addons\MapaRed\Controllers\RutaLuzController::class, 'puerto'])->whereNumber('portId')->name('mapa-red.api.ruta-luz.puerto');
    Route::get('/ruta-luz/caja/{layerId}', [\App\Modules\Addons\MapaRed\Controllers\RutaLuzController::class, 'caja'])->whereNumber('layerId')->name('mapa-red.api.ruta-luz.caja');
    // Item #1653 — rama de luz desde el cliente (solo lectura).
    Route::get('/ruta-luz/cliente/{clientId}', [\App\Modules\Addons\MapaRed\Controllers\RutaLuzController::class, 'cliente'])->whereNumber('clientId')->name('mapa-red.api.ruta-luz.cliente');

    // Item #1629 (cajas F-B) — ficha de caja de solo lectura: tipo, nivel inferido, splitters, hilos.
    Route::get('/cajas/{layerId}/ficha', [\App\Modules\Addons\MapaRed\Controllers\FichaCajaController::class, 'show'])->whereNumber('layerId')->name('mapa-red.api.cajas.ficha');

    // Item #1649 — resolver código QR de caja (solo lectura).
    Route::get('/cajas/qr/{codigo}', [\App\Modules\Addons\MapaRed\Controllers\CajaQrController::class, 'resolver'])->name('mapa-red.api.cajas.qr');

    // Item #1651 — esperada vs medida (ONU) por puerto de cliente de la caja (solo lectura).
    Route::get('/luz/esperada-vs-real/caja/{layerId}', [\App\Modules\Addons\MapaRed\Controllers\FichaCajaController::class, 'esperadaVsReal'])->whereNumber('layerId')->name('mapa-red.api.luz.esperada-vs-real.caja');

    // Item #1655 — última auditoría guardada de la cadena de luz por PON (solo lectura; no recalcula).
    Route::get('/luz/cadena-auditoria', [\App\Modules\Addons\MapaRed\Controllers\CadenaLuzAuditoriaController::class, 'show'])->name('mapa-red.api.luz.cadena-auditoria');
    // #2667 — «Correr auditoría ahora» desde la pantalla: en segundo plano y solo lectura del mapa (mismo permiso de ver el mapa).
    Route::post('/luz/cadena-auditoria/correr', [\App\Modules\Addons\MapaRed\Controllers\CadenaLuzAuditoriaController::class, 'correr'])->name('mapa-red.api.luz.cadena-auditoria.correr');

    // Item #1656 (luz F7) — mediciones de potencia del técnico por caja/puerto (lectura = ver mapa; alta = escritura de contenido).
    Route::get('/cajas/{layerId}/mediciones', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'index'])->whereNumber('layerId')->name('mapa-red.api.cajas.mediciones');
    // #1660: el alta y la corrección piden el permiso PROPIO de mediciones (no el candado de editar el mapa); lo revisa el
    // controlador (PermisoMedicion) y config/route_permission.php deja entrar a quien solo tiene ese permiso.
    Route::post('/cajas/{layerId}/mediciones', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'store'])->whereNumber('layerId')->name('mapa-red.api.cajas.mediciones.store');
    Route::put('/mediciones/{id}', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'update'])->whereNumber('id')->name('mapa-red.api.mediciones.update');
    Route::post('/mediciones/{id}/dudosa', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'dudosa'])->whereNumber('id')->name('mapa-red.api.mediciones.dudosa');
    // #1661: panel del supervisor (todas las cajas); lo revisa el controlador (PermisoMedicion::puedeMarcar).
    Route::get('/mediciones/revision', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'revision'])->name('mapa-red.api.mediciones.revision');
    // #1660: por QR solo viaja el código de la caja; ficha y alta con sesión y el permiso de mediciones.
    Route::get('/qr/{codigo}/ficha', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'qrFicha'])->name('mapa-red.api.qr.ficha');
    Route::post('/qr/{codigo}/mediciones', [\App\Modules\Addons\MapaRed\Controllers\MedicionesPotenciaController::class, 'qrStore'])->name('mapa-red.api.qr.mediciones');

    // MR-17 Fase 3a (item #9990593) — "¿quién depende de esto?": fan-out + impacto en MRR.
    Route::get('/impacto', [ImpactoController::class, 'index'])->name('mapa-red.api.impacto');

    // MR-25 (item #961) — importador con previsualización, mapeo de tipo y duplicados.
    Route::post('/import/kml/preview', [ImportadorController::class, 'previsualizarKml'])->name('mapa-red.api.import.kml.preview');
    Route::post('/import/kml/commit', [ImportadorController::class, 'confirmarKml'])->middleware('mapa_red.escribe:kmz')->name('mapa-red.api.import.kml.commit');

    // MR-25 Fase 3a (item #9990443) — mismo contrato preview/commit, parser GeoJSON.
    Route::post('/import/geojson/preview', [ImportadorController::class, 'previsualizarGeoJson'])->name('mapa-red.api.import.geojson.preview');
    Route::post('/import/geojson/commit', [ImportadorController::class, 'confirmarGeoJson'])->middleware('mapa_red.escribe:kmz')->name('mapa-red.api.import.geojson.commit');

    // MR-25 Fase 3b (item #9990444) — mismo contrato preview/commit, parser CSV con
    // auto-detección de columnas (lat/lng/nombre/tipo).
    Route::post('/import/csv/preview', [ImportadorController::class, 'previsualizarCsv'])->name('mapa-red.api.import.csv.preview');
    Route::post('/import/csv/commit', [ImportadorController::class, 'confirmarCsv'])->middleware('mapa_red.escribe:kmz')->name('mapa-red.api.import.csv.commit');

    // MR-26 Fase 1 (item #9990522) — motor de cobertura: capa GeoJSON de círculos en vivo.
    Route::get('/cobertura/capa', [CoberturaController::class, 'capa'])->name('mapa-red.api.cobertura.capa');
    // #2682 — «Cobertura Wi-Fi»: ubicación de cada cliente con ONU (solo lectura).
    Route::get('/cobertura/wifi', [CoberturaController::class, 'wifi'])->name('mapa-red.api.cobertura.wifi');

    // #3196 — capa «Municipios» (límites del INEGI, solo lectura).
    Route::get('/limites/municipios', [\App\Modules\Addons\MapaRed\Controllers\LimitesMunicipioController::class, 'index'])->name('mapa-red.api.limites.municipios');

    // MR-26 Fase 2 (item #9990577) — ¿hay cobertura vendible en este punto?
    Route::get('/cobertura/consultar', [CoberturaController::class, 'consultar'])->name('mapa-red.api.cobertura.consultar');

    // MR-12 Fase A (item #9990501) — panel de unión de hilos: disponibles/existentes/store/destroy.
    Route::get('/empalmes/disponibles', [EmpalmesController::class, 'disponibles'])->name('mapa-red.api.empalmes.disponibles');
    Route::get('/empalmes/existentes', [EmpalmesController::class, 'existentes'])->name('mapa-red.api.empalmes.existentes');
    Route::post('/empalmes', [EmpalmesController::class, 'store'])->middleware('mapa_red.escribe:empalmes')->name('mapa-red.api.empalmes.store');
    Route::delete('/empalmes/{id}', [EmpalmesController::class, 'destroy'])->middleware('mapa_red.escribe:empalmes')->name('mapa-red.api.empalmes.destroy');

    // MR-19 Fase 1 (item #9990565) — carta de empalme (JSON agrupado por bandeja).
    Route::get('/empalmes/carta', [EmpalmesController::class, 'carta'])->name('mapa-red.api.empalmes.carta');

    // MR-24d bis (item #9990546) — alta rápida de NAP (zona+nombre+snap automáticos).
    Route::post('/elementos/nap', [NapAltaRapidaController::class, 'store'])->middleware('mapa_red.escribe:nap-alta')->name('mapa-red.api.elementos.nap');

    // MR-24e Fase 1b (item #9990558) — catálogo mínimo de tipos de splitter para el <q-select>.
    Route::get('/catalogos/tipo-splitter', [CatalogosController::class, 'tipoSplitter'])->name('mapa-red.api.catalogos.tipo-splitter');

    // MR-24e Fase 3b (item #9990582) — catálogo mínimo de tipos de cable para el <q-select>.
    Route::get('/catalogos/tipo-cable', [CatalogosController::class, 'tipoCable'])->name('mapa-red.api.catalogos.tipo-cable');

    // #3069 — colores por tamaño de cable (línea fija de la ruta encendida). Leer = ver el mapa; cambiar = catálogos.
    Route::get('/catalogos/colores-tamano', [CatalogosController::class, 'coloresTamano'])->name('mapa-red.api.catalogos.colores-tamano');
    Route::post('/catalogos/colores-tamano', [CatalogosController::class, 'storeColorTamano'])->name('mapa-red.api.catalogos.colores-tamano.store');
    Route::put('/catalogos/colores-tamano/{id}', [CatalogosController::class, 'updateColorTamano'])->whereNumber('id')->name('mapa-red.api.catalogos.colores-tamano.update');
    Route::delete('/catalogos/colores-tamano/{id}', [CatalogosController::class, 'destroyColorTamano'])->whereNumber('id')->name('mapa-red.api.catalogos.colores-tamano.destroy');

    // MR-08 Fase 2a (item #9990536) — CRUD de catálogos: cables y conectores.
    Route::get('/catalogos/cables', [CatalogosController::class, 'cables'])->name('mapa-red.api.catalogos.cables');
    Route::post('/catalogos/cables', [CatalogosController::class, 'storeCable'])->name('mapa-red.api.catalogos.cables.store');
    Route::put('/catalogos/cables/{id}', [CatalogosController::class, 'updateCable'])->name('mapa-red.api.catalogos.cables.update');
    Route::delete('/catalogos/cables/{id}', [CatalogosController::class, 'destroyCable'])->name('mapa-red.api.catalogos.cables.destroy');
    Route::get('/catalogos/conectores', [CatalogosController::class, 'conectores'])->name('mapa-red.api.catalogos.conectores');
    Route::post('/catalogos/conectores', [CatalogosController::class, 'storeConector'])->name('mapa-red.api.catalogos.conectores.store');
    Route::put('/catalogos/conectores/{id}', [CatalogosController::class, 'updateConector'])->name('mapa-red.api.catalogos.conectores.update');
    Route::delete('/catalogos/conectores/{id}', [CatalogosController::class, 'destroyConector'])->name('mapa-red.api.catalogos.conectores.destroy');

    // MR-08 Fase 2b (item #9990538) — CRUD de catálogos: cajas y splitters.
    Route::get('/catalogos/cajas', [CatalogosController::class, 'cajas'])->name('mapa-red.api.catalogos.cajas');
    Route::post('/catalogos/cajas', [CatalogosController::class, 'storeCaja'])->name('mapa-red.api.catalogos.cajas.store');
    Route::put('/catalogos/cajas/{id}', [CatalogosController::class, 'updateCaja'])->name('mapa-red.api.catalogos.cajas.update');
    Route::delete('/catalogos/cajas/{id}', [CatalogosController::class, 'destroyCaja'])->name('mapa-red.api.catalogos.cajas.destroy');
    Route::get('/catalogos/splitters', [CatalogosController::class, 'splitters'])->name('mapa-red.api.catalogos.splitters');
    Route::post('/catalogos/splitters', [CatalogosController::class, 'storeSplitter'])->name('mapa-red.api.catalogos.splitters.store');
    Route::put('/catalogos/splitters/{id}', [CatalogosController::class, 'updateSplitter'])->name('mapa-red.api.catalogos.splitters.update');
    Route::delete('/catalogos/splitters/{id}', [CatalogosController::class, 'destroySplitter'])->name('mapa-red.api.catalogos.splitters.destroy');

    // #1399 (M-S3) — catálogo de equipos (marcas, modelos, plantilla de puertos) y alta desde catálogo.
    Route::get('/equipos-catalogo', [EquiposCatalogoController::class, 'index'])->name('mapa-red.api.equipos-catalogo');
    Route::get('/equipos-catalogo/modelos/{id}', [EquiposCatalogoController::class, 'showModelo'])->name('mapa-red.api.equipos-catalogo.modelo');
    Route::post('/equipos-catalogo/marcas', [EquiposCatalogoController::class, 'storeMarca'])->name('mapa-red.api.equipos-catalogo.marcas.store');
    Route::put('/equipos-catalogo/marcas/{id}', [EquiposCatalogoController::class, 'updateMarca'])->name('mapa-red.api.equipos-catalogo.marcas.update');
    Route::post('/equipos-catalogo/modelos', [EquiposCatalogoController::class, 'storeModelo'])->name('mapa-red.api.equipos-catalogo.modelos.store');
    Route::put('/equipos-catalogo/modelos/{id}', [EquiposCatalogoController::class, 'updateModelo'])->name('mapa-red.api.equipos-catalogo.modelos.update');
    Route::post('/equipos-catalogo/modelos/{id}/imagen', [EquiposCatalogoController::class, 'subirImagen'])->name('mapa-red.api.equipos-catalogo.modelos.imagen');
    Route::get('/racks/{id}/hueco', [EquiposCatalogoController::class, 'hueco'])->name('mapa-red.api.racks.hueco');
    Route::post('/racks/{id}/equipos-catalogo', [EquiposCatalogoController::class, 'agregarEquipo'])->middleware('mapa_red.escribe:equipos')->name('mapa-red.api.racks.equipos-catalogo');

    // MR-24e Fase 2 (item #9990548) — alta rápida de cable/troncal (zona+nombre+snap automáticos).
    Route::post('/elementos/cable', [CableAltaRapidaController::class, 'store'])->middleware('mapa_red.escribe:ruta-alta')->name('mapa-red.api.elementos.cable');

    // MR-22 — Drop (acometida NAP->cliente): alta rápida, mismo patrón que cable/nap.
    Route::post('/elementos/drop', [DropAltaRapidaController::class, 'store'])->middleware('mapa_red.escribe:ruta-alta')->name('mapa-red.api.elementos.drop');

    // #2431 — comparativo de fibra habilitada vs usada por drop (solo lectura).
    Route::get('/drops/fibra-comparativo', [DropFibraComparativoController::class, 'index'])->name('mapa-red.api.drops.fibra-comparativo');

    // #3149 — folio de etiqueta del drop en la caja y reporte de drops sin cliente (permiso del folio en el controlador).
    Route::get('/cajas/{layerId}/drops', [\App\Modules\Addons\MapaRed\Controllers\DropsCajaController::class, 'index'])->whereNumber('layerId')->name('mapa-red.api.cajas.drops');
    Route::put('/drops/{dropId}/folio', [\App\Modules\Addons\MapaRed\Controllers\DropsCajaController::class, 'folio'])->whereNumber('dropId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.drops.folio');
    Route::get('/drops/sin-cliente', [\App\Modules\Addons\MapaRed\Controllers\DropsCajaController::class, 'sinCliente'])->name('mapa-red.api.drops.sin-cliente');

    // #2439 — «Ducto y túnel» de la barra nueva: polilínea en mapared_layers (sin tabla nueva).
    Route::post('/elementos/ducto-tunel', [DuctoTunelAltaRapidaController::class, 'store'])->middleware('mapa_red.escribe:ruta-alta')->name('mapa-red.api.elementos.ducto-tunel');

    // #2057 — buscador único del árbol (nodos, equipos, carpetas y, con su permiso, clientes).
    Route::get('/buscar', [BusquedaController::class, 'buscar'])->name('mapa-red.api.buscar');

    // MR-26 Fase 3 (item #9990524) — sectores inalámbricos: CRUD + import CSV/GeoJSON.
    Route::get('/sectores', [SectoresController::class, 'index'])->name('mapa-red.api.sectores.index');
    Route::post('/sectores', [SectoresController::class, 'store'])->middleware('mapa_red.escribe:sectores')->name('mapa-red.api.sectores.store');
    Route::put('/sectores/{id}', [SectoresController::class, 'update'])->middleware('mapa_red.escribe:sectores')->name('mapa-red.api.sectores.update');
    Route::delete('/sectores/{id}', [SectoresController::class, 'destroy'])->middleware('mapa_red.escribe:sectores')->name('mapa-red.api.sectores.destroy');
    Route::post('/sectores/import/csv/preview', [SectoresController::class, 'previsualizarCsv'])->name('mapa-red.api.sectores.import.csv.preview');
    Route::post('/sectores/import/geojson/preview', [SectoresController::class, 'previsualizarGeoJson'])->name('mapa-red.api.sectores.import.geojson.preview');
    Route::post('/sectores/import/commit', [SectoresController::class, 'confirmar'])->middleware('mapa_red.escribe:sectores')->name('mapa-red.api.sectores.import.commit');

    // MR-22 Fase 2c-2 (item #9990540) — cobertura DECLARADA/manual (distinta de MR-26/cobertura
    // vendible calculada). Lectura por mapa_red_view (URL), escritura ADEMÁS por
    // mapared.cobertura_declarada.manage (verificado inline en el controller).
    Route::get('/cobertura-declarada', [CoberturaDeclaradaController::class, 'index'])->name('mapa-red.api.cobertura-declarada.index');
    Route::get('/cobertura-declarada/{id}', [CoberturaDeclaradaController::class, 'show'])->name('mapa-red.api.cobertura-declarada.show');
    Route::post('/cobertura-declarada/unir', [CoberturaDeclaradaController::class, 'unir'])->name('mapa-red.api.cobertura-declarada.unir'); // #2529
    Route::post('/cobertura-declarada', [CoberturaDeclaradaController::class, 'store'])->name('mapa-red.api.cobertura-declarada.store');
    Route::put('/cobertura-declarada/{id}', [CoberturaDeclaradaController::class, 'update'])->name('mapa-red.api.cobertura-declarada.update');
    Route::delete('/cobertura-declarada/{id}', [CoberturaDeclaradaController::class, 'destroy'])->name('mapa-red.api.cobertura-declarada.destroy');
    // #3098 (#3122) — municipio de las regiones-zona (mapared_layers, dialog=region), siempre por id.
    // Escritura: mapa_red.escribe:elemento-edit y, en el controller, maps_region_edit.
    Route::get('/regiones-zona', [\App\Modules\Addons\MapaRed\Controllers\MunicipioZonaController::class, 'index'])->name('mapa-red.api.regiones-zona.index');
    // #3101 — bitácora de la vista abierta (no toca el mapa: basta con poder verlo).
    Route::post('/vista-registro', [\App\Modules\Addons\MapaRed\Controllers\VistaRegistroController::class, 'store'])->middleware('throttle:60,1')->name('mapa-red.api.vista-registro');
    // #3100 — lectura: elementos dentro de las zonas elegidas.
    Route::get('/regiones-zona/elementos', [\App\Modules\Addons\MapaRed\Controllers\MunicipioZonaController::class, 'elementos'])->name('mapa-red.api.regiones-zona.elementos');
    Route::get('/regiones-zona/municipios', [\App\Modules\Addons\MapaRed\Controllers\MunicipioZonaController::class, 'municipios'])->name('mapa-red.api.regiones-zona.municipios');
    Route::put('/regiones-zona/{id}/municipio', [\App\Modules\Addons\MapaRed\Controllers\MunicipioZonaController::class, 'update'])->whereNumber('id')->middleware('mapa_red.escribe:elemento-edit')->name('mapa-red.api.regiones-zona.municipio');
    // #3251 — puerto PON de la región-zona, por id (captura manual). Mismos gates que el municipio.
    Route::get('/regiones-zona/puertos-pon', [\App\Modules\Addons\MapaRed\Controllers\RegionPuertoPonController::class, 'puertos'])->name('mapa-red.api.regiones-zona.puertos-pon');
    Route::get('/regiones-zona/{id}/puerto-pon', [\App\Modules\Addons\MapaRed\Controllers\RegionPuertoPonController::class, 'show'])->whereNumber('id')->name('mapa-red.api.regiones-zona.puerto-pon');
    Route::put('/regiones-zona/{id}/puerto-pon', [\App\Modules\Addons\MapaRed\Controllers\RegionPuertoPonController::class, 'update'])->whereNumber('id')->middleware('mapa_red.escribe:elemento-edit')->name('mapa-red.api.regiones-zona.puerto-pon.ligar');

    // MR-23 fase 4a (item #9990518) — enlace trazado entre dos nodos del mapa (gate fino
    // mapa_red_trazar dentro del controller).
    Route::post('/enlaces', [EnlacesController::class, 'store'])->name('mapa-red.api.enlaces.store');
    // MR-23 fase 4c (item #9990455) — fotos de nodos/enlaces (tabla polimórfica mapared_fotos).
    Route::get('/fotos/{id}/archivo', [FotosController::class, 'archivo'])->whereNumber('id')->name('mapa-red.api.fotos.archivo');
    Route::get('/fotos/{tipo}/{id}', [FotosController::class, 'index'])->name('mapa-red.api.fotos.index');
    Route::post('/fotos/{tipo}/{id}', [FotosController::class, 'store'])->name('mapa-red.api.fotos.store');
    Route::delete('/fotos/{id}', [FotosController::class, 'destroy'])->name('mapa-red.api.fotos.destroy');

    // Item #2360 — pestaña «Evidencias» (ver = mapa_red_view; escribir = mapa_red.escribe).
    Route::get('/evidencias/{evidencia}/archivo', [\App\Modules\Addons\MapaRed\Controllers\EvidenciasController::class, 'archivo'])->whereNumber('evidencia')->name('mapa-red.api.evidencias.archivo');
    // #3073 — lecturas «antes/después» de la caja como tarjetas de Evidencias.
    Route::get('/evidencias/caja_servicio/{layerId}/lecturas', [\App\Modules\Addons\MapaRed\Controllers\PotenciaCajaController::class, 'tarjetasEvidencias'])->whereNumber('layerId')->name('mapa-red.api.evidencias.lecturas');
    Route::get('/evidencias/{tipo}/{id}', [\App\Modules\Addons\MapaRed\Controllers\EvidenciasController::class, 'index'])->whereNumber('id')->name('mapa-red.api.evidencias.index');
    Route::post('/evidencias/{tipo}/{id}', [\App\Modules\Addons\MapaRed\Controllers\EvidenciasController::class, 'store'])->whereNumber('id')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.evidencias.store');
    Route::put('/evidencias/{evidencia}', [\App\Modules\Addons\MapaRed\Controllers\EvidenciasController::class, 'update'])->whereNumber('evidencia')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.evidencias.update');
    Route::delete('/evidencias/{evidencia}', [\App\Modules\Addons\MapaRed\Controllers\EvidenciasController::class, 'destroy'])->whereNumber('evidencia')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.evidencias.destroy');
    // #1402 (M-S6) — Material del site: cálculo, precios, ajustes y exportaciones.
    Route::get('/layers/{site}/material', [MaterialSiteController::class, 'show'])->whereNumber('site')->name('mapa-red.api.layers.material');
    Route::put('/layers/{site}/material', [MaterialSiteController::class, 'update'])->whereNumber('site')->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.layers.material.update');
    Route::get('/layers/{site}/material/excel', [MaterialSiteController::class, 'excel'])->whereNumber('site')->name('mapa-red.api.layers.material.excel');
    Route::get('/layers/{site}/material/pdf', [MaterialSiteController::class, 'pdf'])->whereNumber('site')->name('mapa-red.api.layers.material.pdf');
    // #1674 (S8 de #1666) — «Reconfigurar disposición» (solo redibujar): vista previa por equipo y por site (no escriben),
    // aplicar solo los ids confirmados y deshacer un respaldo. La lógica vive en ReconfigurarDisposicionService (S2).
    Route::get('/devices/{id}/reconfigurar-disposicion', [ReconfigurarDisposicionController::class, 'equipo'])->whereNumber('id')->name('mapa-red.api.disposicion-reconfigurar.equipo');
    Route::get('/layers/{site}/reconfigurar-disposicion', [ReconfigurarDisposicionController::class, 'site'])->whereNumber('site')->name('mapa-red.api.disposicion-reconfigurar.site');
    Route::post('/reconfigurar-disposicion/aplicar', [ReconfigurarDisposicionController::class, 'aplicar'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.disposicion-reconfigurar.aplicar');
    Route::post('/reconfigurar-disposicion/deshacer', [ReconfigurarDisposicionController::class, 'deshacer'])->middleware('mapa_red.escribe:contenido-site')->name('mapa-red.api.disposicion-reconfigurar.deshacer');

    // #1696 (Caja de servicio · S1) — modelo de vista y una escritura por acción. El permiso de cada acción está en
    // Support\PermisoCaja y en config/route_permission.php (mapa_red.caja.*); el candado de escritura es el de siempre.
    // #2332 — distrito, zona y número de la caja de clientes; al guardar genera/liga los puertos de nomenclatura.
    Route::get('/cajas/{layerId}/nomenclatura', [\App\Modules\Addons\MapaRed\Controllers\NomenclaturaCajaController::class, 'show'])->whereNumber('layerId')->name('mapa-red.api.cajas.nomenclatura');
    Route::put('/cajas/{layerId}/nomenclatura', [\App\Modules\Addons\MapaRed\Controllers\NomenclaturaCajaController::class, 'update'])->whereNumber('layerId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.cajas.nomenclatura.guardar');
    Route::get('/cajas/{layerId}/modelo', [\App\Modules\Addons\MapaRed\Controllers\CajaServicioController::class, 'modelo'])->whereNumber('layerId')->name('mapa-red.api.cajas.modelo');
    Route::get('/cajas/{layerId}/troncales-cercanas', [\App\Modules\Addons\MapaRed\Controllers\CajaServicioController::class, 'troncalesCercanas'])->whereNumber('layerId')->name('mapa-red.api.cajas.troncales-cercanas');
    Route::post('/cajas/{layerId}/acciones/{accion}', [\App\Modules\Addons\MapaRed\Controllers\CajaServicioController::class, 'accion'])->whereNumber('layerId')
        ->where('accion', implode('|', array_keys(\App\Modules\Addons\MapaRed\Support\PermisoCaja::ACCIONES)))
        ->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.cajas.accion');

    // #2013 (tramo c de #2010) — Caja de servicio: empalmes con pérdida, charolas, splitters, corte con distancia y lectura completa.
    // Permisos por acción en el controlador (PermisoCaja); escritura bajo el candado `caja-servicio`; todo en transacción con historial.
    Route::get('/cajas/{layerId}/completa', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'completa'])->whereNumber('layerId')->name('mapa-red.api.cajas.completa');
    // #2455 — «Ir al otro extremo»: cajas vecinas de cada entrada sobre su cable (solo lectura, detrás de MAPARED_CAJA_IR_OTRO_EXTREMO).
    Route::get('/cajas/{layerId}/otros-extremos', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'otrosExtremos'])->whereNumber('layerId')->name('mapa-red.api.cajas.otros-extremos');
    Route::get('/cajas/{layerId}/sugerir-libre', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'sugerir'])->whereNumber('layerId')->name('mapa-red.api.cajas.sugerir-libre');
    Route::middleware('mapa_red.escribe:caja-servicio')->group(function () {
        Route::post('/cajas/{layerId}/empalmes', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'crear'])->whereNumber('layerId')->name('mapa-red.api.cajas.empalmes.crear');
        Route::post('/cajas/{layerId}/empalmes/buffer', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'emparejarBuffer'])->whereNumber('layerId')->name('mapa-red.api.cajas.empalmes.buffer');
        Route::put('/cajas/{layerId}/empalmes/{id}', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'editar'])->whereNumber(['layerId', 'id'])->name('mapa-red.api.cajas.empalmes.editar');
        Route::delete('/cajas/{layerId}/empalmes/{id}', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'borrar'])->whereNumber(['layerId', 'id'])->name('mapa-red.api.cajas.empalmes.borrar');
        Route::post('/cajas/{layerId}/charolas', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'charola'])->whereNumber('layerId')->name('mapa-red.api.cajas.charolas.crear');
        Route::post('/cajas/{layerId}/splitters', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'splitter'])->whereNumber('layerId')->name('mapa-red.api.cajas.splitters.crear');
        Route::post('/cajas/{layerId}/cortes', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'corte'])->whereNumber('layerId')->name('mapa-red.api.cajas.cortes.marcar');
        Route::post('/cajas/{layerId}/cables', [\App\Modules\Addons\MapaRed\Controllers\CajaEmpalmesController::class, 'cable'])->whereNumber('layerId')->name('mapa-red.api.cajas.cables.agregar');
    });

    // #1702 (Caja de servicio · S7) — pestaña «Zona y clientes» y «Ver caja» desde la ficha del cliente. Los agrega la guardia al
    // integrar (S7 no tocaba routes.php para no chocar con S1). Permiso por acción revisado en el controlador (PermisoCaja::puede).
    Route::get('/cajas/{layerId}/zona', [\App\Modules\Addons\MapaRed\Controllers\ZonaCajaController::class, 'show'])->whereNumber('layerId')->name('mapa-red.api.cajas.zona');
    Route::post('/cajas/{layerId}/zona/encender', [\App\Modules\Addons\MapaRed\Controllers\ZonaCajaController::class, 'encender'])->whereNumber('layerId')
        ->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.cajas.zona.encender');
    Route::get('/clientes/{clienteId}/cajas', [\App\Modules\Addons\MapaRed\Controllers\ZonaCajaController::class, 'deCliente'])->whereNumber('clienteId')->name('mapa-red.api.clientes.cajas');

    // #1706 (Caja de servicio · S10) — presupuesto óptico: lectura por caja y capturas (PON, organizador, excepción de puerto, troncal,
    // declarada). Permisos en config/route_permission.php (mapa_red.caja.presupuesto.* / declarada.crear).
    Route::get('/cajas/{layerId}/presupuesto', [\App\Modules\Addons\MapaRed\Controllers\PresupuestoCajaController::class, 'show'])->whereNumber('layerId')->name('mapa-red.api.cajas.presupuesto');
    Route::post('/cajas/{layerId}/presupuesto/declarada', [\App\Modules\Addons\MapaRed\Controllers\PresupuestoCajaController::class, 'declarar'])->whereNumber('layerId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.cajas.presupuesto.declarada');
    Route::put('/presupuesto/puertos-pon/{portId}', [\App\Modules\Addons\MapaRed\Controllers\PresupuestoCajaController::class, 'puertoPon'])->whereNumber('portId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.presupuesto.puerto-pon');
    Route::put('/presupuesto/organizadores/{deviceId}', [\App\Modules\Addons\MapaRed\Controllers\PresupuestoCajaController::class, 'organizador'])->whereNumber('deviceId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.presupuesto.organizador');
    Route::put('/presupuesto/puertos/{portId}/excepcion', [\App\Modules\Addons\MapaRed\Controllers\PresupuestoCajaController::class, 'excepcionPuerto'])->whereNumber('portId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.presupuesto.excepcion');
    Route::put('/presupuesto/troncales/{cableId}', [\App\Modules\Addons\MapaRed\Controllers\PresupuestoCajaController::class, 'troncal'])->whereNumber('cableId')->middleware('mapa_red.escribe:caja-servicio')->name('mapa-red.api.presupuesto.troncal');
});

// #1703 (S8 de #1695) — cortes de hilo marcados en las cajas, para el tramo roto del mapa (solo lectura, una petición).
Route::middleware(['web', 'auth', 'check_route_permission'])->prefix('mapa-red/api')->group(function () {
    Route::get('/cortes', [\App\Modules\Addons\MapaRed\Controllers\CortesMapaController::class, 'index'])->name('mapa-red.api.cortes');
});

// ── #1976 — entradas con varios cables (tabla puente). Bloque propio para que el merge con #1975 sea trivial.
// Contrato: docs/mapared/contrato-entradas-cables.md. Mismos permisos que `entradas-site`.
Route::middleware(['web', 'auth', 'check_route_permission'])->prefix('mapa-red/api')->group(function () {
    $c = \App\Modules\Addons\MapaRed\Controllers\EntradasCablesController::class;
    Route::get('/layers/{site}/entradas-cables', [$c, 'index'])->whereNumber('site');
    Route::get('/layers/{site}/entradas-site/{entrada}/cables/{cable}/desconexion', [$c, 'vistaPrevia'])->whereNumber(['site', 'entrada', 'cable']);
    Route::get('/layers/{site}/entradas-site/{entrada}/borrado', [$c, 'vistaPreviaBorrado'])->whereNumber(['site', 'entrada']);
    Route::get('/layers/{site}/entradas-site/{entrada}/troncales-cercanas', [$c, 'troncalesCercanas'])->whereNumber(['site', 'entrada']); // #1990
    Route::middleware('mapa_red.escribe:contenido-site')->whereNumber(['site', 'entrada', 'cable'])->group(function () use ($c) {
        Route::post('/layers/{site}/entradas-site/{entrada}/cables/{cable}/mover', [$c, 'mover']);
        Route::post('/layers/{site}/entradas-site/{entrada}/cables', [$c, 'agregar']);
        Route::delete('/layers/{site}/entradas-site/{entrada}/cables/{cable}', [$c, 'quitar']);
    });
});
