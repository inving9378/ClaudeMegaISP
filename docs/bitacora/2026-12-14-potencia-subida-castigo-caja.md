# 2026-12-14 — Potencia: subida solo avisa, castigo con la bajada y técnico contra su caja

## 2026-12-14 10:24 — Tres cambios de potencia en Talento (solo dev, falta versión)

Origen: el técnico que no podía cerrar órdenes (bitácora 2026-12-11) y la regla de Irving de penalizar
peor que -27. Preguntas cerradas con David en sesión: castigo con la bajada, caja = Mapa de Red, aviso
al jefe directo + lista fija, la IA lee el medidor.

### 1. La subida ya no frena el cierre (5a34b612b, merge 34b5aa37a)
- Solo la bajada frena (límite -26.7, sin cambio). Si la subida sale fuera de su límite (-28), la orden
  cierra y abre el aviso amarillo «Subida de la ONU baja» (regla `potencia_subida`, uno por orden).
- Detalle web: se pinta en amarillo «la bajada está bien y la subida salió fuera de su límite (solo aviso)».
- Pruebas: PotenciaOnuCierreTest 11/11, PotenciaContraCajaTest 3/3, AvisosSupervisorYVelocidadTest 5/5.

### 2. Castigo y bono por potencia con la bajada (10ae774c5, merge 13d275544) — ES DINERO
- `HealthBonusService` tomaba `olt_onus.signal_1310 ?? signal_1490`: la SUBIDA primero (código del 9-jun).
- Regla «Tecnico PI»: -26.5 o peor → $50, peor que -27 → $200; bono $20 con pérdida ≤ 1 dB contra la caja.
  Los descuentos se pusieron en la regla el 5-dic 16:52 (copia de prod del 10-dic). Con la subida
  (promedio -28.4) casi toda orden validada caía en $200 aunque la bajada estuviera bien.
- En la copia del 10-dic: 0 castigos aplicados; 17 lecturas de bono con «potencia del cliente» de -24.8 a
  -31.6 (números de subida), todas sin bono por «Sin baseline de caja».
- Ahora: 1) lo que leyó la ONU al cerrar la orden (`onu_al_cerrar`), 2) `signal_1490` de su ONU o la del
  cliente, 3) la ficha. No cambian montos ni límites.
- Pruebas (en megaisp_wt3_test por #2985): CastigoPotenciaTest 7/7 (2 nuevas), BonoCalidadPorPuestoTest 2/2,
  BonoSaludIdempotenteTest 2/2.
- **Pendiente prod (lectura):** revisar si entre el 5-dic y la versión nueva se aplicó algún castigo
  «Potencia baja del cliente» con la subida; revertirlo es decisión de Irving.

### 3. Técnico contra su caja: 0.3 dB y reporte directo (f742ce8d3, merge 8a033c59a)
- Al cerrar se comparan la ONU y la lectura escrita del técnico contra la caja del Mapa de Red
  (`ReferenciaCajaService`: esperada o, sin ella, la mediana de sus vecinos). Diferencia aceptada
  configurable, 0.3 dB por defecto (antes 3 dB fijo para la ONU).
- Si se pasa y la orden sí cierra: avisos `potencia_caja` / `potencia_tecnico_caja` y, una vez por orden
  (evento `aviso_supervisor_potencia_caja`), push a la app + WhatsApp (línea `talento.aviso_potencia_caja`
  del Hub) al jefe directo del técnico y a «Avisar siempre a» (Configuración de evidencias).
- La IA lee el número de la foto del medidor (regla `ia_medidor`); si difiere más de 0.1 dB de lo escrito,
  aviso «Medidor distinto a lo escrito (IA)» y reporte directo (evento `aviso_supervisor_potencia_medidor`).
- Pruebas: PotenciaContraCajaTest 6/6, EvidenciaIaTest 10/10, PotenciaOnuCierreTest 11/11,
  EvidenciaRevisionR2Test 6/6, EvidenciaBloqueoCierreTest 3/3, EvidenciaRevisionTest 7/7.

### Datos a tener en cuenta (copia de prod del 10-dic)
- Con 0.3 dB: de las 5 órdenes recientes con referencia de caja, las 5 habrían avisado (4 entre 0.3 y
  1 dB, 1 entre 1 y 3). Choca con «potencia de la caja = cliente más débil + 1 dB» (Irving, 9-nov) y con el
  bono de hasta 1 dB. La diferencia se cambia en la pantalla sin versión.
- 11 de 13 técnicos activos no tienen jefe directo en Talento: el aviso depende de la
  lista fija. La cuenta de Irving no tiene la app de Talento (0 tokens): le llega solo por WhatsApp si su
  usuario tiene teléfono.

### Verificación pedida: «las OLT y el Mapa de Red ya muestran la velocidad por cliente»
- Solo en parte. Ninguna pantalla muestra Mbps por cliente.
- OLT (detalle de la ONU): potencia Rx ONU/OLT, estado, IP/PPPoE, nombre del perfil de velocidad de la OLT
  y la gráfica de tráfico de SmartOLT como imagen.
- Mapa de Red (cliente en la caja): nombre del plan, potencia actual/inicial y diferencia (#2320, 28-nov).
- Velocidad medida (MikroTik contra el plan): solo en la orden de Talento (30-nov).

### Pendiente
- Versión para prod (incluye los tres) y en prod poner a Irving en «Avisar siempre a».
- Compilado del 80 lanzado (`npm-build.sh` modo prod).

## 2026-12-14 10:54 — El aviso también le llega al supervisor del área (después de la V1.135)

- Hueco encontrado al repasar pendientes: el reporte iba al jefe directo y a la lista fija, pero en la copia de
  prod los 4 técnicos de Planta externa no tienen jefe directo (el jefe es supervisor del ÁREA) y los 9 de planta
  interna no tienen área. Con eso al jefe de Planta externa no le llegaba nada.
- `AvisoPotenciaCaja::destinatarios` suma el supervisor del área activa del técnico (`talento_areas.supervisor_colaborador_id`).
  Planta interna (sin área) → solo la lista fija («Avisar siempre a», ahí va Irving).
- 0310316fb, merge 1716ecd00. PotenciaContraCajaTest 7/7 (nueva: sin jefe directo le llega al supervisor del área).
- NO va en la V1.135: hace falta otra versión.
