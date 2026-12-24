## 2026-12-09 18:06 — Lote 52: Mapa de red mezclado a main de dev y compilado en el 80

**Orden de Irving vía Cowork (9-dic ~16:20):** mezclar todo lo listo y compilar en el 80, empezando por los datos de la
raqueta y siguiendo con «mejor cliente» y «recalcular distancias», revisadas junto con la raqueta para que no haya dos
fórmulas de distancia. Incluir lo terminado de Mapa de red. Sin tocar producción. Lo hizo la sesión de integración (CC,
persona irving). Producción no se tocó.

### Qué entró (19 mezclas, 20 items; cada una con sus pruebas por nombre y la salud del 80)
- Raqueta, parte de datos: #2785 tablas `mapared_raquetas` e historial y columna `mapared_cables.sitio_referencia_id`
  (ee74c0c25; aplicada en dev; rollback y reaplicación probados en megaisp_test), #2786 ReservaFibraService (c8fe66427),
  #2788 Excel/PDF con la fibra de las raquetas (d54098f5f).
- Caja de servicio: #2790 «Mejor cliente» (d731bd981), #2791 comando `mapared:entradas-distancia-recalcular` (171cfa90f; NO se corrió).
- Barra vieja/nueva, buscador, ducto/túnel y ruta encendida: #2774 (f4e34eacc), #2657 (2e5a0a1e0), #2752 (e55c458df),
  #2700 (9315ed4a1), #2663 (f7d21480f), #2769 (e0df94594), #2771 (cc5b3bafd).
- Otros terminados: #2696 (b1df231ad), #2728 (72448a251), bandeja de llegada #2778/#2779/#2780 (d1d906542, 9fe62c110,
  fc85a65a2; sigue apagada), #2618 rescate de #2056/#2089 (1163376c8; comandos sin correr), #2789+#2792 reacomodo de U
  con `--solo-odf` (e983e396d; choque trivial en ModuleServiceProvider resuelto conservando los dos comandos).

### Una sola fórmula de distancia
`mapared_layers_routes.calculate_distance` guarda solo la distancia sobre el trazo. La escriben el botón «Recalcular
distancia de marcadores» (mapUtils.js) y el comando de #2791, que aplica la misma regla del lado del servidor. La reserva de
la raqueta (ReservaFibraService) se suma al leer y nunca se guarda en esa columna. La regla quedó anotada en #2782 (API de la raqueta).

### Qué quedó fuera y por qué
- Raqueta F2 (#2782, API) y F3a (#2787, presupuesto): sus vueltas salieron vacías porque F1 no estaba en main. Ya lo está.
- #2685 (ruta encendida, bombilla): cambia la respuesta de la ruta (sin `avisos` y con 2 campos nuevos en `resumen`).
  Fallaron 4 pruebas que ya estaban en main y la mezcla se deshizo. Volvió a su terminal con la causa.
- #2704 (clic derecho en el árbol): `permissons` en ProjectsComponent.vue:708 (error en el navegador). Se deshizo y volvió a su terminal.
- #2710–#2713 (ducto/túnel) y #2763 (barra en seis grupos): chocan con #2657 y entre sí en mapUtils.js,
  guiaHerramientas.js y LeafletMapRed.vue, en el mismo código de borrar y de permisos. Hay que conciliarlas: item #2795
  (nivel C por tocar permisos; espera el OK de Irving).
- Aprobadas solo por el revisor, sin OK de Irving: #2702, #2725, #2772, #2773. Esperando sus sub-items: #2682, #2730, #2737.
  #2733 volvió a la cola.

### Verificado
- Pruebas por mezcla: 213–262 de PHP en verde por rama. RendimientoApiTest dentro de sus metas (projects 3 consultas
  5023 KB, configuracion_site 14/124 KB, etc.). JS 237/238; la que falla («no queda morado escrito a mano») ya fallaba en main.
- `npm run prod` rc=0. Cachés limpias y `queue:restart`.
- Navegador (prueba_admin, humo de solo lectura): el mapa carga con árbol, capas y barra nueva, sin errores de JS.
  `/mapa-red/api/service-box/<id>/potencia` da 200 con mejor y peor cliente. Inventario abre sin errores.

### Incidente menor de la integración
Con `EXCLUIR_MERGERUNNER=1`, una rama solo de documentación (#2752) dejó la lista de pruebas en " " y `php artisan test`
corrió la suite COMPLETA (16:47–17:06), contra la regla de correr solo archivos por nombre. Se detuvo a mano. Recreó
`megaisp_fresh_test` (desechable) y 4 tablas vacías de Cobranza en megaisp_test. Dev y producción no se tocaron.
El script de mezcla ya normaliza la lista y no corre phpunit sin archivos.

### Cómo regresarlo
`/home/meganet/respaldos/80-lote52-20261209-1630/revertir-lote52.sh`: regresa el paquete JS e incluye los `git revert -m 1`
en orden. Antes de revertir #2785, hay que hacer `migrate:rollback --path` de su migración. El respaldo de
`mapared_cables` está en la misma carpeta.
