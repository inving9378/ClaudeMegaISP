# Caja de servicio — contrato de vista (#1697, S2)

Ventana «Configurar caja de `<tipo>` · D1Z25C2» del Mapa de red. Código: `resources/js/components/module/mapared/components/caja-servicio/`
y `helper/cajaServicio.js` (tipos, insignias, nomenclatura y validación del contrato). Todo ejemplo es ficticio.

## Tipos (en el JSON `data` del marcador, sin migración)
| `data.tipo_caja` | Marcador | Insignia |
|---|---|---|
| `empalme` | `junction_box` | cuadro gris redondeado |
| `primer_nivel` (`nivel: 1`) | `service_box` | círculo morado «1» |
| `segundo_nivel` (`nivel: 2`) | `service_box` | hexágono verde «2» |

Sin `tipo_caja`: `junction_box` = empalme, `service_box` = primer nivel. Los hilos viejos del mapa no se tocan.

## Nomenclatura
`D1Z25C2` = distrito (site) 1 · zona (puerto PON) 25 · caja 2. Salida del splitter: `D1Z25C2:3`; cascada: `D1Z25C2:6.1` (con punto; confirmado por Irving en S0 #1695).
Una sola función (`nomenclatura()`); su gemelo PHP es `Support\NomenclaturaCaja::codigo($distrito, $zona, $caja, [6, 1])` (S1, #1696).

## Endpoint (lo implementa S1)
`GET /mapa-red/api/cajas/{layerId}/modelo` → el JSON de abajo. Mientras responda 404 la ventana muestra
«Modelo de caja aún no disponible» y no inventa datos. Si la OLT o su capa fallan, `lecturas` viene vacía: nunca se declara caída.

## Contrato de vista
```json
{
  "caja": {"id": 9001, "tipo": "segundo_nivel", "distrito": 1, "zona": 25, "caja": 2, "codigo": "D1Z25C2", "potencia_entrada_dbm": -3.0},
  "entradas": [{"id": 1, "ruta": "…", "buffers": [1, 2]}],
  "buffers": [{"id": 1, "entrada_id": 1, "numero": 1, "color": "azul", "charolas": [1]}],
  "hilos": [{"id": 11, "buffer_id": 1, "numero": 1, "color": "azul", "estado": "de_linea|fusionado|corte", "perdida_db": 0}],
  "charolas": [{"id": 1, "numero": 1, "capacidad": 12}],
  "splitters": [{"id": 21, "charola_id": 1, "relacion": "1:8", "perdida_db": 10.5, "padre_id": null}],
  "salidas": [{"id": 31, "splitter_id": 21, "salida": 6, "cascada": [6, 1], "cliente_id": 41}],
  "clientes": [{"id": 41, "nombre": "…", "servicio": "activo", "onu": "online", "rx_dbm": -21.4}],
  "lecturas": [{"cliente_id": 41, "rx_dbm": -21.4, "onu": "online", "leida_at": "ISO-8601", "fuente": "FuenteDatosOlt"}]
}
```
- Estado del hilo: `de_linea` = 0 dB; `fusionado` = su `perdida_db`; `corte` = sin continuidad (`perdida_db` null).
- Charola de 12 o 24; un buffer puede ir en dos charolas (`buffers[].charolas`).
- Pérdidas: solo de `Optica/CatalogoOptico.php` (nota: hoy 1:16 = 13.8 y la especificación dice 13.7 — se reporta, no se duplica).
- Cada lectura trae `leida_at`; la ventana siempre muestra la hora.

Fixture: `tests/Unit/js/cajaServicio.fixture.json`; prueba: `tests/Unit/MapaRedCajaServicioJsTest.php` (arnés `cajaServicio.harness.mjs`).

## Abrir la ventana
Evento `window` `mapared:caja-servicio` con `detail: { layerId, tab?, clienteId?, volverUrl? }`. Con `clienteId` abre en
«Zona y clientes» con ese cliente resaltado y el botón «Volver a la ficha del cliente» (`volverUrl`). El botón «Ver caja» lo agrega S7.


## API de S1 (#1696) — `app/Modules/Addons/MapaRed/Controllers/CajaServicioController.php`
- `GET /mapa-red/api/cajas/{layerId}/modelo` — modelo de vista completo (lo arma `Services/CajaServicioService`). Se añaden a
  cada salida `esperado_dbm` y a cada hilo `esperado_dbm` (potencia esperada, extendiendo `PotenciaEsperadaCajaService`/`PotenciaRutaService`
  con `CatalogoOptico`; sin potencia de entrada queda `null`), y un bloque de alertas (ONU bajo −27 dBm, desviación > 3 dB, servicio activo con ONU fuera de línea).
- `GET /mapa-red/api/cajas/{layerId}/troncales-cercanas?radio_m=150` — troncales con su distancia.
- `POST /mapa-red/api/cajas/{layerId}/acciones/{accion}` — una escritura por acción (candado `mapa_red.escribe:caja-servicio`,
  historial en `MapaRedHistorial`). Responde con el modelo actualizado; regla violada (destino ocupado, capacidad…) → **422** con mensaje.
  «Encender» solo registra la orden: dev no escribe en OLT/MikroTik/SmartOLT.
- Tablas aditivas: `mapared_caja_entradas`, `mapared_caja_hilos`, `mapared_caja_salidas`. Hilos: `mapared_fibers` (fuente única); corte en `mapared_fibers_cut`.
- Migraciones SIN aplicar en producción (Irving las corre con respaldo): `…create_mapared_caja_servicio_tables` y `…crea_permisos_caja_servicio_mapared`.

## Tabla de permisos de la caja
Fuente única: `Support\PermisoCaja`. Roles POR AHORA (decisión de Irving, 18-nov 15:30): `.crear/.editar/.eliminar` → DESARROLLADOR,
super-administrator, Super Administrador, Administrador, ADMINISTRADOR_COMPLETO, Mostrador y SUPERVISOR_MOSTRADOR; `.view` → todo el personal
(nunca `client`). Irving los limita después por rol desde la pantalla de Roles.

| Acción | Slug de la acción | Permiso |
|---|---|---|
| Ver caja / diagrama / plano / zona / OLT / potencias | (GET) | `mapa_red.caja.view`, `.diagrama.view`, `.plano.view`, `.zona.view`, `.olt.view`, `.potencia.view` |
| Crear caja | — (flujo existente) | `mapa_red.caja.crear` |
| ficha-editar | `ficha-editar` | `mapa_red.caja.editar` |
| entrada-agregar | `entrada-agregar` | `mapa_red.caja.entrada.crear` |
| entrada-troncal | `entrada-troncal` | `mapa_red.caja.entrada.editar` |
| entrada-quitar | `entrada-quitar` | `mapa_red.caja.entrada.eliminar` |
| charola-crear | `charola-crear` | `mapa_red.caja.charola.crear` |
| charola-hilos | `charola-hilos` | `mapa_red.caja.charola.editar` |
| charola-quitar | `charola-quitar` | `mapa_red.caja.charola.eliminar` |
| fusionar | `fusionar` | `mapa_red.caja.fusion.crear` |
| fusion-deshacer | `fusion-deshacer` | `mapa_red.caja.fusion.eliminar` |
| corte-marcar | `corte-marcar` | `mapa_red.caja.corte.crear` |
| corte-quitar | `corte-quitar` | `mapa_red.caja.corte.eliminar` |
| splitter-crear | `splitter-crear` | `mapa_red.caja.splitter.crear` |
| splitter-quitar | `splitter-quitar` | `mapa_red.caja.splitter.eliminar` |
| cascada-crear | `cascada-crear` | `mapa_red.caja.cascada.crear` |
| cascada-deshacer | `cascada-deshacer` | `mapa_red.caja.cascada.eliminar` |
| cliente-declarar | `cliente-declarar` | `mapa_red.caja.cliente.crear` |
| cliente-editar | `cliente-editar` | `mapa_red.caja.cliente.editar` |
| salida-fusionar | `salida-fusionar` | `mapa_red.caja.salida.editar` |
| salida-liberar | `salida-liberar` | `mapa_red.caja.salida.eliminar` |
| reserva-crear | `reserva-crear` | `mapa_red.caja.reserva.crear` |
| reserva-quitar | `reserva-quitar` | `mapa_red.caja.reserva.eliminar` |
| cable-ocultar | `cable-ocultar` | `mapa_red.caja.cable.editar` |
| encender | `encender` | `mapa_red.caja.encender.crear` |

Catálogo óptico: 1:16 = 13.8 contra 13.7 de la especificación; sin decidir, no se cambió. Se agregó `drop_db` = 0.6 (acometida).


## Presupuesto óptico (#1706, S10)
Núcleo puro `Optica/PresupuestoOptico.php` (catálogo + cadena OLT → caja) y lectura/capturas en `Services/PresupuestoCajaService.php`.
Bajada a 1490 nm. Cada paso trae `concepto`, `perdida_db`, `origen` (`catalogo` | `capturado` | `automatico` | `olt` | `sin_dato`), pérdida acumulada y potencia.
Esperada = PON − latiguillo OLT-organizador − frontal-trasera − fusión pigtail-troncal − troncal (longitud × atenuación) − empalmes − splitters/cascadas − drop.
Declarada = última medición de caja (1490 nm) de `mapared_mediciones_potencia` (con su historial: fecha, técnico, valor). Desviación = declarada − esperada;
semáforo verde ≤ ±1.0 dB, ámbar ≤ ±2.0 dB, rojo más allá (bordes inclusivos; tolerancias en `CatalogoOptico`).

Dónde se guarda cada dato (sin tablas nuevas): potencia del puerto PON → `mapared_devices_ports.potencia_inicial_dbm` (si `FuenteDatosOlt` entrega `tx_dbm`, gana la OLT y se marca `olt`);
organizador → `mapared_devices.data.presupuesto`; excepción de puerto → `mapared_devices_ports.data.presupuesto` (+ motivo; gana al organizador);
troncal → `mapared_layers.data.presupuesto` (`longitud_manual_m` gana a la automática; `atenuacion_db_km` propia).
Valores nuevos en `CatalogoOptico`: `latiguillo_olt_db` 0.30 (DEFAULT por confirmar con Irving), `organizador_frontal_trasera_db` 0.30, `organizador_fusion_pigtail_db` 0.10,
`troncal_db_km` 0.25, `empalme_intermedio_db` 0.10, `desviacion_verde_db` 1.0, `desviacion_ambar_db` 2.0. El 1:16 sigue en 13.8.

| Endpoint | Permiso |
|---|---|
| `GET /mapa-red/api/cajas/{layerId}/presupuesto` | `mapa_red.caja.presupuesto.view` |
| `PUT /mapa-red/api/presupuesto/puertos-pon/{portId}` `{potencia_dbm}` | `mapa_red.caja.presupuesto.editar` |
| `PUT /mapa-red/api/presupuesto/organizadores/{deviceId}` `{frontal_trasera_db, fusion_pigtail_db}` | `mapa_red.caja.presupuesto.editar` |
| `PUT /mapa-red/api/presupuesto/puertos/{portId}/excepcion` `{frontal_trasera_db, fusion_pigtail_db, motivo}` | `mapa_red.caja.presupuesto.editar` |
| `PUT /mapa-red/api/presupuesto/troncales/{cableId}` `{longitud_manual_m, atenuacion_db_km}` | `mapa_red.caja.presupuesto.editar` |
| `POST /mapa-red/api/cajas/{layerId}/presupuesto/declarada` `{dbm, nota}` | `mapa_red.caja.declarada.crear` |

Roles POR AHORA: los mismos que la tabla de arriba (`.editar`/`.crear` → DESARROLLADOR, super-administrator, Super Administrador, Administrador, ADMINISTRADOR_COMPLETO, Mostrador y SUPERVISOR_MOSTRADOR; `.view` → personal, nunca `client`).
Migración de permisos (SIN aplicar en producción): `2026_11_18_210000_crea_permisos_presupuesto_caja_mapared`. Las alertas de ONU < −27 dBm y de servicio activo con ONU fuera de línea son las de S1 (`modelo.alertas`); aquí solo se añaden desviación fuera de verde y declarada bajo la sensibilidad.

## Potencia de entrada (#2087)

`caja.potencia_entrada_dbm` y `caja.potencia_entrada` salen de `PresupuestoCajaService::entrada()` (también
`calculos.potencia_entrada` en `GET cajas/{id}/completa`):

- **Cálculo:** potencia del puerto PON (la OLT ligada o la capturada en «Presupuesto») menos las pérdidas de todo lo que
  está antes del primer elemento del camino dentro de la caja. Misma ruta que la ruta encendida; valores en
  `config/mapared.php` → `optica`, con las excepciones capturadas de organizador y troncal.
- **`estado`:** `calculada`, `medida` (la caja tiene `potencia_instalacion_dbm`; gana y el cálculo va en `calculada_dbm`)
  o `sin_dato`.
- **Sin dato (regla de #2056, nada se estima):** ninguna ruta completa llega a la caja, llega más de un PON, el PON no
  tiene potencia de salida, un tramo no tiene longitud, un splitter no tiene relación o el camino pasa por un empalme sin
  caja conocida. Entonces todas las potencias derivadas van `null`.
