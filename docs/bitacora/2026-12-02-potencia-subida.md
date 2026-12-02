## 2026-12-02 14:15 — La potencia de la ONU: también la subida, con su propio límite

**Pedido de David:** en la OLT se ve un par como «-25.2 / -27.6». No es un rango: es la bajada (lo que recibe la ONU,
1490 nm) y la subida (lo que recibe la OLT, 1310 nm). Pidió «agrega subida igual, pero ponlo por encima de 28». Con
-27 en la bajada ya se penaliza a los técnicos; por eso ese límite sigue en -26.7.

**Datos de dev** (2,072 ONU con las dos lecturas, copia de producción del 10-nov):
- En 2,054 la subida sale más baja que la bajada. Promedios: bajada -24.7 y subida -28.4.
- **Subida peor que -28: 1,220 (59 %).** De ellas, 863 hoy pasan por la bajada y solo fallarían por la subida.
- Bajada peor que -26.7: 371.

**Cómo queda** (`PotenciaOnuService`):
- Al cerrar, además de `onu_signal_1490` se lee `onu_signal_1310`. Si no viene, se toma el segundo número de
  `onu_signal_value` («-25.20 dBm / -29.10 dBm»).
- Fuera si la bajada es peor que su límite (-26.7) o la subida peor que el suyo, y también si alguna llega a -8 dBm o
  más. El resultado es el mismo 422 `POTENCIA_ONU_FUERA`, sin números para el técnico.
- Si SmartOLT no da la subida, se decide solo con la bajada.
- **Límite de la subida:** setting `talento_potencia_onu_limite_subida_dbm`, -28 por defecto. Se cambia en Talento →
  Configuración de evidencias, junto al de la bajada.
- **Se guarda:** `dbm_subida` y `limite_subida_dbm`, columnas nuevas en `talento_orden_potencia_onu` (migración
  `2026_12_02_200000`, aditiva). El motivo dice cuál salió fuera: la bajada, la subida o las dos.
- **El supervisor lo ve:**
  - en el detalle web: «bajada … · subida …», el motivo y los dos límites;
  - en la app: lo mismo, desde la siguiente versión (TalentoEquipo master `30c4a03`, sin compilar).
- La comparación contra la caja del Mapa de Red sigue siendo solo con la bajada.

**Pruebas:**
- `PotenciaOnuCierreTest` 11/11, con dos nuevas:
  - la subida peor que -28 no cierra, sin números para el técnico, y con -25.2 / -27.6 sí cierra;
  - la subida se toma del par cuando no viene sola, y sin subida decide la bajada.
- El límite de la subida se valida de -40 a -8.
- Sin cambios: `PotenciaContraCajaTest` 3/3 y `AvisosSupervisorYVelocidadTest` 5/5.

**Falta:**
- Que salga en una versión. La V1.111 ya publicada no lo trae.
- Compilar la app si se quiere ver la subida en la tarjeta del supervisor.
