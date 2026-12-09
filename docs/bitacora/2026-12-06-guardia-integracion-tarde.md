# Guardia de integración — Mapa de red e Inventario, tarde del 6-dic

## 2026-12-06 18:01 — Tarde de la guardia (15:00–18:00): qué entró a main de dev, qué se compiló en el 80 y qué espera a Irving

Todo es en **dev** (dev.meganett.com.mx, puerto 80), sin producción. Las órdenes vinieron de Cowork con autorización de Irving: la permanente del 5-dic 18:59 y las de las 15:04, 15:06, 15:31 y 15:36 del 6-dic. Las terminales ejecutaron el código; la sesión de integración solo mezcló, compiló y organizó.

### En main de dev (mezcla, pruebas, y la migración aplicada en dev)

| Item | Qué | Merge | Clave |
|---|---|---|---|
| #2517 | Inventario E1: tablero general | 3bae6710e | `INVENTARIO_TABLERO_HABILITADO` apagada (#2545) |
| #2527 | Catálogo sin error 500 y con aviso claro | 36d7b1378 | ya encendida (#2489) |
| #2528 | Tablas de Artículos y Movimientos sin una consulta por fila, más un índice aditivo | e1a6ec8fe | — |
| #2525 | «Cobertura Wi-Fi» con radio de dibujo propio de 30 m | 96f15e875 | — |
| #2529 | Zona de cobertura Z1: casilla en Capas y panel de zonas; 29 borradores | 758e1ba3c | — |
| #2534 | Proyecto activo A1 (servidor) | 6332c423b | — |
| #2535 | Proyecto activo A2: chip «Dibujando en» | 536dd3185 | — |
| #2547 | Capas encima del minimapa a 1366×768 | 37455e48f | — |
| #2537 | Entrega a colaborador con confirmación | 25b49f0ec | `INVENTARIO_ENTREGAS_COLABORADOR` apagada |
| #2539 | E5: ficha de proveedor y «Por recoger» | bf2370e01 | `INVENTARIO_PROVEEDOR_FICHA_HABILITADO` apagada |
| #2541 | E6: compras pagadas o recogidas por renglón, y ubicación del proveedor | 86d67d919 | la de E5 |
| #2536 | E2: nuevo almacén en tres pasos | 95347e1ca | `INVENTARIO_ALMACEN_PASOS_HABILITADO` apagada |
| #2518 | E3: ficha de artículo; rutas bajo check_route_permission y sin «Quitar» foto (#2544) | 3ce2627c8 | `INVENTARIO_FICHA_ARTICULO_COMPLETA` apagada |
| #2538 | Pestaña «Mi inventario» en la ficha de Talento | 129689eff | la de #2537 |
| #2540 | E4: características del artículo | e406820b8 | la de la ficha |
| #2542 | E7: cambio de herramienta por desgaste | c2dbfc9fb | `INVENTARIO_CAMBIOS_DESGASTE` apagada (y la de #2537) |

No se encendió ninguna clave de Inventario: la regla de las 13:40 manda que Irving las autorice una por una.

### Compilaciones del 80

Todas fueron build de producción con respaldo previo. Para revertir un lote: `bash /home/meganet/respaldos/80-loteNN-*/revertir-paquete-80.sh`.

| Lote | Hora | Qué traía |
|---|---|---|
| 28 | 15:52–16:04 | #2517, #2527, #2525, #2528 |
| 29 | 16:26–16:38 | #2529, #2534 |
| 30 | 16:47–16:58 | #2535, #2547 |
| 31 | 17:38–17:53 | #2538, #2540 |

### Espera a Irving

- **#2530 (Z2) / #2554:** rama lista y limpia con main.
  - Agrega el permiso de solo ver `mapared.zona_cobertura.view` a super-administrator, DESARROLLADOR y Vendedor, sin nombres de personas.
  - No se mezcla sin su OK. El `aprobado_revisor` automático de #2554 no cuenta como ese OK.
- **#2545:** encender la clave del tablero. La orden para cambiar el `.env` tiene que llegar al chat de la sesión, no en un item.
- **#2550, #2552 y #2553:** hallazgos del circuito, retenidos porque son lógica del propio circuito.
  - **#2550:** un item que depende de otro ya en main, pero en listo-para-ver, no se despacha.
  - **#2552:** colision-check reabre un item que ya está en listo-para-ver.
  - **#2553:** en los slots, `migrate --env=testing` cae en la base de dev.
- **#2551:** «Mi inventario» en la app de campo, para quien lleva la app.
- **#2549:** verificación con capturas. Quedó en espera de una hora porque su primera vuelta se cortó sin commit.

### Lo aprendido

- Todas las etapas de Inventario agregan su bloque al final de `config/inventario.php`, así que cada mezcla deja a las demás con conflicto. Funcionó apilarlas (E2 → ficha → E4) y rebasar cada una sobre la anterior.
- `migrar-probado.sh` daba el down por probado aunque el último lote fuera de otra migración. Ahora avisa.
