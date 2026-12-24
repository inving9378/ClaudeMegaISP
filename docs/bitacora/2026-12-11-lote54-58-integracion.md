## 2026-12-11 20:49 — Lotes 54 a 57: #1156 F2a, Mapa de red e Inventario a main de dev, arreglos de lo que fallaba y pool reactivado

**Orden de Irving vía Claude (11-dic).** Pidió cinco cosas:
1. Mezclar #1156, solo la parte F2a y con la bandera apagada.
2. No seguir con los demás items de contraseñas, permisos ni dinero.
3. Mezclar lo de Mapa de red e Inventario que esté en verde, y corregir lo que falló o choca con main para que entre.
4. Decir por qué solo trabajaba una terminal y hacer que el pool tome más items.
5. Llevarlo al 80.

Lo hizo la sesión de integración (CC, persona irving). Todo fue en dev y producción no se tocó.

### Qué entró
Todas las mezclas se hicieron con `mezclar2.sh`, que corre:
- las pruebas por nombre de lo tocado y de lo que lo lee;
- tests/js;
- RendimientoApiTest, si la mezcla toca PHP de mapas;
- la salud del 80.

- **Lote 54 (19:26–19:43):**
  - potencia de caja F1b #2809 (fab8ed8a4);
  - bitácora de #2811, #2816 (e91d3a62a);
  - diagnóstico de #2817: #2821, #2822 y #2823;
  - filtro de troncales de #2817: #2819 F2 (4c914cf05) y #2820 F3 (edf8b856f);
  - raqueta F2a #2796 (3a7e84797), Mover a otra carpeta #2793 (faee6cf4c) y ducto/túnel #2795 (348ad206f), las tres con arreglo (ver abajo).
- **Lote 55 (19:44–19:53):**
  - #1156 F2a (ee1980eb2);
  - «Ver en el árbol» en el aviso de alta #2725 (ac82d05e9);
  - bitácora de #2733 (e375b039b).
- **Lote 56 (19:59–20:10):**
  - prueba de #2772 (ed8a53555);
  - árbol con ancho fijo #2702 (988d22c6a);
  - Potencia de caja F2, la barra de la Charola #2807 (104892040).
- **Lote 57 (20:14–20:20):**
  - comando de backfill de conector #2773 (7415d35b2), que NO se corrió en dev;
  - Esc y clic cierran los menús de la barra #2730 (fd6831460).
- **Lote 58 (20:29):** ficha de Proveedores #2746 (a387869bb).

Rendimiento, medido en la mezcla de #2795:
- projects: 3 consultas y 5043 KB (meta 3/5200);
- configuracion_site: 17 consultas y 124 KB, igual que en el lote 53, sin cambio por estos lotes.

Todo quedó en `listo-para-ver` con su `merge_commit`, salvo #1156, que sigue abierto (ver abajo). La familia de ducto/túnel (#2710, #2711, #2712, #2713 y #2763) entró dentro de #2795.

**No entró:**
- #2685, ruta encendida en cajas sin corte. Se concilió el choque con #2811, pero rompe 5 pruebas de ruta encendida, porque al seguir la fusión inferida se pierde el aviso de sin corte que esperan #2508 y #2811. Volvió a su terminal con el detalle y la rama conciliada, y la terminal la escaló a Irving (`requiere_irving`): hay que decidir qué regla manda.
- #2682, Cobertura Wi-Fi. Chocaba con main; volvió al pool, su terminal la rebasó y ya está lista para el siguiente lote.

### Arreglos de la sesión de integración (cada uno en una rama `integra/item-…` desde un commit fijo de main)
- **#2796 Raqueta F2a:** PermisosEscrituraTest cuenta ahora 127 rutas que escriben, porque se suman las 3 de raquetas, todas con candado.
- **#2793 Mover a otra carpeta:** en el script de ProjectsComponent.vue el prop se lee como `props.permissons`; sin `props.` es un ReferenceError.
- **#2795 Ducto/túnel:** se repuso `iniciarMoverTrazo` (Mover trazo), que se había perdido al conciliar #2712. Con #2795 entraron #2710, #2711, #2712, #2713 y #2763.
- **#2746 Ficha de Proveedores:**
  - el bloque del mapa solo se arma con la clave de seguimiento de compras;
  - la ubicación sale escrita desde el servidor.

  Así vuelve a pasar ProveedorComprasSeguimientoTest. En el primer intento falló: el `@json` de Blade parte su argumento en las comas, así que se usa `json_encode`.
  - La migración es aditiva. Deshacer y reaplicar se probaron en `megaisp_test`.
  - En dev se aplicó tras respaldar las 3 tablas de proveedores en `/home/meganet/respaldos/bd-antes-2746-20261211-2020.sql.gz`.
  - Crea el permiso `inventory_supplier_baja_catalogo` y lo da solo a super-administrator y DESARROLLADOR, según la regla de permisos nuevos. No tiene usuarios directos; para otros roles decide Irving.
- **#2702 Árbol con ancho fijo:** se concilió con main.
  - Se conserva el guardado del ancho del árbol y el nombre de respaldo del nodo.
  - El mapa se redimensiona con el ResizeObserver de #2702.
- **#2685 Ruta encendida en cajas sin corte:** se concilió con #2811. Las dos reglas conviven: la fusión del hilo consigo mismo sin corte no crea nodo, y la fusión hacia otro hilo sí se sigue y queda marcada como inferida.
- **#2772 (prueba):**
  - Otra sesión (la de la auditoría de llamadas) creó su rama de bitácora mientras #2772 estaba de paso en main para sus pruebas, y la mezcló justo después del reset. Con eso #2772 entró a main con MapaRedPlacaRackJsTest en rojo.
  - Se arregló hacia adelante: la prueba ahora espera «Sin dato» en el puerto de fibra sin `conector_tipo`, en el organizador y en el PON de la OLT, como lo dibuja #2772.
  - El backfill de #2773 le pone el tipo a los equipos de catálogo.

### #1156 (contraseña temporal del contrato)
- Solo F2a: migración aditiva de 3 columnas en `client_main_information`, `PasswordTemporalService` y la config `portalcliente.password_temporal.habilitado`.
- La bandera `PORTAL_PASSWORD_TEMPORAL` no está en el `.env`, así que vale false (apagada).
- La migración se probó con rollback y reaplicación en `megaisp_test`. En dev se aplicó con `--path`, después de respaldar la tabla en `/home/meganet/respaldos/bd-antes-1156-20261211-1943.sql.gz`, fuera del repo.
- Para quitarla: `php artisan migrate:rollback --path=app/Modules/Addons/PortalCliente/migrations/2026_11_09_210000_add_temp_password_to_client_main_information.php`.
- AparienciaPortalTest se dejó fuera de su corrida porque ya falla igual en main, sin relación con #1156: «sección en configuración solo para autorizados». No se registró item porque el foco es Mapa de red e Inventario; queda anotado aquí.
- El item sigue abierto, en `aprobado_irving` y fuera del pool. Faltan F2b (el contrato imprime la contraseña una vez) y F2c (cambio forzado en el primer login). Quedan en pausa por la orden de Irving.

### Terminales y pool
- **Por qué casi no había terminales.** El pool no tenía trabajo libre de Mapa de red ni de Inventario. Las fases siguientes esperaban que la anterior pasara a `completado`, y eso solo ocurre cuando Irving la revisa en el 80, aunque su código ya estuviera en main. Casos:
  - #2807 y #2808 esperaban a #2806;
  - #2781 esperaba a #2776.

  El resto eran paraguas sin trabajo propio, respuestas retenidas o items ya en «Para ver».
- **Qué se hizo.** Se aplicó el mismo principio de #2550: estar en `listo-para-ver` con su merge en main basta para EMPEZAR.
  - Los paraguas con todo su trabajo en main pasaron a `listo-para-ver`, con el merge más reciente de sus hijos: #2776 (y #2782, #2783 y #2784) y #2806.
  - A #2807 y #2808 se les quitó la espera de la posición 1. El valor anterior quedó en su log.
  - #2682 (Cobertura Wi-Fi) volvió al pool para que su terminal la rebase.
- **Resultado.** Las terminales tomaron #2781, #2807 y #2808. #2824 (SFP) y #2808 se descompusieron, y sus fases siguen entrando.
- **Pendiente de diseño, para Irving.** El candado de fases (`DependenciaGate::ESTADO_LIBERA = 'completado'`) sigue más estricto que el de items (#2550). Si se iguala, las fases encadenadas ya no se detendrán esperando la revisión visual.

### El 80
- **Compilación:** de 20:33 a 20:46, en modo prod, con `npm-build.sh` bajo el candado de mezcla. Se limpiaron las cachés de vistas, rutas y config y se reinició la cola.
- **Respaldo del paquete anterior y script de reversa:** `/home/meganet/respaldos/80-lote54-56-20261211-2033/` (`revertir-lote54-56.sh`).
- **Prueba de humo sin navegador** (prueba_admin, todo POST/PUT/DELETE abortado):
  - 5 cargas de /mapa-red con mapa y árbol, sin errores de consola;
  - Inventario, la ficha de un proveedor y la Torre: 200 y sin errores.
  - /dashboard da 404 como en el lote 53: esa ruta no existe, no es una regresión.

## 2026-12-11 21:43 — Lotes 59 a 62: lo que las terminales terminaron en la tarde, el 80 recompilado y dos items nuevos

Se siguió con la misma orden de Irving. Las terminales, ya reactivadas, terminaron más items de Mapa de red y se mezclaron igual: `mezclar2.sh`, un item a la vez.

### Qué entró
- **Lote 59 (20:53–20:55):**
  - **#2829, SFP activos F1a** (707a06730). Trae una migración aditiva: `transceiver`, `conector_forma` y `pulido` en `mapared_devices_ports`. Deshacer y reaplicar se probaron en `megaisp_test`, y en dev se aplicó tras respaldar la tabla en `/home/meganet/respaldos/bd-antes-2829-20261211-2050.sql.gz`.
  - SFP F3a #2831 (fa8a2e06d) y F3b #2832 (669e14871).
  - Potencia de caja F3a #2833 (c27fb19d7), F3b #2834 (e1f720b8d) y F3c #2835 (7ac308b92).
- **Lote 60 (21:12):** Cobertura Wi-Fi #2682 (3ea6b1954), desde la rama que rebasó su terminal. El lote 59 había usado la rama vieja y chocaba.
- **Lote 61 (21:35):** SFP activos F1b #2830 (c17122e33).
- **Lote 62 (21:39–21:42):**
  - SFP F4a #2839 (89a90c971);
  - SFP F4b #2840 (293f74d34), desde `integra/item-2840-sfp-dual`. Se le agregó a PermisosEscrituraTest su ruta nueva, que da 128 rutas, todas con candado.

Paraguas con todo su trabajo en main pasados a `listo-para-ver`: #2808 y #2827, que ya estaban, y ahora #2825. Se liberaron dos items cuya condición ya se cumplía: el formulario SFP F2 (#2826) y la verificación de Potencia de caja en el 80 (#2837), que su terminal ya descompuso.

### El 80
Se recompiló dos veces:
- de 20:55 a 21:06, tras el lote 59; respaldo y reversa en `/home/meganet/respaldos/80-lote59-20261211-2055/`;
- de 21:12 a 21:29, tras el lote 60; respaldo y reversa en `/home/meganet/respaldos/80-lote60-20261211-2112/`.

Las dos veces: 5 cargas de /mapa-red sin errores de consola, e Inventario, la ficha de proveedor y la Torre en 200. Los lotes 61 y 62 son solo PHP y no necesitan compilar; se limpiaron rutas y se reinició la cola.

### Rendimiento (compuerta #1320): decisión registrada
`configuracion_site` mantiene sus 17 consultas, pero creció de ~124 KB (lote 53) a 129.6 KB con #2829 y a 142.4 KB con #2830. La causa son 4 campos SFP calculados que el modelo agrega con `$appends` a TODOS los puertos. El ajuste se registró como **#2845**: cargarlos solo donde se usan y volver a ~124 KB.

### Item nuevo
**#2850**, la pantalla de la conexión SFP dual. El cierre de #2840 la dejó pendiente sin registrarla.
