## 2026-12-05 14:05 — #2457 Plan de subida a producción del módulo Mapa de red (y lo terminado de Inventario)

> **SOLO DOCUMENTO.** Se armó con lectura del repo y de la base de **dev**. No se tocó producción (ni su base) ni se
> ejecutó nada allá. Todo comando marcado **[PROD · IRVING]** lo corre o lo aprueba Irving (o una sesión abierta
> directamente en `.108`). Sin nombres ni ids de clientes: solo cifras agregadas.
> Antes de cualquier **[PROD · IRVING]** que escriba: entrada previa en `docs/bitacora/` (regla permanente de CLAUDE.md).

### 0. Resumen en 10 líneas
1. Código: 19 migraciones nuevas desde la V1.117 (6 de Mapa de red, 3 de Inventario, 10 de otros módulos); todas aditivas.
2. Las banderas (`config/mapared.php`, `config/inventario.php`) nacen **apagadas**: subir el código no cambia lo que ve el personal.
3. Los **datos no viajan solos**: el dibujo del mapa (capas, cajas, equipos, conexiones) vive en la base de dev.
4. Recomendación para el dibujo: **llevar solo las tablas del mapa** con respaldo y validación, **no** volver a dibujar (≈6,500 capas).
5. Antes de ligar clientes: conciliar clientes dev↔prod (dev se cargó de prod el 10-nov; han pasado ~4 semanas).
6. Los comandos `--aplicar` de ligado/anotado **se niegan fuera de `APP_ENV=local`** → en prod hay que decidir cómo habilitarlos (§2.4).
7. Respaldo global = volcado completo de prod + respaldo del `.env` + etiqueta anterior; reversa = restaurar.
8. Ventana sugerida: fuera de horario de cobro, ≈ 3 h de trabajo activo más 1 semana de encendido escalonado de banderas.
9. Pasos que solo decide Irving: marcados con 🔒.
10. Al final: un único item **[RESPUESTA]** con las decisiones pendientes.

---

### 1. Qué viaja con el código

#### 1.1 Migraciones nuevas (desde la etiqueta V1.117; 19 en total)
Revisado: ninguna borra columnas, tablas ni datos en `up()` (los `dropIfExists`/`dropColumn` solo aparecen en `down()`);
todas tienen `down()`. Único `->change()` histórico: `create_mapared_catalogos_cable_conector_caja_tables` (`perdida_db`, ya publicada;
la señaló el guardrail #1018). **El `down()` está escrito pero solo se probó con la suite en `megaisp_test`; no se probó el rollback sobre una copia
de producción** (ver §5, ensayo).

Mapa de red (`app/Modules/Addons/MapaRed/migrations/`):
| Migración | Qué hace | Tipo |
|---|---|---|
| `2026_11_28_235000_create_mapared_ligados_automaticos_table` | registro de ligados automáticos (revertibles) | crea tabla |
| `2026_12_04_150000_create_mapared_ligado_registro_table` | registro por lote del ligado de clientes | crea tabla |
| `2026_12_04_200000_create_mapared_drops_table` | drop con coordenadas propias | crea tabla |
| `2026_12_04_200100_add_unidad_fibra_drop_inventario` | unidad «metro» y artículo de fibra drop en Inventario | agrega/siembra |
| `2026_12_04_210000_create_mapared_evidencias_table` | evidencias (fotos) de cajas y sites | crea tabla |
| `2026_12_04_230000_create_mapared_caja_info_table` | campos de Información de la caja de empalme | crea tabla |

Inventario (`database/migrations/`): `2026_12_04_210000_create_inventory_store_members_table` (miembros por almacén),
`2026_12_04_220000_add_work_order_id_to_inventory_movements` (columna nullable), `2026_12_05_180000_add_unidad_field_inventory_item_form` (campo de formulario).

Otros módulos que también viajan con el mismo salto (**no son de este plan**, pero entran al mismo `migrate`): CobranzaBlaster (2), CrmEmpresarial (1),
GestionRed (2: baja lógica de OLT + permiso), IA (5: base de conocimiento, chats, permisos y siembra). Irving debe saber que el `migrate` de la subida los trae.

> Nota: si producción **no está en la V1.117**, la lista real es mayor: las migraciones del Mapa de red desde el 2026-11-10
> (≈ 55 archivos en `MapaRed/migrations/`, ver §6.1) también faltarán. **Verificar primero** (§1.4).

#### 1.2 Pantallas y permisos nuevos
Pantallas: Mapa (barra nueva, árbol lateral, herramientas «Ruta de un cliente», «Ducto y túnel»), caja de empalme en vista Banderas, caja de servicio,
franja de drops, pestaña Evidencias (cajas y site), Catálogo de equipos, mediciones de potencia, reporte de merma por técnico (Inventario), miembros por almacén.
Permisos nuevos: se crean en sus propias migraciones, **solo `super-administrator` + `DESARROLLADOR`** (regla del proyecto). Los demás roles reciben a mano, en un paso aparte (🔒).
Tras migrar, por checkout con `CACHE_DRIVER=file`: `php artisan permission:cache-reset` en `/var/www/ClaudeMegaISP`.
**No** correr `permissions:sync-roles` a ciegas.

#### 1.3 Banderas (se agregan al `.env` de PROD; todas por defecto APAGADAS salvo las dos marcadas)
Convención: se cambian en `.env`, luego `php artisan config:clear && php artisan route:clear && php artisan queue:restart` (**sin** `config:cache` suelto; si se cachea: `php artisan config:auditar-env && php artisan config:cache`).
⚠️ Editar `.env` puede resetear el grupo a `meganet:meganet` y tumbar el sitio: tras editar, `ls -l .env` debe seguir mostrando grupo `www-data` y modo `640`; si no, `sudo chgrp www-data .env && sudo chmod 640 .env`.

Orden recomendado de encendido, **una por día o por bloque**, con revisión en pantalla (§7) entre una y otra. Reversa de todas = poner la clave en `false` (o quitarla) + los 3 comandos de limpieza.

| # | Clave `.env` | Qué activa | Default | Reversa |
|---|---|---|---|---|
| 1 | `MAPARED_BARRA_NUEVA=true` | barra nueva y árbol lateral | false | `=false` |
| 2 | `MAPARED_RUTAS_DOS_COLORES=true` | rutas con dos colores por tramo | false | `=false` |
| 3 | `MAPARED_CAJA_ZOOM=true` | acercar/alejar en cajas (#2456, aún en curso) | false | `=false` |
| 4 | `MAPARED_CAJA_IR_OTRO_EXTREMO=true` | botón «Ir al otro extremo» (#2455, en revisión) | false | `=false` |
| 5 | `MAPARED_CAJA_SERVICIO_VISTA_BANDERAS=true` | caja de servicio con la vista de la de empalme | false | `=false` |
| 6 | `MAPARED_FRANJA_DROPS_ENABLED=true` | franja de drops en la caja | false | `=false` |
| 7 | `MAPARED_AUTO_DROP=true` | crea el drop solo al ligar | false | `=false` (🔒, escribe datos) |
| 8 | `INVENTARIO_CANDADO_POR_NIVEL=true` | acceso por nivel en almacenes (solo **después** de cargar los miembros) | false | `=false` |
| 9 | `MAPARED_LIGADO_AUTOMATICO_NOMENCLATURA=true` | liga solo al guardar nomenclatura (🔒, escribe datos; **al final**, tras §2) | false | `=false` + `mapared:deshacer-ligados-automaticos --todos --aplicar` |

Ocultas a propósito (apagadas = oculto; **no encender**, salvo decisión): `MAPARED_CAJA_MOSTRAR_FUSIONES`, `…_MOSTRAR_SINCRONIZAR`, `…_MOSTRAR_PANELES_ENTRADA`,
`MAPARED_CAJA_SERVICIO_MOSTRAR_DERIVACION`, `MAPARED_BOTON_EMPALMES_ANTIGUO`, `MAPARED_REJILLAS_VISIBLES`.
Encendidas por default (comportamiento actual, no cambia nada): `MAPARED_ARBOL_ESQUELETO=true`, `INVENTARIO_VER_TODOS_CON_PERMISO_DE_PANTALLA=true`.
Constantes ópticas (`MAPARED_OPTICA_*`, `MAPARED_CAJA_PERDIDA_*`, `MAPARED_EMPALME_*`): dejar los defaults; **no** copiar el `.env` de dev (tiene claves de pruebas).
`MAPARED_FUENTE_OLT` (`smartolt` por default): confirmar que prod usa la misma fuente (🔒).
Tras cambiar banderas: nada se compila; el JS ya viaja en la versión (`npm run prod` lo hace el pipeline de `remote:deploy`).

#### 1.4 Verificaciones de solo lectura **[PROD · IRVING]** antes de empezar
```bash
cd /var/www/ClaudeMegaISP
git describe --tags --abbrev=0                       # versión instalada hoy
php artisan migrate:status | grep -i -c Pendiente     # pendientes antes de subir
mysql -e "SELECT COUNT(*) FROM migrations WHERE migration LIKE '%mapared%';" meganet_prod_claude
mysql -e "SELECT table_name, table_rows FROM information_schema.tables WHERE table_schema='meganet_prod_claude' AND table_name LIKE 'mapared\_%' ORDER BY 1;"
grep -c "^MAPARED_\|^INVENTARIO_" .env               # banderas que ya existen en prod
```
Guardar la salida en la bitácora previa: define si el salto es de 19 o de ~75 migraciones.

---

### 2. Qué NO viaja solo: los datos (comandos de conversión)

Todos viven en `app/Modules/Addons/MapaRed/Console/` y **simulan por defecto**; escriben solo con `--aplicar`.

#### 2.1 Comandos que corrieron en dev (referencia)
| Comando | Para qué | Reversa |
|---|---|---|
| `mapared:reclasificar-proyectos-a-red [--aplicar]` | mueve cajas de «Proyectos» a «Red» (crea `mapared_layers_respaldo_<fecha>`) | `--revertir=<tabla de respaldo>` |
| `mapared:conciliar-nomenclatura --csv=` | cruza catálogo `nomenclatures` contra cajas; solo reporte | n/a (lectura) |
| `mapared:nomenclatura-auditar`, `mapared:cajas-auditar`, `mapared:solo-proyectos-plan` | auditorías en solo lectura | n/a |
| `mapared:anotar-dueno-nomenclatura [--aplicar]` | anota dueño (`nomenclatures.mapared_layer_id`) | `--revertir=<registro JSON>` |
| `mapared:anotar-dueno-catalogo [--aplicar]` | anota dueño en el catálogo de los ya unidos al puerto correcto | `mapared:ligar-clientes-revertir {lote}` |
| `mapared:ligar-nomenclatura-cajas`, `mapared:ligar-nomenclatura [--aplicar --lote=N]` | liga cajas/clientes por nomenclatura, por lotes | `--revertir=<lote>` (archivo en `storage/app/mapared-ligado`) |
| `mapared:ligar-clientes-lotes [--aplicar --lote-tamano=10 --lote-numero=1]` | une clientes de asignación limpia con su puerto de caja; registra en `mapared_ligado_registro` | `mapared:ligar-clientes-revertir {lote}` |
| `mapared:deshacer-ligados-automaticos {--id= \| --cliente= \| --todos} [--aplicar]` | revierte ligados automáticos | (es la reversa) |
| `mapared:cajas-qr [--aplicar]` | asigna códigos QR a cajas | borrar columna `codigo_qr` de lo asignado (no hay comando; usar respaldo) |
| `mapared:entradas-cables-backfill`, `mapared:entradas-unir` | pone en orden entradas de cable de sites | respaldo |
| `mapared:disposicion-reconfigurar [--aplicar]` | recoloca equipos en rack | `--deshacer=<respaldo>` |
| `mapared:luz-esperada-vs-real`, `mapared:cadena-luz-auditar`, `mapared:validar-presupuesto-optico` | validación óptica, solo lectura | n/a |

Sin uso en prod: `mapared:clientes-ficticios` (datos falsos de pruebas) y `mapared:caja-prueba` — **no se corren en producción** (🔒 prohibido).
`mapared:backfill` e `mapared:importar-legacy` ya se corrieron en prod el 11-oct (ver `2026-10-11-mapared-backfill-prod.md`); **no repetir** sin bitácora.

#### 2.2 Secuencia en producción (cada comando que escriba, con bitácora previa) **[PROD · IRVING]**
1. **Respaldo previo** (§5.1) y `gzip -t` del archivo. Anotar ruta y tamaño.
2. **Simulación** (solo lectura), guardar salida en `storage/app/conciliacion-nomenclatura/`:
   ```bash
   php artisan mapared:conciliar-nomenclatura --csv=prod-2026-12.csv
   php artisan mapared:nomenclatura-auditar --ids=20
   php artisan mapared:ligar-clientes-lotes --lote-tamano=10 --lote-numero=1     # sin --aplicar: no escribe
   ```
3. Revisar el resultado en pantalla con quien conoce la red (cuántos elegibles, cuántos ambiguos, cuántos con clave repetida). Si los ambiguos pasan del 10 % del total, **parar** (criterio en §5.3). Comandos exactos de la ventana: **§10** (candado #2461).
4. **Lote chico (10)** con `--aplicar`, revisar los 10 en el mapa (§7), y solo entonces el siguiente lote (tamaño 10 → 25 → 50; tope 50 sin `--sin-tope`).
5. Anotar el id de lote que imprime cada `--aplicar`.
6. **Reversa de lo registrado:** `php artisan mapared:ligar-clientes-revertir {lote}` (solo deshace lo que dejó el comando, no pisa cambios posteriores) o, para ligados automáticos, `mapared:deshacer-ligados-automaticos --todos --aplicar`.

#### 2.3 Orden
Primero reclasificar cajas (§2.1 fila 1), luego anotar dueño, luego ligar clientes, y al final (si Irving lo decide) encender el ligado automático.

#### 2.4 ⚠️ Hallazgo: las guardas «solo dev» no protegen ni habilitan prod con claridad
`LigarClientesLotes`, `AnotarDuenoCatalogo` y `AnotarDuenoNomenclatura` exigen `app()->environment('local')`; `LigarNomenclatura` además rechaza bases que empiezan por `meganet_prod`.
CLAUDE.md dice que prod corre con `APP_ENV=local` (artefacto conocido) y la bitácora del 11-oct dice `APP_ENV=production`: **no coinciden**. Consecuencias:
- Si prod es `local`: las guardas **no frenan** una corrida accidental en prod (salvo la de `meganet_prod`).
- Si prod es `production`: `--aplicar` **no funciona** y habría que cambiar el código (decisión de diseño de Irving, 🔒).
**Resuelto en #2461 (§10):** prod es `APP_ENV=production` y no se cambia; los comandos escriben con un candado doble (variable temporal + confirmación escrita + respaldo verificado de menos de 60 min).

---

### 3. El dibujo del mapa que hoy existe solo en dev

#### 3.1 Inventario de tablas `mapared_*` en dev (filas aproximadas, `information_schema`)
| Grupo | Tablas (filas) | ¿Dato propio de dev? |
|---|---|---|
| Capas / dibujo | `layers` ≈ 6,540 · `layers_routes` ≈ 2,320 · `proyects` ≈ 1,800 · `layers_respaldo_*` ≈ 1,750 (respaldo de reclasificación, **no migrar**) | **Sí**: dibujo y reclasificación hechos en dev |
| Equipos y puertos | `devices` ≈ 9,690 · `devices_ports` ≈ 23,300 · `devices_ports_connections` ≈ 8,650 | Sí (parte viene de prod; parte editada en dev) |
| Fibra (espejo del modelo viejo) | `fibers` ≈ 19,100 · `fibers_cut` ≈ 5,840 · `cables` ≈ 250 · `hilos` ≈ 12,400 · `puertos` ≈ 10,760 | Sí/mixto (`cables`/`hilos`/`puertos` los creó el backfill del 11-oct en prod, ≈ 23,500 filas) |
| Cajas de empalme/servicio | `caja_empalmes` 9 · `caja_hilos` 48 · `caja_salidas` 8 · `caja_entradas` 2 · `caja_empalme_extremos` 18 · `asignaciones_hilo` 12 (+ historial ≈ 460) | **Sí**: solo dev (pruebas y trabajo de Mapa de red) |
| Sites | `site_info` 2 · `site_entradas` 2 · `site_entrada_cables` 5 · `rejillas` 1 | Sí (mínimo) |
| Historial | `historial` ≈ 1,930 | Sí (auditoría de dev) |
| Catálogos | `tipo_splitter` 14 · `tipo_caja` 3 · `tipo_conector` 3 · `tipos_site` 5 · `equipo_modelos` 8 · `equipo_puerto_plantillas` 10 · `material_precios` 11 | Catálogos sembrados por migración: **ya existen** donde corre `migrate` |
| Vacías en dev | drops, evidencias, caja_info, ligado_registro, ligados_automaticos, fotos, mediciones, etc. | Nada que migrar (se llenan de uso) |
| Clientes | `nomenclatures` ≈ 91,900 filas, ≈ 1,550 con dueño anotado | **Sí**: el dueño anotado en dev no existe en prod |

Lo que ya existe en prod (según bitácoras, **a confirmar con §1.4**): espejo del mapa (`devices`, `fibers`, `layers` viejas, creadas por la migración mirror) y las ≈ 23,500 filas de `cables/hilos/puertos` del backfill del 11-oct. **Es probable que `mapared_layers` de prod tenga menos capas que dev**: un ensayo previo mostró que una copia de agosto no la traía.

#### 3.2 Opciones
**A. Volver a dibujar en prod.** ≈ 6,500 capas, 9,700 equipos, 8,600 conexiones. Semanas de trabajo de campo/escritorio; pierde el historial y la reclasificación. **Descartada** salvo que prod ya tenga el dibujo equivalente.

**B. Llevar solo las tablas del mapa (recomendada).**
1. Congelar edición del mapa en dev y en prod durante la ventana.
2. `mysqldump` **de dev** solo de `mapared_*` (menos `*_respaldo_*`) y de `nomenclatures` (columna `mapared_layer_id`), con `--single-transaction`.
3. Restaurar **primero en una copia** de prod (`megaisp_dryrun`) y correr la validación (§7 + conteos §4).
4. Recién entonces en prod, con respaldo previo (§5.1), dentro de una transacción por grupo de tablas y con `FOREIGN_KEY_CHECKS` controlado.
5. Validar conteos y abrir el mapa (§7).
Riesgos: pisar edición hecha en prod desde el 10-nov; ids que ya existen en prod; FK hacia `clients`/`users` (los ids de dev y prod **no coinciden**: `created_by`/`updated_by` de capas, equipos y fotos apuntan a usuarios de dev) → hay que **reasignar o anular `created_by/updated_by`** antes de cargar. Es el punto más delicado.
Tiempo estimado: preparación y ensayo en copia 1 día; carga real ≈ 1 h; validación ≈ 1 h.

**C. Mixta.** Llevar solo capas/equipos/conexiones (dibujo) y volver a correr los comandos del §2 en prod para el ligado de clientes. Reduce dependencias con `clients`, pero el ligado necesita que el catálogo de prod esté conciliado (§4).

**Recomendación:** **C sobre el procedimiento de B**: cargar solo el dibujo con ensayo previo en copia, y **ligar clientes en prod con los comandos** (lotes, revertibles), no copiando `nomenclatures` de dev. La decisión es de Irving (🔒).

---

### 4. Diferencias dev ↔ prod y cómo conciliarlas antes de ligar
- Dev se cargó con la base de prod el **10-nov** (≈ 5,890 clientes; hoy ≈ 5,890 + altas de prueba). Prod siguió viva: altas, bajas, cambios de estado, pagos y nomenclatura nuevos desde entonces. Dev **no** tiene esos cambios.
- Dev tiene datos de pruebas y falsos que **no deben viajar**: clientes de ejemplo, cajas «ENSAYO», registros de `ligado_*` de prueba. (La base de dev se purgó una vez a 100 clientes y se volvió a cargar el 10-nov: confirmar que la purga no dejó restos.)
- Conciliación **[PROD · IRVING], solo lectura:**
  ```sql
  -- en prod: totales por estado (cifras agregadas)
  SELECT status, COUNT(*) FROM clients GROUP BY status;
  SELECT COUNT(*) FROM nomenclatures;
  SELECT COUNT(*) FROM mapared_layers; SELECT COUNT(*) FROM mapared_devices;
  ```
  Comparar contra los de dev (`clients` 5,891; `nomenclatures` ≈ 91,900). Diferencia de clientes > 2 % o de nomenclatura > 1 % = **parar** y reconciliar.
- El enlace cliente↔puerto se hace **por nomenclatura/clave de negocio**, **nunca por `clients.id` copiado** de dev.
- Las simulaciones del §2.2 paso 2 son la prueba real: reportan ambiguos y claves repetidas contra los datos reales de prod.

---

### 5. Respaldo y reversa global

#### 5.1 Qué se respalda (todo antes de tocar nada) **[PROD · IRVING]**
```bash
# 1. base completa de prod (ruta y gzip -t anotados en la bitácora previa)
mysqldump --single-transaction --routines --triggers meganet_prod_claude | gzip > /var/backups/mysql/prod-previo-subida-mapa-$(date +%Y%m%d%H%M).sql.gz
gzip -t /var/backups/mysql/prod-previo-subida-mapa-*.sql.gz && ls -l /var/backups/mysql/prod-previo-subida-mapa-*
# 2. solo las tablas del mapa y nomenclatures (restauración rápida y parcial)
mysqldump --single-transaction meganet_prod_claude $(mysql -N -e "SELECT GROUP_CONCAT(table_name SEPARATOR ' ') FROM information_schema.tables WHERE table_schema='meganet_prod_claude' AND (table_name LIKE 'mapared\_%' OR table_name='nomenclatures')") | gzip > /var/backups/mysql/prod-previo-mapa-tablas-$(date +%Y%m%d%H%M).sql.gz
# 3. .env y etiqueta actual
cp -p /var/www/ClaudeMegaISP/.env /home/<usuario>/respaldos/env.antes-subida-mapa && git -C /var/www/ClaudeMegaISP describe --tags --abbrev=0
```
Copiar el volcado fuera del servidor de prod (por ejemplo a dev, que alcanza prod por SSH); un respaldo que vive solo en el mismo disco no sirve si el disco falla.

#### 5.2 Cómo se restaura
- **Código:** `git checkout tags/<etiqueta anterior>` (el deploy ya hace rollback de código si falla).
- **Esquema:** `php artisan migrate:rollback --step=N` **solo** de las migraciones aditivas de este plan (N = las que reportó el deploy). No hay rollback automático de la BD en `remote:deploy`.
- **Datos del mapa:** restaurar `prod-previo-mapa-tablas-*.sql.gz` (rápido, parcial).
- **Todo:** restaurar `prod-previo-subida-mapa-*.sql.gz` (pierde lo capturado en prod después del respaldo: por eso la ventana va fuera de horario de captura).
- **Banderas:** `.env` en `false` + los 3 comandos de limpieza (segundos).

#### 5.3 Criterio para echar atrás (propuesta; 🔒 Irving ajusta)
Echar atrás **de inmediato** si: (a) falla login, facturación, cobro o permisos; (b) el `migrate` falla a medias; (c) conteos de `clients` o pagos cambian; (d) cualquier error 500 en pantallas **que no son** de Mapa de red/Inventario.
**Apagar la bandera y seguir** si el problema es solo visual o de una pantalla de Mapa de red/Inventario. **Parar el ligado** si las filas omitidas por choque o ambigüedad pasan del **5 % del lote** (el comando sale ≠ 0), y **revertir el lote** (el comando imprime la reversa exacta, no revierte solo) si un cliente Activo quedó sin nomenclatura o hay error de integridad (salida del splitter con dos conexiones, conexión a puerto inexistente, puerto de cliente con otro `client_id`) o se reporta un cliente afectado (criterio humano). Umbral de Irving, 5-dic.
Tiempos medibles: si el mapa tarda más del doble que en dev para abrir (§7), apagar la última bandera.

#### 5.4 Ensayo previo recomendado (no hecho)
El ensayo #1994 se hizo sobre una copia **incompleta** del 24-ago (sin `users`, `voip_*`, `mapared_layers`): no es concluyente y `megaisp_dryrun` aún tiene datos reales de agosto y cajas «ENSAYO».
Antes de la subida real: restaurar un respaldo **fresco y completo** de prod en `megaisp_dryrun` (solo en dev), correr `deploy:dry-run-migrations` y ensayar §2.2 y §3.2-B ahí. Medir tiempos reales de migración (las lentas ya conocidas: `reconstruye_roadmap_items_perdidos_item177` ≈ 65 s, `create_mapared_mirror_tables` ≈ 9.5 s). Luego **vaciar la copia** (tiene datos reales).

---

### 6. Dependencias

#### 6.1 Antes de subir (bloqueantes)
- Que **prod esté en una versión conocida** (§1.4) y, si está atrás, subir primero ese tramo por separado.
- Ensayo en copia fresca (§5.4) aprobado.
- `GRANT ALL ON megaisp_dryrun.*` vigente en el servidor de prod (si falta, el dry-run del deploy se omite con aviso y **no protege**).
- Cola de revisión de Mapa de red **sin items en conflicto** con lo que viaja. Estado al 5-dic en la Hoja de Ruta (clasificación propuesta, sujeta a la validación de Irving):
  - **Bloqueantes (cambian datos o esquema):** #2387/#2411 (caja_info), #2423/#2424/#2429/#2431 (drops), #2360/#2393/#2417 (evidencias, falta validar navegador y rendimiento), #2390/#2392/#2399/#2345/#2351 (ligado y dueño), #2374/#2375/#2447/#2448/#2451 (Inventario: miembros, unidad, merma).
  - **Con corrección abierta que conviene cerrar antes:** #2368/#2406/#2407/#2415 (pantalla en blanco al editar splitter y Deshacer de Banderas), #2413, #2452.
  - **Pueden quedar para después (detrás de bandera apagada):** #2366, #2367, #2436, #2438, #2439, #2440, #2441 (barra nueva y herramientas), #2455 (otro extremo), #2456 (zoom), #2432/#2435/#2453/#2454 (caja de servicio), #2458 (propuesta de borrar Fusiones).
  - **Inventario aún sin decisión:** #2373/#2376/#2449 (nivel C o B pendientes).
- Pruebas por archivo en `megaisp_test` sobre el árbol de la versión (no directorios): `RendimientoApiTest`, `CajaEmpalmesApiTest`, las de conexión cliente-puerto y las de permisos de Mostrador/Inventario.

#### 6.2 Se puede dejar para después
Barra nueva y herramientas, zoom, otro extremo, vista Banderas de caja de servicio, ligado automático, candado por nivel de Inventario, reporte de merma.
La subida mínima viable es: **código + migraciones + banderas apagadas + permisos solo para administradores**.

---

### 7. Verificación después de subir

#### 7.1 Revisión en pantalla (con un usuario administrador real, claro y oscuro)
1. `/login` y `/` cargan; ficha de un cliente abre (sin errores 500).
2. `/mapa-red`: carga con capas, árbol lateral y menú; no hay capas vacías. Contar nodos visibles contra lo esperado.
3. Abrir una caja de empalme: pestañas Información, Banderas, Evidencias; potencia visible; sin pantalla en blanco al editar un splitter.
4. Abrir una caja de servicio: se ve el cliente ligado; si la bandera 5 está encendida, vista Banderas.
5. Un cliente ligado: su ficha muestra la caja/puerto; el mapa lo muestra en el mismo puerto.
6. Inventario: lista de almacenes y artículos; el artículo de fibra drop aparece con unidad «metro».
7. Otro módulo cualquiera (cobranza, tickets) abre sin cambios: regresión.

#### 7.2 Qué medir
- Tiempo de carga de `/mapa-red` y de los endpoints medidos en `docs/bitacora/2026-11-11-item-1247.md`; correr `RendimientoApiTest` (en dev, contra `megaisp_test`) y comparar con la línea base. Si «después» > 2× la base, apagar la última bandera.
- Logs: `tail -n 200 /var/www/ClaudeMegaISP/storage/logs/laravel-*.log` buscando `mapared`, `SQLSTATE`, `Unknown column`; log del web server (5xx); `storage/logs/migration-guard.log` si aplica.
- `SELECT COUNT(*)` de `clients`, `payments` antes/después (deben ser idénticos o crecer por captura normal).

---

### 8. Ventana, responsables y tiempos

| Fase | Quién | Tiempo estimado | Decide |
|---|---|---|---|
| 0. Verificaciones §1.4 y conciliación §4 (solo lectura) | Irving o sesión en `.108` | 30 min | — |
| 1. Ensayo en copia fresca (§5.4) | CC en dev, con respaldo que entrega Irving | 1 día | 🔒 Irving aprueba el resultado |
| 2. Respaldo (§5.1) | Irving | 20–30 min | — |
| 3. Subida de código + `migrate` (botón «Buscar actualizaciones»; el deploy hace dry-run, `npm run prod`, migrate) | Irving | 30–60 min (según migraciones lentas) | 🔒 fecha y hora |
| 4. Permisos a roles distintos de admin | Irving | 15 min | 🔒 qué roles |
| 5. Carga del dibujo del mapa (§3.2 B/C) | Irving + CC (preparación) | 1–2 h | 🔒 vía A/B/C |
| 6. Simulaciones y lotes de ligado (§2.2) | Irving revisa; sesión en `.108` ejecuta | 2–3 h el primer día; resto en días siguientes | 🔒 cada `--aplicar` |
| 7. Banderas 1→9 una por una (§1.3) | Irving | 1 semana, ≈ 15 min por bandera | 🔒 cada una |
| 8. Verificación (§7) | Irving + técnico de planta externa | 1 h tras cada fase | 🔒 echar atrás (§5.3) |

**Ventana sugerida:** fin de semana o noche, **fuera** de las ventanas de cobro (`invoice:create-proformas` 03:00), de `backup_db:process` (02:00) y de la semana de pago de Talento. Fases 2–5 en una sola sesión de ≈ 3 h; ligado y banderas en los días siguientes.
Mantener el sitio sin «modo mantenimiento» **es un riesgo conocido**: el `migrate` largo muestra 500 crudo al usuario (pendiente del roadmap): avisar al personal antes.

---

### 9. Qué quedó sin decidir (se consolida en el item [RESPUESTA])
1. ¿Vía para el dibujo: A (redibujar), B (tablas del mapa) o C (dibujo + ligar con comandos)? Recomendación: C.
2. ¿Qué versión tiene prod hoy y cuántas migraciones del Mapa de red le faltan? (solo lo sabe quien mire prod).
3. ~~¿Cómo se habilitan los comandos `--aplicar` en prod?~~ **Decidido (Irving, 5-dic):** candado doble de #2461, sin cambiar `APP_ENV`; ver §10.
4. Criterio de «echar atrás» (§5.3) y umbral de ambiguos (10 %).
5. Qué roles reciben los permisos del Mapa de red/Inventario.
6. Qué items abiertos del §6.1 son bloqueantes.
7. Fecha/ventana.

### Cómo se verificó este documento
- Lectura: `config/mapared.php`, `config/inventario.php`, `Console/*.php`, migraciones (`up()` sin drops/truncate/delete, salvo el `->change()` histórico), bitácoras 2026-10-11, 11-20 (item 1937), 12-04 (V1.117).
- Conteos: `information_schema` y `COUNT(*)` en la base de **dev** (agregados). Producción no se consultó.
- Reversa de este item: borrar este archivo.

## 2026-12-05 14:27 — Actualización al integrar el plan a main de dev

- #2455 («Ir al otro extremo») y #2456 (zoom de cajas) ya están en main de dev (f938e31f9, 414d70490 y los ajustes afb841a47 y
  38e8045f4). Sus claves (`MAPARED_CAJA_IR_OTRO_EXTREMO`, `MAPARED_CAJA_ZOOM`) están encendidas **solo en el 80 de dev**; en la tabla §1.3
  siguen apagadas por defecto y su lugar en el orden de encendido no cambia.
- Lo que #2455 cambió fuera de su clave y por eso **sí** viaja encendido: la caja de servicio ahora también se cierra cuando el mapa la
  apaga (igual que la de empalme desde #2334). Efecto visible en prod: al iluminar la ruta de un cliente desde una caja de servicio, la
  caja se cierra y deja ver el mapa. Revisarlo en la verificación §7.1 punto 4.
- Las decisiones del §9 quedan en el item [RESPUESTA] #2459. Producción no se tocó.

## 2026-12-05 — #2461 Candado doble para `--aplicar` en producción (comandos exactos de la ventana)

### 10. Candado de producción de los comandos de datos del mapa
**Qué es.** Fuera de dev (`APP_ENV` distinto de `local`, o la base es de producción) ningún comando de datos del mapa escribe sin las tres llaves:
(a) `MAPARED_PERMITIR_APLICAR_PRODUCCION=true` en el `.env` (apagada por defecto); (b) `--confirmar-produccion="APLICAR EN PRODUCCION"`;
(c) un respaldo de las tablas que ese comando escribe, tomado con `mapared:respaldar-tablas` hace menos de 60 min (`MAPARED_APLICAR_RESPALDO_MINUTOS`), que se
verifica al momento (tamaño, sha256, `gzip -t`, misma base). Sin `--aplicar` todo es simulación y corre en cualquier entorno. En dev nada cambia.
Cada intento (negado, autorizado, aplicado) queda en `storage/logs/mapared-aplicar-produccion.log` y en `activity_log` (`log_name='mapared-aplicar'`), con
quién, cuándo, lote, filas tocadas y comando de reversa. Carga del dibujo (`mapared:backfill`, `mapared:importar-legacy`): en entorno protegido
sin `--aplicar` corren en simulación; `mapared:entradas-unir` sigue solo-dev; `mapared:clientes-ficticios` y `mapared:caja-prueba` solo con `--dry-run`.

**Ventana — en orden** **[PROD · IRVING, sesión abierta en `.108`; bitácora previa en `docs/bitacora/` antes del paso 2]**
```bash
# 0. Una vez: carpeta de respaldos (fuera del repo)
sudo mkdir -p /var/backups/megaisp-nomenclatura && sudo chown www-data:www-data /var/backups/megaisp-nomenclatura && sudo chmod 750 /var/backups/megaisp-nomenclatura
# 1. Respaldo completo de la base (§5.1) y gzip -t. Anotar ruta y tamaño.
# 2. Abrir la ventana: agregar al .env de PROD  MAPARED_PERMITIR_APLICAR_PRODUCCION=true  y
php artisan config:clear
# 3. Simulaciones (no escriben)
php artisan mapared:conciliar-nomenclatura --csv=prod-2026-12.csv
php artisan mapared:ligar-clientes-lotes --lote-tamano=20 --lote-numero=1
# 4. Respaldo de las tablas del comando (vale 60 min; repetir antes de cada lote si pasó el tiempo)
php artisan mapared:respaldar-tablas --para=mapared:ligar-clientes-lotes
# 5. Lote de 20 (cada lote lleva --lote-numero=1: los ya unidos dejan de ser elegibles)
php artisan mapared:ligar-clientes-lotes --lote-tamano=20 --lote-numero=1 --aplicar --confirmar-produccion="APLICAR EN PRODUCCION"
# 6. Revisar en el mapa (§7). Si el comando salió ≠ 0 por «REVERTIR», correr la reversa que imprimió:
php artisan mapared:ligar-clientes-revertir <lote> --confirmar-produccion="APLICAR EN PRODUCCION"
# 7. Lote de 50 (mismo patrón: respaldar-tablas si pasó la hora, simulación, --aplicar)
php artisan mapared:ligar-clientes-lotes --lote-tamano=50 --lote-numero=1 --aplicar --confirmar-produccion="APLICAR EN PRODUCCION"
# 8. El resto
php artisan mapared:ligar-clientes-lotes --lote-tamano=50 --lote-numero=1 --sin-tope --aplicar --confirmar-produccion="APLICAR EN PRODUCCION"
# 9. Dueño en el catálogo (después de ligar): respaldar y aplicar
php artisan mapared:respaldar-tablas --para=mapared:anotar-dueno-catalogo
php artisan mapared:anotar-dueno-catalogo --aplicar --confirmar-produccion="APLICAR EN PRODUCCION"
# 10. Cerrar la ventana (retiro, abajo)
```
Cualquier otro comando con candado (`reclasificar-proyectos-a-red`, `ligar-nomenclatura(-cajas)`, `anotar-dueno-nomenclatura`, `cajas-qr`,
`deshacer-ligados-automaticos`, `disposicion-reconfigurar`, `entradas-cables-backfill`, `backfill`, `importar-legacy`) sigue el mismo patrón:
`mapared:respaldar-tablas --para=<comando>` y luego el comando con `--aplicar --confirmar-produccion="APLICAR EN PRODUCCION"`.

**Umbrales (Irving).** `ligar-clientes-lotes` sale ≠ 0 y dice **PARAR** si lo omitido por choque o ambigüedad pasa del 5 % del lote; y dice **REVERTIR**
(con el comando exacto, sin revertir solo) si un cliente Activo del lote quedó sin nomenclatura o hay error de integridad. «Cliente afectado reportado» es criterio humano.

**Retiro (al terminar la ventana).** Quitar `MAPARED_PERMITIR_APLICAR_PRODUCCION` del `.env` de PROD (o ponerla en `false`) y `php artisan config:clear`.
Comprobación: repetir el comando del paso 5 y debe contestar «No se escribió nada… Falta la variable temporal». Los respaldos de `/var/backups/megaisp-nomenclatura`
se conservan hasta cerrar el período de revisión. Nada de esto toca `APP_ENV` ni el código de producción desde el circuito.

## 2026-12-05 18:30 — Actualización por #2467: procedimiento de carga del dibujo PROBADO en copia

- §3.2 (vía C sobre B) queda probada con `deploy/mapared/carga-dibujo.sh` (22 tablas, reemplazo por grupo en transacción, autoría por `login_user`, `client_id` de puertos anulado). Resultado en la copia: carga 27 s, reversa 34 s, `CHECKSUM TABLE` idéntico antes/después de revertir, clients/payments/users sin cambio.
- §5.4: la reversa del dibujo es `carga-dibujo.sh respaldar` (antes) y `revertir` (después), verificada con `checksum` + `diff`.
- Antes de cargar en prod hay que aplicar las migraciones pendientes (en la copia: 103, 2 min 4 s); el script no crea tablas.
- Pendiente: repetir con un volcado fresco de prod. Detalle y comandos en `docs/bitacora/2026-12-05-item-2467.md`.

---

## 2026-12-11 11:24 — Actualización por #2474/#2804: hueco de ediciones de prod y paso previo de la ventana

- **§3.2 (riesgo «pisar edición hecha en prod desde el 10-nov»):** el ensayo no lo cubre. El destino lleva el dibujo de dev y reemplaza las tablas `mapared_*` por grupo; lo que prod haya editado en su mapa después del 2026-11-10 se perdería.
- **§5 — paso previo de la ventana (corre Irving en prod, solo lectura + respaldo):** contar filas `mapared_*` creadas/editadas después de 2026-11-10 y respaldar esas tablas (§5.1, punto 2). **Si el conteo no es cero, la subida se detiene a decidir.**
- **Resultado del ensayo con la base de prod del 10-dic:** pendiente de #2803 (aún sin ejecutar). Detalle en `docs/bitacora/2026-12-11-item-2474.md`.

## 2026-12-11 19:11 — Resultado del ensayo (#2803) en §3.2/§5 (por #2804)

- Ensayo en copia de dev: carga 49.6 s, reversa 39.9 s, validación OK, checksum idéntico tras revertir, clients/payments/users sin cambio. Detalle: `docs/bitacora/2026-12-11-item-2803.md`.
- Sigue vigente el paso previo de la ventana (Irving en prod): contar filas `mapared_*` posteriores al 2026-11-10 y respaldarlas; si el conteo no es cero, la subida se detiene a decidir.
