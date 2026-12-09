## 2026-12-05 16:38 — #2457 Comandos de SOLO LECTURA para producción (decisión 2 de #2459, opción 1)

Irving eligió la opción 1 de la decisión 2 del item [RESPUESTA] #2459: saber la versión de producción y qué le falta con un bloque
de comandos de **solo lectura** que él o su equipo corre a mano en producción y pega de vuelta. Este documento solo trae el bloque:
**desde dev no se corrió nada contra producción.**

### Qué garantiza el bloque
- **No escribe ni cambia nada.**
  - Git solo con `describe`, `log` y `status`, este con `GIT_OPTIONAL_LOCKS=0` para que no reescriba el índice. Corre como el dueño del repositorio.
  - Artisan solo con `env` y `migrate:status`, como `www-data`: si Laravel anota algo en su log, el archivo sigue siendo de `www-data` y el sitio no pierde permisos.
  - MySQL abre cada sesión con `SET SESSION TRANSACTION READ ONLY`: cualquier escritura fallaría. Solo hay `SELECT` y `COUNT(*)`, que no bloquean tablas.
- **No muestra llaves ni datos de clientes.**
  - Del `.env` salen solo `APP_ENV` y los nombres de las claves `MAPARED_*` e `INVENTARIO_*`, cada una con su valor si es booleano. Cualquier otro valor se tapa.
  - De la base salen nombres de migraciones y tablas y conteos de filas; ninguna fila.
- Usa rutas absolutas, porque el shell de producción arranca en `/var/www/MEGANET`, que es obsoleto.

### El bloque (copiar completo, pegar de vuelta toda la salida)
```bash
# #2457 · Lectura de producción — SOLO LECTURA: no escribe, no cambia nada, no muestra llaves ni datos de clientes.
# Correr en el servidor de producción con un usuario que tenga sudo. Pegar de vuelta TODA la salida.
# Si su acceso a MySQL no es «sudo mysql», cambie solo la línea MYSQL= (la contraseña se teclea, nunca se pega aquí).
APP=/var/www/ClaudeMegaISP; DB=meganet_prod_claude; MYSQL="sudo mysql"
sudo -v && cd "$APP" || exit 1
GIT="sudo -u $(stat -c %U "$APP/.git") env GIT_OPTIONAL_LOCKS=0 git -C $APP"
echo "== 1. Versión desplegada"
$GIT describe --tags --always
$GIT log -1 --format='commit %h · %ci · %s'
echo "archivos con cambios locales sin commit: $($GIT status --porcelain --untracked-files=no | wc -l)"
echo "== 2. Entorno"
sudo grep -E '^APP_ENV=' "$APP/.env"
sudo -u www-data php artisan env
[ -f "$APP/bootstrap/cache/config.php" ] && echo "config CACHEADA (bootstrap/cache/config.php existe)" || echo "config sin caché"
echo "== 3. migrate:status (solo mapa de red, inventario y nomenclatura)"
ST=$(sudo -u www-data php artisan migrate:status)
echo "$ST" | grep -Ei 'mapared|inventor|nomenclat'
echo "pendientes en total: $(echo "$ST" | grep -cE '(Pending|Pendiente) *$')"
echo "== 4. Las 20 migraciones nuevas de dev (desde V1.117): ¿aplicadas en prod?"
$MYSQL -t "$DB" <<'SQL'
SET SESSION TRANSACTION READ ONLY;
SELECT MAX(batch) AS ultimo_lote, COUNT(*) AS migraciones_aplicadas FROM migrations;
SELECT x.migracion, IF(m.migration IS NULL, 'FALTA', CONCAT('aplicada (lote ', m.batch, ')')) AS estado
FROM (SELECT '2026_11_13_100000_create_crm_documentos_permissions' AS migracion
  UNION ALL SELECT '2026_11_26_200000_agrega_baja_logica_a_olts'
  UNION ALL SELECT '2026_11_26_200100_crea_permiso_baja_olts'
  UNION ALL SELECT '2026_11_28_235000_create_mapared_ligados_automaticos_table'
  UNION ALL SELECT '2026_12_03_100000_create_ia_base_conocimiento_tables'
  UNION ALL SELECT '2026_12_03_100100_create_ia_chats_tables'
  UNION ALL SELECT '2026_12_03_100200_add_permissions_ia_conocimiento'
  UNION ALL SELECT '2026_12_03_100300_sembrar_ia_padre_e_hijas'
  UNION ALL SELECT '2026_12_03_100400_encender_base_en_las_ias_que_conversan'
  UNION ALL SELECT '2026_12_04_120000_add_color_to_cobranza_campanas'
  UNION ALL SELECT '2026_12_04_150000_create_mapared_ligado_registro_table'
  UNION ALL SELECT '2026_12_04_180000_campanas_fijas_temporales_y_sandbox'
  UNION ALL SELECT '2026_12_04_200000_create_mapared_drops_table'
  UNION ALL SELECT '2026_12_04_200100_add_unidad_fibra_drop_inventario'
  UNION ALL SELECT '2026_12_04_210000_create_inventory_store_members_table'
  UNION ALL SELECT '2026_12_04_210000_create_mapared_evidencias_table'
  UNION ALL SELECT '2026_12_04_220000_add_work_order_id_to_inventory_movements'
  UNION ALL SELECT '2026_12_04_230000_create_mapared_caja_info_table'
  UNION ALL SELECT '2026_12_05_090000_crea_tipos_habilitar_caja_y_montaje_de_fibra'
  UNION ALL SELECT '2026_12_05_180000_add_unidad_field_inventory_item_form') x
LEFT JOIN migrations m ON m.migration = x.migracion ORDER BY x.migracion;
SELECT migration, batch FROM migrations WHERE migration REGEXP 'mapared|inventor|nomenclat' ORDER BY migration;
SQL
echo "== 5. Tablas que nombra el plan: ¿existen en prod?"
$MYSQL -t "$DB" <<'SQL'
SET SESSION TRANSACTION READ ONLY;
SELECT x.tabla, IF(t.table_name IS NULL, 'NO EXISTE', 'existe') AS estado
FROM (SELECT 'mapared_layers' AS tabla UNION ALL SELECT 'mapared_layers_routes' UNION ALL SELECT 'mapared_proyects'
  UNION ALL SELECT 'mapared_devices' UNION ALL SELECT 'mapared_devices_ports' UNION ALL SELECT 'mapared_devices_ports_connections'
  UNION ALL SELECT 'mapared_fibers' UNION ALL SELECT 'mapared_fibers_cut' UNION ALL SELECT 'mapared_cables'
  UNION ALL SELECT 'mapared_hilos' UNION ALL SELECT 'mapared_puertos' UNION ALL SELECT 'mapared_caja_empalmes'
  UNION ALL SELECT 'mapared_caja_hilos' UNION ALL SELECT 'mapared_caja_salidas' UNION ALL SELECT 'mapared_caja_entradas'
  UNION ALL SELECT 'mapared_caja_empalme_extremos' UNION ALL SELECT 'mapared_caja_splitters' UNION ALL SELECT 'mapared_caja_troncales'
  UNION ALL SELECT 'mapared_asignaciones_hilo' UNION ALL SELECT 'mapared_asignaciones_hilo_historial' UNION ALL SELECT 'mapared_site_info'
  UNION ALL SELECT 'mapared_site_entradas' UNION ALL SELECT 'mapared_site_entrada_cables' UNION ALL SELECT 'mapared_rejillas'
  UNION ALL SELECT 'mapared_historial' UNION ALL SELECT 'mapared_tipo_splitter' UNION ALL SELECT 'mapared_tipo_caja'
  UNION ALL SELECT 'mapared_tipo_conector' UNION ALL SELECT 'mapared_tipos_site' UNION ALL SELECT 'mapared_equipo_modelos'
  UNION ALL SELECT 'mapared_equipo_puerto_plantillas' UNION ALL SELECT 'mapared_material_precios' UNION ALL SELECT 'mapared_drops'
  UNION ALL SELECT 'mapared_evidencias' UNION ALL SELECT 'mapared_caja_info' UNION ALL SELECT 'mapared_ligado_registro'
  UNION ALL SELECT 'mapared_ligados_automaticos' UNION ALL SELECT 'mapared_fotos' UNION ALL SELECT 'mapared_mediciones_potencia'
  UNION ALL SELECT 'nomenclatures' UNION ALL SELECT 'inventory_stores' UNION ALL SELECT 'inventory_items'
  UNION ALL SELECT 'inventory_movements' UNION ALL SELECT 'inventory_store_members') x
LEFT JOIN information_schema.tables t ON t.table_schema = DATABASE() AND t.table_name = x.tabla
ORDER BY (t.table_name IS NULL) DESC, x.tabla;
SQL
echo "== 6. Filas exactas de cada tabla del mapa, inventario y nomenclatura que existe en prod"
$MYSQL -N "$DB" <<'SQL' | ( echo 'SET SESSION TRANSACTION READ ONLY;'; cat ) | $MYSQL -t "$DB"
SET SESSION TRANSACTION READ ONLY;
SET SESSION group_concat_max_len = 1000000;
SELECT IFNULL(CONCAT(GROUP_CONCAT(CONCAT('SELECT ''', table_name, ''' AS tabla, COUNT(*) AS filas FROM ', CHAR(96), table_name, CHAR(96))
  ORDER BY table_name SEPARATOR ' UNION ALL '), ';'), 'SELECT ''ninguna tabla'' AS tabla;')
FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
  AND (table_name LIKE 'mapared\_%' OR table_name LIKE 'inventor%' OR table_name LIKE 'nomenclat%');
SQL
echo "== 7. Claves MAPARED_* e INVENTARIO_* del .env (solo nombre y valor booleano)"
sudo grep -E '^(MAPARED|INVENTARIO)_[A-Z0-9_]*=' "$APP/.env" | tr -d "\"' \r" \
  | awk -F= '{v=tolower($2); if (v ~ /^(true|false|0|1|on|off|yes|no)?$/) print $1"="v; else print $1"=<no booleano: no se muestra>"}'
echo "== fin"
```

### Qué migraciones de dev faltarían en producción (contadas con git en dev, sin consultar producción)
Hoy, 5-dic, main de dev tiene **20 migraciones** que no existen en la etiqueta `V1.117-04.12.2026` y **19** que no existen en
`V1.118-05.12.2026`. La diferencia es una sola, de Talento: `2026_12_05_090000_crea_tipos_habilitar_caja_y_montaje_de_fibra`, que ya viaja en la V1.118.
- **Si producción está en la V1.118: faltan 19.** Corrección al plan: el §1.1 dice «desde V1.117; 19». Desde la V1.117 son 20, porque esa cuenta no tenía la de Talento.
- Si producción está en la V1.117: faltan 20.
- Si está en una versión anterior: faltan más (nota del §1.1 del plan). Las secciones 3 y 4 de la salida lo dirán.

| Módulo | Migraciones | Qué hacen |
|---|---|---|
| Mapa de red (6) | `2026_11_28_235000_create_mapared_ligados_automaticos_table` · `2026_12_04_150000_create_mapared_ligado_registro_table` · `2026_12_04_200000_create_mapared_drops_table` · `2026_12_04_200100_add_unidad_fibra_drop_inventario` · `2026_12_04_210000_create_mapared_evidencias_table` · `2026_12_04_230000_create_mapared_caja_info_table` | crean tablas nuevas; una agrega la unidad «metro» y el artículo de fibra drop |
| Inventario (3) | `2026_12_04_210000_create_inventory_store_members_table` · `2026_12_04_220000_add_work_order_id_to_inventory_movements` · `2026_12_05_180000_add_unidad_field_inventory_item_form` | tabla de miembros por almacén, columna opcional, campo de formulario |
| Otros módulos que viajan en el mismo `migrate` (10) | CobranzaBlaster 2 · CrmEmpresarial 1 · GestionRed 2 · IA 5 | no son de este plan, pero entran en la misma subida |
| Talento (1, solo si prod está en la V1.117) | `2026_12_05_090000_crea_tipos_habilitar_caja_y_montaje_de_fibra` | tipos de planta externa |

Lo terminado hoy (#2455, #2456 y #2460) no trae migraciones: es código y claves del `.env`. La clave de #2460, `MAPARED_CAJA_MOSTRAR_EQUIPOS`, nace visible por defecto, así que en producción no cambia nada hasta que alguien la apague.

### Cómo se leerá la salida
- **1 y 2:** versión y `APP_ENV`. Esto contesta también la parte de la decisión 3 sobre con qué `APP_ENV` corre producción.
- **3 y 4:** qué falta exactamente, contra la lista de arriba.
- **5 y 6:** qué tablas y cuántas filas hay. Así se decide cómo cargar el dibujo (decisión 1 = C) y se ve si el respaldo del 11-oct sigue ahí.
- **7:** qué claves ya existen en producción.

Con la salida se actualiza el §1.1 del plan y se cierra la decisión 2 en #2459.

### Cómo se verificó
- Lista de migraciones: `git diff --name-only --diff-filter=A <etiqueta> main` en dev, para las dos etiquetas.
- Nombres de tablas: `information_schema` de la base de **dev**.
- El bloque no se ejecutó contra producción.
- Reversa de este item: borrar este archivo.
