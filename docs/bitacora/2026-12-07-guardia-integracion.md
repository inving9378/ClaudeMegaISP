## 2026-12-07 21:49 — Guardia de integración de Mapa de red e Inventario (dev)

Orden escrita de Irving vía Cowork (7-dic 08:55): mezclar a main de dev lo A y B con pruebas pasadas y sin conflicto, compilar el 80 con respaldo y comando de reversa, contestar con la opción recomendada, y dejar un resumen en la Hoja de Ruta (#2594). Sin producción, dinero, llaves, .env ni nivel C sin OK. A partir de las 18:26 Irving aprobó en persona varios items (#2600, #2605, #2612, #2495, #2538 y otros).

### Lotes compilados en el 80 (todos rc=0; reversa: `revertir-paquete-80.sh` de cada respaldo en `/home/meganet/respaldos/`)
| Lote | Hora | Contenido principal |
|---|---|---|
| 36 | 09:01–09:15 | bitácoras de la mañana, #2502/#2586 |
| 37 | 09:38–09:56 | #2587 lista de rutas en la barra única |
| 38 | 10:40–10:58 | #2592 etiquetas en oscuro |
| 39 | 13:30–13:52 | #2590 ductos y bandeja durante el paneo |
| 40 | 15:28–16:00 | #2597 arrastre con botón medio en Site «Atrás» |
| 41 | 18:29–19:01 | #2600 rueda y bandeja en Atrás |
| 42 | 19:14–19:41 | #2605 «Factura o nota» con archivo (ficha de artículo) |
| 43 | 21:26–21:47 | #2619 (ficha de proveedor), #2623 (gris en oscuro), #2615 (Movimientos) |

### Mezclado sin compilar (Blade/PHP, con view:clear y route:clear)
- #2602 tema oscuro de zonas y vistas de proveedor; #2603 colores del tablero (verificados por #2604).
- #2606 «Técnico» solo personal y validación en el servidor; #2607 la entrega cancelada no genera comprobante (verificados por #2610).
- #2616 Entregas: disponibilidad en colores, renglones editables y error con el nombre del artículo.

### Incidencias y cómo se resolvieron
- **#2607:** la mezcla se deshizo porque una prueba vieja afirmaba el valor por defecto de `inventario.entregas_habilitado`, que está encendida en el 80. Las pruebas ahora fijan la clave con `config()`.
- **#2615:** su migración de columnas borraba filas de `column_datatable_modules` y preferencias de usuarios. Se devolvió y quedó no destructiva: renombra y reordena, y las columnas que salen se omiten al armar la lista. Después falló una prueba de formato, que se actualizó sin quitar la protección contra consultas por fila.
- **#2615 entró dentro de la mezcla de #2623** (729123cd6 vía 97f51cc49): la rama de #2623 nació mientras #2615 estaba mezclado de forma transitoria para sus pruebas, que ya habían dado 116/116. Se aplicaron sus 2 migraciones en dev con `--path` y respaldo previo del catálogo (16 → 16 filas), con 12/12 pruebas por nombre. Lección: revisar `git log main..rama` contra el último «Integra» bueno y no cortar el script de mezcla con `timeout`.
- **#2616:** se detuvo por la contradicción entre «NO CABE» de `circuito:cabida` y «NO descompongas». Se resolvió con fases como commits en la misma rama.
- **Mapa de red, medición de #2600 (#2621 y #2622):** cumplen el zoom a 1366, el arrastre a 1920 y el zoom a 1920. Falla el arrastre de Atrás a 1366 (A/F 0.53, con corridas de 0.31 a 0.85 y el servidor cargado), y las líneas de la bandeja van un cuadro atrasadas en el zoom con rueda. Los arreglos #2626 y #2627 se cortaron a los 600 s sin commits y quedan retenidos para Irving.

### Pendiente de Irving
- #2612 Compras con abonos y saldo (C, dinero): terminado en su rama, con la clave `INVENTARIO_COMPRAS_SALDOS_HABILITADO` apagada; espera su visto bueno.
- #2495 plantillas de consumo (C): espera su mezcla. #2618 rescate de la rama #2089 (C).
- #2626 y #2627: (a) subirlos a B con una vuelta juntos, o (b) volver a medir con el servidor tranquilo.
- Verificación conjunta del lote 43: #2628, en cola.

## 2026-12-07 23:28 — Guardia de integración: cierre de la noche (lotes 44 y 45)

### Lotes compilados en el 80 (rc=0)
| Lote | Hora | Contenido |
|---|---|---|
| 44 | 22:16–22:35 | #2417 «Configurar site» recuerda la pestaña Evidencias (antes daba 422) |
| 45 | 22:55–23:08 | #2635 pestaña Evidencias legible en modo oscuro (solo CSS bajo `[data-layout-mode=dark]`) |

### Mezclado sin compilar (lo integró el circuito, nivel A)
- **#2629 (2393da79e):** los encabezados viejos y repetidos de Movimientos venían de la caché de 24 h de `/all-columns-by-module`, que es por checkout. La clave ahora lleva una huella del catálogo de columnas, así que un cambio, incluso por migración, invalida la caché.
- **#2630 (5488ea90e):** el texto que salía en blanco en oscuro (etiqueta de Movimientos, «Disponible N» de Entregas, ayuda y error del ingreso de proveedor) se arregló en Blade.

### Verificaciones en el 80 (solo lectura)
| Item | Resultado |
|---|---|
| #2628 (lote 43) | 1 OK y 3 PARCIAL; los arreglos son #2629 y #2630 |
| #2632 | 4 OK |
| #2634 (pestañas de Site) | 3 OK y 1 FALLA (Evidencias en oscuro); el arreglo es #2635 |
| #2637 | 3 OK |

### Notas
- **#2417** agotó 3 vueltas porque pedía validar en :8081, donde ya no se monta nada nuevo. Se mezcló el arreglo que hizo dentro de su vuelta y la validación pasó al 80 (#2634).
- **#2626 y #2627** (arrastre y bandeja de Site «Atrás») se cortaron a los 600 s sin commits y quedan retenidos para Irving.
- **Observación sin item:** el azul primario de Quasar con texto blanco da 3.68 de contraste, por debajo de 4.5. Es el color de marca global y lo decide Irving.
