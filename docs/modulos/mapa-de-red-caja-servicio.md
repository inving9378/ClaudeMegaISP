# Mapa de red — guía corta: la «Caja de servicio»

> Guía para el usuario (qué se ve y qué clic dar). Módulo `MapaRed`. Todos los ejemplos son ficticios. Detalle técnico: `docs/mapared/caja-servicio.md`.

## 1. Abrir una caja

**Qué se ve:** al dar clic a una caja de servicio o de empalme en el mapa, se abre la ventana **«Configurar caja de <tipo> · D1Z25C2»**.
- El **código** se lee así: `D1` distrito (site) · `Z25` zona (puerto PON) · `C2` caja. Una salida de splitter es `D1Z25C2:3`; si hay splitter en cascada, `D1Z25C2:6.1` (salida 6 del primero, salida 1 del segundo).
- La **insignia** de la cabecera dice el tipo: cuadro gris = **empalme**; círculo morado «1» = **primer nivel**; hexágono verde «2» = **segundo nivel**. El selector de tipo la cambia.
- El chip **«Caja: -3.0 dBm entrada»** es la potencia que llega a la caja; sin dato dice «—», nunca se inventa.

**Cabecera y barra (lo que hace cada botón):**
- **Selector de tipo** (empalme / primer nivel / segundo nivel): cambia la insignia; se deshabilita sin permiso de edición.
- **«Desde cliente»** y **«Empalmes»**: avisan a la pantalla del mapa que los abre (flujos existentes).
- Barra gris: **Releer OLT** (vuelve a pedir el modelo de la caja), **Clientes** (salta a «Zona y clientes»), **Lista** (salta a «Información»). El botón **ONU** y el de **menú** hoy solo muestran su ayuda, no ejecutan nada.

**Abrir con un cliente:** la ventana puede abrirse directo en **«Zona y clientes»** con ese cliente resaltado y un botón **«Volver a la ficha del cliente»** (solo acepta rutas internas del sistema). El endpoint que alimenta esto existe (`GET /mapa-red/api/clientes/{id}/cajas`), pero **en el código actual no se encontró un botón «Ver caja» en la ficha del cliente** que dispare esa apertura: **ya no aplica** como botón de la ficha. Sí existe un «Ver caja» en la pantalla **Revisión de mediciones** del Mapa de red (centra la caja).

## 2. Las pestañas (en este orden)

1. **Diagrama** (la que se abre primero): el plano de cada charola, con **Descargar SVG** e **Imprimir o guardar PDF**. El plano se genera al momento y lleva su fecha.
2. **Información:** ficha y datos de la caja; entradas (troncales), buffers con barra de hilos (de línea / fusionados / a splitter / cortes) y **«Agregar entrada»** (con permiso).
3. **Zona y clientes:** quién cuelga de cada salida, con servicio, estado de la ONU y potencia (Rx). Siempre muestra la **hora de la última lectura**. Si la OLT no responde, la pantalla lo dice pero **no declara caída**.
4. **Charola 1, 2, …:** fusiones, buffers y splitters de esa charola, con **«Asignar hilos»** y **«Splitter»** (cada uno solo con su permiso). El botón **«+»** agrega otra charola (necesita permiso de edición).
5. **Presupuesto:** el presupuesto óptico (ver `docs/mapared/caja-servicio.md`, #1706). La pestaña solo aparece con el permiso `mapa_red.caja.presupuesto.view`.

> **Banderas de `config/mapared.php`** (bloques `caja` y `caja_servicio`): `caja_servicio.vista_banderas` (encendida por defecto) hace que las charolas usen la vista «Banderas» de la caja de empalme; `caja_servicio.mostrar_derivacion` (apagada) controla la pestaña «Derivación» del editor anterior; `caja.mostrar_equipos` (apagada) controla «Equipos y puertos» y `caja.mostrar_paneles_entrada` (apagada) los paneles laterales de entrada. Las pestañas de esta ventana nueva no dependen de ellas. Pérdidas y umbrales: `caja_servicio.perdida_*`, `optica.*` y `calidad_empalme_db`.

En pantalla chica las pestañas se deslizan de lado.

## 3. Charolas, hilos y fusiones

- Una charola es de **12 o 24** fusiones; si se llena, el sistema no deja asignar más (aviso 422 con el motivo).
- Un **buffer puede repartirse entre dos charolas** (h1–6 en una y h7–12 en otra).
- Estado de cada hilo, distinto en pantalla:
  - **De línea** — pasa derecho, 0 dB.
  - **Fusionado** — con su pérdida en dB.
  - **Corte** — sin continuidad; no entrega señal. Se ve en la caja y como tramo roto en la troncal del mapa.
- Un hilo o una salida ya ocupados **no se pueden asignar otra vez**: el sistema avisa «destino ocupado».

## 4. Splitters, cascada y potencias

- Cada splitter resta su pérdida del catálogo (1:2 3.7, 1:4 7.2, 1:8 10.5, 1:16 13.8, 1:32 17.1 dB; también 1:64 20.5). Nota: el bloque `caja_servicio.perdida_splitter_db` de la config trae 1:32 = 17.2 como valor «estimado» de sugerencia; el cálculo óptico usa el catálogo (`optica.splitter_db`). En **cascada** las pérdidas se **suman**.
- La potencia esperada de cada salida sale de ese catálogo; la leída viene de la OLT. Una ONU por debajo de **−27 dBm**, una desviación mayor de 3 dB o un servicio activo con la ONU fuera de línea generan una **alerta**.
- **Caída completa:** solo se avisa cuando **todas** las ONU activas de la caja están fuera de línea **y** la lectura de la OLT fue buena. Con la OLT caída no se declara nada.

## 5. «Encender»

Botón en cada fila de **«Zona y clientes»** (con permiso `mapa_red.caja.encender.crear`). Registra la **orden de activación** del servicio y la ONU en el historial del mapa y en el registro de actividad. Solo queda anotada: nunca escribe en la OLT, el MikroTik ni SmartOLT; con la red en solo lectura (`config/red.php`, siempre fuera de producción) la respuesta lo indica. Si el cliente no está en esa caja, no registra nada.

## 6. Permisos

Cada botón depende de su permiso (`mapa_red.caja.*`); la tabla está en `docs/mapared/caja-servicio.md`. Si un botón no aparece, falta el permiso del rol. Desde la pantalla de **Roles** se limita por rol.

> Revisada contra el código el 2026-12-29 (#3518).

[captura: ventana de la caja con la pestaña Diagrama]
