## 2026-10-30 17:40 — Decisiones de Irving sobre la bandeja y las cadenas bloqueadas

Irving aprobó lo recomendado, salvo: #489 espera su revisión de #488; #544 y #1060 en pausa hasta
después de #1059; #1059 lo corre él el lunes 2-nov (agendado).

- A la cola: #982 y #981 (paraguas #901; #981 detrás de un interruptor apagado), #973 (comando que
  solo simula la matriz de permisos), #1058 y #1062 (plan de Facturación).
- Cerrados: #1080 (resuelto por #1050), #514 y #515 (código en main; producción en #1059), #523 y
  #524 (documentos entregados; revisión externa en #1062).
- Paraguas: #534 y la épica #1057 (plan aprobado). Fuera de la bandeja: #991 y #1051 (Fase 4 de
  #988).
- Ramas #1012 y #1050 rebasadas sobre main; #1012, #943, #1032 y #1050 entran limpias en ese
  orden (simulado). Las mergea Irving desde Integración.
- Bandeja: de 19 a 10, casi todo insumos de Irving. Despachables: de 0 a 5.
- #575: atendido en sesión; el detalle queda fuera del repositorio.

## 2026-10-30 17:30 — Seis terminales, motivo de ociosas y cadena de pagos

- Paralelismo de 3 a 6 (pedido de Irving). Siguen el tope de 60 turnos por vuelta y las alertas.
- La pestaña Terminales muestra por qué está ociosa cada terminal (`a3d2b9ba7` y ajuste): última
  línea «wt-K ociosa» del despacho, solo de las terminales ociosas ahora.
- #1015 y #1016 completados: el trabajo de J4 F1 (#980) ya está en main.
- #981 no cabía en una vuelta ni se podía descomponer: se divide en #1082 (endpoints, en cola) y
  #1083 (pantalla, después de #1082), ambos detrás de un interruptor apagado; #982 espera a los dos.
- `circuito:cerrar-vuelta` funcionando en vivo: #973, #981 y #982 pasaron a «Esperan tu decisión»
  con la explicación de su terminal en lugar de relanzarse.
