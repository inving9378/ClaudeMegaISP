# Mapa de red — guía corta: la «Caja de servicio»

> Guía para el usuario (qué se ve y qué clic dar). Módulo `MapaRed`. Todos los ejemplos son ficticios. Detalle técnico: `docs/mapared/caja-servicio.md`.

## 1. Abrir una caja

**Qué se ve:** al dar clic a una caja de servicio o de empalme en el mapa, se abre la ventana **«Configurar caja de <tipo> · D1Z25C2»**.
- El **código** se lee así: `D1` distrito (site) · `Z25` zona (puerto PON) · `C2` caja. Una salida de splitter es `D1Z25C2:3`; si hay splitter en cascada, `D1Z25C2:6.1` (salida 6 del primero, salida 1 del segundo).
- La **insignia** de la cabecera dice el tipo: cuadro gris = **empalme**; círculo morado «1» = **primer nivel**; hexágono verde «2» = **segundo nivel**. El selector de tipo la cambia.
- El chip **«Caja: -3.0 dBm entrada»** es la potencia que llega a la caja; sin dato dice «—», nunca se inventa.

**Clic:** desde la ficha de un cliente, el botón **«Ver caja»** abre la caja directo en **«Zona y clientes»** con ese cliente resaltado y un botón **«Volver a la ficha del cliente»**.

## 2. Las pestañas (en este orden)

1. **Diagrama** (la que se abre primero): el plano de cada charola, con **Descargar SVG** e **Imprimir o guardar PDF**. El plano se genera al momento y lleva su fecha.
2. **Información:** ficha y datos de la caja.
3. **Zona y clientes:** quién cuelga de cada salida, con servicio, estado de la ONU y potencia (Rx). Siempre muestra la **hora de la última lectura**. Si la OLT no responde, la pantalla lo dice pero **no declara caída**.
4. **Charola 1, 2, …:** fusiones, buffers y splitters de esa charola. El botón **«+»** agrega otra charola.
5. **Presupuesto:** el presupuesto óptico (ver `docs/mapared/caja-servicio.md`, #1706).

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

- Cada splitter resta su pérdida del catálogo (1:2 3.7, 1:4 7.2, 1:8 10.5, 1:16 13.8, 1:32 17.1 dB). En **cascada** las pérdidas se **suman**.
- La potencia esperada de cada salida sale de ese catálogo; la leída viene de la OLT. Una ONU por debajo de **−27 dBm**, una desviación mayor de 3 dB o un servicio activo con la ONU fuera de línea generan una **alerta**.
- **Caída completa:** solo se avisa cuando **todas** las ONU activas de la caja están fuera de línea **y** la lectura de la OLT fue buena. Con la OLT caída no se declara nada.

## 5. «Encender»

Registra la **orden de activación** del servicio y la ONU. En desarrollo solo queda anotada: nunca escribe en la OLT, el MikroTik ni SmartOLT.

## 6. Permisos

Cada botón depende de su permiso (`mapa_red.caja.*`); la tabla está en `docs/mapared/caja-servicio.md`. Si un botón no aparece, falta el permiso del rol. Desde la pantalla de **Roles** se limita por rol.

[captura: ventana de la caja con la pestaña Diagrama]
