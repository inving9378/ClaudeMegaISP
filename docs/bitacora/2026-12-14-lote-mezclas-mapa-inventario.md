## 2026-12-14 22:19 — Lote de mezclas a main de dev: Mapa de red e Inventario

Orden de Irving vía Cowork (OK en el chat del 14-dic 20:44), solo dev. Una rama a la vez con `mezclar3.sh`:
merge --no-ff bajo merge.lock, pruebas de la rama, las que leen lo tocado, MapaRed*JsTest, node y salud del 80.
Después de cada mezcla que cambia el paquete se compiló solo el 80 y se revisó en el navegador.

### Entraron

| Item | Merge | Qué | 80 | Navegador |
|---|---|---|---|---|
| #3023 | 107fe288e | Ficha de potencia con hora y origen de la lectura, estado de ONU y enfriamiento de 2 min por caja | 21:10 | «Lectura guardada · 10/12, 02:01 a.m.»; faltantes separados en sin ONU y ONU sin señal |
| #2978 | bcad01b06 | Pruebas JS del ODF trasero y bitácora | no cambia | — |
| #2980 | f5c60c5c8 | Bandeja de llegada como columna sin marco, subcolumnas b/h y círculos por buffer | 21:21 | Llave apagada en dev; encendida solo en el navegador: cabecera, b/h y 8 círculos |
| #2983 | 36e8410cf | Clic en el encabezado de un hilo resalta su columna; Escape la quita | 21:34 | Hilo 2 resalta 8 puertos y muestra «Hilo 2 · Naranja»; con el mouse a 47 % también |
| #2992 | a5a861479 | Puertos de equipos activos a tamaño físico (22×18) repartidos a lo ancho | 21:50 | 4 switches: 3.3×2.7 px a 15 % (22×18), reparto de 95 a 99 % |
| #2993 | ab0b1ae12 | U libres contiguas marcadas dicen «U libre (2U)» | 22:04 | Bloques simulados solo en el navegador: «U libre (2U) · Ventilación» |
| #3010 | 4392db8c7 | Pruebas del rack por nombre de archivo | no cambia | — |
| #2665 | 24fa43003 | Banderas: la potencia del cliente sale de la misma lista que el encabezado | 22:17 | Banderas con lectura = valores de la lista |

En todas las revisiones de navegador hubo 0 errores de consola y ningún desplazamiento horizontal. El #2665 llevaba
listo-para-ver desde el 8-dic sin mezclarse.

### Lo que falló al mezclar y cómo se corrigió (pruebas, no código)

- **#3023:** `EmpalmesRutaCajaTest` (de #3003) simulaba la lectura guardada solo con `actual_dbm`. Al mezclar se
  deshizo sola. Se ajustó la simulación a la forma real de la lectura y se agregó la prueba node
  `lecturaFichaPotencia`. Rama de integración f46e41575.
- **#2993:** `MapaRedPlacaRackJsTest` seguía esperando «2 U libres». Se ajustó a «U libre (2U)». Rama de integración
  298e9a4bc.
- **#3010:** su prueba de 1U con 24 puertos pedía puertos de 36 px o más; se escribió antes de #2992. Ahora espera el
  tamaño físico de 22×18. Rama de integración b126471d2.

### No entraron

- **#3024, #3025 y #3026:** esperan decisión de Irving (migración y permisos nuevos), por orden expresa.
- **#2924 y #2935** (Inventario): sus arreglos ya están en main por otra vía (#2957 fe029796b, #2958 d3376182e y
  pruebas de #2947); las ramas chocan. Queda en Irving cerrarlos.
- **#2949:** sus pruebas ya están en main por #2947; queda en Irving cerrarlo.
- **#3011:** su rama solo trae la bitácora «no cerrado». Falta la base de pruebas de wt-6 para la compuerta de
  rendimiento y no hay capturas. El circuito lo reintenta.
- **#2982:** el circuito lo marcó como cierre incompleto y sigue en su cola.

### Hallazgo

- **#3045** (nuevo, nivel A, sin aprobar): con la llave de la bandeja encendida, el pie de la columna sin marco se
  encima con la barra de zoom y la leyenda del lienzo.

### Rendimiento (compuerta MapaRed)

Las mezclas con PHP corrieron `RendimientoApiTest` con las mismas consultas que la línea base. La única diferencia es
`ruta_encendida 2 cajas` 33/34, ruido ya conocido: con el código anterior también da 34.

### Revertir

`git revert -m 1 <merge>` del item que se quiera deshacer. Ninguno trae migraciones ni datos. El respaldo del paquete
del 80 antes de cada compilación está en `/home/meganet/respaldos/80-<item>-<fecha-hora>`.
