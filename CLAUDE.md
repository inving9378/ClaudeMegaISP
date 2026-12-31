# CLAUDE.md

Guía de contexto para Claude Code en este repositorio. Leer antes de explorar.

> Desde #1372 (2026-11-12) aquí van solo las reglas que deben llegar cargadas a cada sesión. El detalle
> e histórico vive en `docs/claude-md/` y el mapa técnico en `docs/contexto/` (índice al final:
> «Detalle fuera de este archivo»). Antes de tocar un tema, leer su archivo.

---

## ⭐ REGLA PERMANENTE — Bitácora de sesiones (los cortes de internet borran reportes)

Al **cerrar cualquier tarea grande**, además del reporte en pantalla, **escribir el reporte en
un archivo PROPIO**:

```
docs/bitacora/<YYYY-MM-DD>-item-<id>.md
```

Un archivo por item. Dentro, el mismo formato de siempre: `## YYYY-MM-DD HH:MM — <título>`,
y **APPEND** si se vuelve a trabajar el mismo item el mismo día. Esto sobrevive a los cortes
de conexión, que es para lo que existe la regla.

**⚠️ CAMBIO 2026-09-10 — ya NO se escribe en `docs/bitacora-sesiones.md`.** Ese archivo era
uno solo, común a todas las ramas: con varias terminales trabajando en paralelo, *cada* rama
lo tocaba y *cada* merge conflictuaba ahí. Un archivo nuevo por item **no conflictúa nunca**,
porque ninguna otra rama lo tiene.

De paso queda mejor organizado: buscar qué pasó con un item es abrir su archivo, no recorrer
un log común de 4,200 líneas y 126 entradas.

**El histórico se conserva.** `docs/bitacora-sesiones.md` queda como está y no se migra ni se
borra: lo escrito hasta el 2026-09-10 sigue ahí y se sigue consultando. Solo se deja de
escribir en él.

Si el trabajo no tiene item del roadmap, usar un slug descriptivo en su lugar:
`docs/bitacora/2026-09-10-auditoria-asterisk.md`.

---

## ⭐ REGLA PERMANENTE — Ninguna escritura manual en producción sin bitácora PREVIA

Toda escritura manual en producción (backfill, import, `UPDATE`/`DELETE` masivo, cualquier
comando que modifique datos fuera del flujo normal de la app) **exige una entrada en
`docs/bitacora/` ANTES de ejecutarse** — no después: qué comando, contra qué base de datos, qué
respaldo se tomó antes, y quién lo corre.

**Por qué:** incidente real del 2026-10-11 — un `mapared:backfill` se corrió contra
`meganet_prod_claude` (producción) creando ~23,500 filas reales (`mapared_cables`/`hilos`/
`puertos`), con buen criterio técnico (dos respaldos tomados antes de escribir), pero sin
ninguna bitácora, commit ni registro de quién lo hizo. El dato en sí resultó de bajo riesgo (no
tocó dinero ni autenticación, y `mapared_layers` —la fuente— quedó intacta), pero durante horas
no hubo forma de distinguir "trabajo legítimo sin documentar" de "intrusión" — tuvo que
reconstruirse todo a posteriori por evidencia de archivos y timestamps. **A Irving nunca se le
había preguntado directamente** (un compañero de equipo había supuesto que fue él, por
eliminación, sin confirmación de primera mano) — ya se le preguntó y se reporta que lo dio por
suyo, aunque sigue sin existir un mensaje/commit directo de él que lo pruebe.

En el camino de la investigación (auth.log/nginx/binlog con acceso root) se encontraron además
**dos huecos reales de seguridad sin relación con el backfill**, ya corregidos: un vhost legacy
(`megaisp-8090`, apuntando a OTRA base de producción, `meganet_prod`) quedó expuesto a internet
~21 h, y MySQL escuchaba en todas las interfaces con un usuario que aceptaba conexión desde
cualquier host. Ninguno de los dos tuvo explotación real (confirmado con los logs completos), pero
ambos se cerraron el mismo día. Detalle completo en
`docs/bitacora/2026-10-11-mapared-backfill-prod.md`.

---

## 🔒 REGLAS DURAS — entornos, git, caché, autenticación, permisos, fechas, producción y guardrails

> Vienen de `CONTEXTO-MEGAISP.md` §0 y §1. Ese archivo se cargaba por un hook que lo cortaba a 2 KB
> y casi nada llegaba. Aquí se cargan completas. Corregidas el 2026-11-12 (#1372): contraseñas,
> `@can`, alcance dev→prod y `permissions:sync-roles`. Cada corrección dice por qué.

### Entornos (memorizar — nunca asumir)

| Entorno | Host LAN | Host pública | Ruta | Base de datos | APP_ENV |
|---|---|---|---|---|---|
| **DEV** | 192.168.105.11 | 38.123.192.199 | `/var/www/megaisp` | `megaisp` | local |
| **PROD** | 192.168.105.108 | 38.123.192.198 | `/var/www/ClaudeMegaISP` | `meganet_prod_claude` | local* |
| PROD legacy | 192.168.105.108 | .198 | `/var/www/MEGANET` | `meganet_prod` | local* |

- *La `.198` es la IP pública de PROD; la LAN es `.108`. El shell de prod arranca
  en `/var/www/MEGANET` (obsoleto) → **usar rutas absolutas**.
- `APP_ENV=local` en prod es un artefacto conocido; la BD es la que manda.
- **DEV SÍ alcanza a PROD por red.** Corregido el 2026-11-12: antes decía «los dos VMs NO se alcanzan;
  desde `.11` no se llega a prod». Desde `.11` responden `192.168.105.108:22` y
  `http://192.168.105.108/login` (verificado el 2026-10-26).
  El aislamiento NO es de red, es de conducta:
  - desde dev no se escribe en prod, no se despliega ni se hace push sin visto bueno de Irving;
  - lo que haya que correr en prod lo corre Irving o una sesión abierta DIRECTAMENTE en `.108`.
- **IDs de usuario dev y prod NUNCA coinciden.** Resolver por `login_user`/`email`,
  jamás por un ID copiado de dev. (Ej.: id=8 en dev es Irving; en prod es un cliente.)

### Reglas

- Git: `add` selectivo archivo por archivo. **NUNCA `-A` ni `.`** (hubo exposición
  de credenciales). Commit por sub-paso, mensajes en español.
- Git (agregado en #1372):
  - una rama por cambio;
  - antes de mergear en `/var/www/megaisp`, comprobar que `git branch --show-current` sea `main`;
  - el repo de GitHub es PÚBLICO: nada de datos de clientes reales ni secretos en código, pruebas ni docs.
- **NUNCA `migrate:fresh`** en ninguna BD no desechable. Solo migraciones aditivas.
- Passwords: `App\Services\Security\PasswordService`, que es híbrido:
  - `check()` acepta bcrypt y el legacy `base64_encode`;
  - `make()` escribe bcrypt;
  - el login re-hashea al entrar (`needsRehash`).

  Nunca comparar ni escribir base64 a mano. Login por `login_user`, NO `email`.
  Corregido el 2026-11-12: antes decía «Passwords: base64, NO bcrypt», y el código ya usa
  `PasswordService` en `Core/Auth/Controllers/LoginController.php`.
- Blade: `@can()` SÍ funciona, porque Spatie lo conecta al Gate. Hoy se usa en 3 vistas; el resto usa
  `@if(auth()->user()->can('x'))`, que también vale. Si uno falla, revisar que el permiso exista y
  la caché (`permission:cache-reset`), no la directiva.
  Corregido el 2026-11-12: antes decía «NUNCA `@can()`». Se probó con `Blade::render`: con un
  permiso que el usuario tiene da «sí»; con uno inexistente, «no».
- Permisos Spatie son **aditivos**: `givePermissionTo`, NUNCA `syncRoles`/
  `syncPermissions` para AGREGAR (footgun: borra roles existentes). Nuevos permisos
  → `super-administrator` + `DESARROLLADOR` (todos), demás roles solo `.view`.
  El permiso nuevo se asigna en su propia migración. `php artisan permissions:sync-roles` NO se
  corre a ciegas: el 10-nov habría repartido 3 permisos que se dejaron sin asignar a propósito.
  Corregido el 2026-11-12: antes decía «correr sync-roles tras registrar permisos nuevos».
  Con `CACHE_DRIVER=file` la caché de permisos es por checkout: tras una migración que crea
  permisos, correr `php artisan permission:cache-reset` en `/var/www/megaisp`.
- Caché: tras cambios en Blade/config → `view:clear && config:clear && route:clear`, y cerrar con
  `queue:restart`. **`config:cache` SÓLO detrás de su candado**: `php artisan config:auditar-env &&
  php artisan config:cache` — el comando devuelve exit 1 si queda una llamada a `env()` en runtime
  fuera de `config/` (con la config cacheada, Laravel no lee el `.env` y esas llamadas dan null).
  Esta línea decía "SIEMPRE cerrar con `config:cache`" y contradecía al código en el punto exacto
  del que depende que el circuito llame a Claude — ver CLAUDE.md, item #790.
- **Paso 0 read-only** antes de escribir. Diff → OK de Irving por sub-paso.
- Toda deuda/bug/decisión diferida → registrar en Hoja de Ruta INMEDIATAMENTE.
- Fechas legacy (`payment_date`, `document_date`) son VARCHAR `DD/MM/YYYY` →
  usar `COALESCE(STR_TO_DATE(col,'%d/%m/%Y'), ...)`, nunca comparar como string.
- Frontend: Vue 3 + Quasar UMD sobre Blade (excepción: Flotas usa Bootstrap 5).
  SPA vía `spa-nav.js` (fetch-then-swap); respetar `data-spa-skip` y la blacklist.
  Vue monta ANTES del `pushState`: al leer estado de la página usar `currentSearch()` y
  `currentHistoryState()` (`hook/comunValues.js`), nunca `location.search`/`history.state` directo.
  Estado de un listado que sobrevive a atrás y F5: `hook/useTableUrlState.js` (el término de
  búsqueda nunca en la URL, #9990815).
- No compilar APKs ni builds pesados en el servidor (disco cerca de capacidad).
- **La suite de pruebas corre SÓLO contra `megaisp_test`** (o `:memory:`). `Tests\TestCase::setUp()`
  hace `migrate:fresh --seed`, así que apuntarla a la base de la app la vacía — pasó el 22-ago y
  otra vez el 25-ago. Ya no es una convención: `tests/GuardBaseDePruebas.php` detiene la suite si la
  base no termina en `_test`, y `deploy/circuito/guard-bd-pruebas.sh` impide que una terminal
  arranque en un árbol no apto. Ver §10.
- Nada de clientes reales (#1051): ni nombres, ids, IPs públicas, VLAN o routers reales en código, pruebas,
  seeders, docs ni mensajes de commit; usar datos inventados. La lista de términos NO está en el repo: vive en
  `~/.config/megaisp/terminos-reales.txt` y la lee el hook `.githooks/pre-commit` (bloquea sin imprimir el término).
- phpunit (agregado en #1372): correr solo archivos propios, por nombre, nunca un directorio. En
  #529 un directorio trajo una prueba ajena con `RefreshDatabase` que dejó `megaisp_test` a medias.
  El «§10» de arriba ahora es `docs/contexto/10-candados-incidente-25-ago.md`.

## 🔁 CIRCUITO DE MEJORA CONTINUA

Ciclo de mejora entre **Claude Code (local, esta red)** y **Claude Cowork (nube de Anthropic, externo)**:
1. Claude Code **audita** el sistema y **llena la Hoja de Ruta** (`roadmap_items`) con hallazgos +
   `prompt_para_claude` (plan por fases).
2. Claude Cowork **revisa** vía `GET/POST /api/roadmap-externo/{token}` (sin login, token en `.env`):
   ajusta `nivel_riesgo` y pone `estado_aprobacion`.
3. Claude Code **ejecuta solo lo aprobado**.

**Niveles de riesgo:** `A` seguro (aditivo/reversible, NO toca dinero/permisos/auth/producción) ·
`B` requiere confirmación de Irving · `C` decisión de diseño exclusiva de Irving.
Ante la duda, elegir el nivel **más restrictivo**.

**Reglas de ejecución:**
- **Modo automático SOLO** si `estado_aprobacion = aprobado_claude` **Y** `nivel_riesgo = A`.
- **Nivel B**: solo en sesión con Irving confirmando. **Nivel C**: jamás sin decisión de Irving.
- ⚠️ **ACTUALIZACIÓN 2026-08-04 (#507) — el AUTOPILOT modifica las dos reglas de arriba.** Decisión
  explícita de Irving (máxima autonomía): el autopilot puede decidir **hasta nivel C** por su cuenta,
  pero **solo** si el brief del Revisor trae, para la opción recomendada, `confianza: "alta"` **y**
  `reversible: true` **explícitos**, y ninguna pregunta marcada `requiere_irving`. Todo lo demás
  —irreversible, sin el dato, o rotulado `[BLOCKED-]`/`[PARKED-]`— **sigue yendo a su bandeja**.
  Configurable sin redeploy en `config/circuito.php` → `autopilot.*` (`max_nivel` = `C`);
  bajarlo a `B` o `A`, o `autopilot.enabled = false`, restaura el comportamiento anterior.
  El **kill switch** (`circuito_pausado`, botón de la Torre) sigue frenando todo. Ver `docs/contexto/08-circuito.md` (antes `CONTEXTO-MEGAISP.md` §8).
- Al trabajar un item: `estado_aprobacion = en_progreso` al arrancar → `completado` al cerrar,
  **con el hash del commit referenciado en el item** (campo `log` o `comentarios_claude`).

**Infra:** módulo `Roadmap` (`app/Modules/Addons/Roadmap/`), tabla `roadmap_items` (campos del circuito
en migración `2026_07_08_210000`). Manual de criterios servido en el GET = `docs/manual-criterios-circuito.md`
+ este CLAUDE.md anexado vivo. Tokens en `.env` (`ROADMAP_EXTERNAL_READ_TOKEN`/`WRITE_TOKEN`), auditoría en
`storage/logs/roadmap-externo-*.log`.

---

## REGLAS PARA AHORRAR TOKENS

- NO explorar directorios completos sin necesidad
- NO leer archivos que no sean directamente relevantes
- Usar rutas absolutas directamente sin buscar
- Si el archivo ya fue mencionado antes, ir directo a él
- Confirmar cambios con diff, no leyendo el archivo completo
- Para cambios pequeños: Edit directo, no Read+Write
- Máximo 2-3 bash commands por paso, no 10 pasos para algo simple

---

## PROYECTO ACTIVO

- **Path:** `/var/www/megaisp`
- **URL:** `http://192.168.105.11` (puerto 80)
- **Stack:** Laravel 10 + Vue 3 + Quasar + MySQL
- **Compilación frontend:** `npm run dev` (Laravel Mix/Webpack)
- `/var/www/MEGANET` era árbol de pruebas — vhost deshabilitado, puerto 8080 no responde. **No tocar.**

**MegaISP / Meganet Telecomunicaciones** — sistema de gestión para ISP. Maneja clientes, facturación, CRM, planes (Internet, VoIP, Custom, Bundle), integración MikroTik, gestión OLT/ONU, mapeo de red de fibra, tickets, inventario, vendedores/comisiones y agendamiento. Codebase y UI en **español**.

---

## ARQUITECTURA

### Módulos
- Módulos en: `app/Modules/`
- Namespace: `App\Modules\...`
- Layout principal: `app/Modules/Core/Layout/views/master.blade.php`
- Sidebar: `app/Modules/Core/Layout/views/sidebar.blade.php`
  - Blade con `@can`/`@hasanyrole` — **NO es Vue ni API**
  - **Híbrido desde el item #44 → #68:** hay bloques hardcodeados (los módulos
    viejos, listados en `$sidebarHardcoded` dentro del blade) **y** un bloque
    **dinámico** (`sidebar.blade.php:195-254`) que renderiza bajo el título
    "Módulos" todo addon activo que declare `menu[]` en su `module.json`.
    `SidebarComposer` lo inyecta como `$addonMenuItems = ModuleRegistry::getMenu()`,
    filtrado por permiso, con sus `children`.
  - **Para agregar un addon NUEVO: declarar `menu[]` en `module.json` y ya.**
    NO se toca el Blade. (Editarlo a mano solo aplica a los módulos que siguen
    en `$sidebarHardcoded`; migrar uno = borrar su bloque y sacarlo de esa lista.)
  - Tarjeta en `/admin/administracion`: declarar `admin_cards[]` en `module.json`
    (también declarativo, lo consume `AdminPanelController::cards()`).

### Autenticación
- Login field: `login_user` (**NO** es `email`)
- Passwords: `App\Services\Security\PasswordService` (híbrido): acepta bcrypt y el legacy `base64_encode`, escribe bcrypt (corregido 2026-11-12, #1372; ver «REGLAS DURAS»)
- Usuario admin: una cuenta con rol `DESARROLLADOR` (no se publica su login ni su id: el repo es público y los ids cambian entre entornos y con cada carga de prod)

### Backend layout
- `app/Http/Controllers/Module/<Domain>/` — controllers por módulo de negocio
- `app/Http/Repository/` — capa repositorio sobre Eloquent
- `app/Services/` — servicios de dominio pesados
- `app/Http/Traits/` y `app/Http/Traits/Models/` — comportamiento compartido de modelos
- `app/Models/BaseModel.php` — todos los modelos extienden este; auto-stamp `created_by`/`updated_by`

### Rutas y permisos
- `routes/web.php` (~1750 líneas) — casi todas las rutas dentro de `middleware => ['auth', 'check_route_permission']`
- `CheckRoutePermission` middleware — controla autorización por URL usando spatie/laravel-permission
- `PUBLIC_ROUTES` — whitelist de rutas que saltan permisos (imágenes, lookups de ayuda)
- Frontend: Vuex store carga permisos via `GET /permissions-auth` en boot, directiva `v-hasPermission`

### Frontend
- **Un solo app Vue**. Desde el 2026-12-21 `resources/js/app.js` solo trae el núcleo (barra superior,
  Datatable, Message, Breadcrumb); las pantallas de cada módulo se registran en su archivo de
  `resources/js/registro/<modulo>.js` y se descargan bajo demanda (`public/js/modulos/<modulo>.<huella>.js`),
  solo en las páginas que las usan. Antes todo iba en un `app.js` de 20.9 MB que cada pantalla bajaba completo.
- Blade en `resources/views/meganet/` usa tags kebab-case dentro de `<div id="init-vue">`
- Quasar se importa de `public/plugins/quasar/js/quasar.umd.prod` (no npm) y va dentro de app.js. Desde el 2026-12-29
  (#3432/#3435) Vue, Quasar y jQuery tienen una sola copia en la página:
  - `window.Quasar` es la copia de app.js: la publica `resources/js/quasarGlobal.js`, que es su primer import;
  - el layout ya no carga `vue.global` ni `quasar.umd` sueltos;
  - jQuery es la suelta del layout (`assets/libs/jquery`, 3.6.0) y carga ANTES de app.js;
  - `webpack.mix.js` declara `jquery` como externo, así que todo `require("jquery")` usa esa misma copia.

  Si un `require("jquery")` revienta con «jQuery is not defined», la página no cargó la suelta antes que el paquete.
- Iconos: FontAwesome v5
- Mix compila `resources/js/app.js` → `public/js/app.js`
- Al agregar componente Vue: crear `.vue` + una línea en `resources/js/registro/<modulo>.js` (`raiz` si la
  página Blade lo usa como etiqueta; `globales` si lo usa otro componente por dentro, como las pestañas
  de la ficha). **No importarlo en `app.js`**: lo metería otra vez en el archivo que bajan todas las páginas.
  Marketing registra lo suyo en `resources/js/components/module/marketing/registrar.js`.
- Estilos que usan varias páginas: en un `.css` que **importa cada página** (`cobranza/campanas.css`,
  `ia/conocimiento/ia-kit.css`). Un `<style>` sin scope de otra página no le llega: cada una baja solo lo suyo.
- Librerías viejas de jQuery y globales (select2, bootstrap-multiselect, CKEditor 5, ApexCharts global,
  daterangepicker): desde el 2026-12-21 no salen en cada pantalla. El componente que las usa las pide con
  `await cargarLibreria("select2")` (`resources/js/helpers/librerias.js`), que trae también su CSS. Desde el 22-dic
  la tabla `packages` ya no da esos CSS (Choices: `cargarEstilos("choices")`; toastr va en `bootstrap.js`); lo que el
  layout ya no imprime está en `config/librerias.php` (DataTables de jQuery, pdfmake y jszip
  globales no los usa nada). Antes ~97 módulos bajaban 3.5 MB de JS en cada visita, los usaran o no.
- Librerías pesadas de npm que solo usan unas pantallas o una acción (desde el 2026-12-29, #3431/#3433/#3434/#3436):
  - las gráficas: `<apexchart>` es global pero diferido (`helpers/graficas.js`); un componente que la registre usa ese `Apexchart`;
  - el Excel: `const XLSX = await cargarExcel()` (`helpers/excel.js`);
  - los campos de fecha, hora, mapa y color del formulario genérico: se importan de `shared/camposDiferidos.js`, nunca su `.vue`;
  - el PDF y el KMZ de los mapas: `await cargarPdf()` / `await cargarZip()` (`helpers/exportarMapa.js`).

  No importar `vue3-apexcharts`, `xlsx`, `jspdf` ni `jszip` directo: volverían a app.js o se copiarían en cada módulo.
  El calendario y Leaflet sí se importan normal en las pantallas, pero quedan en un archivo compartido entre módulos
  (grupos `calendario` y `leaflet` de `webpack.mix.js`). `NucleoSinLibreriasPesadasTest` falla si app.js vuelve a alcanzar
  una de estas librerías.
- Una librería de npm con CSS propio (p. ej. `@vuepic/vue-datepicker`): cada componente que la importa importa
  también su CSS; antes llegaba de rebote desde otro módulo. Las reglas que impiden que Bootstrap (`.row > *`) estire
  los botones, barras y pestañas de Quasar están en `resources/sass/base/_quasar_bootstrap.scss` (todas las páginas).

#### Iconos Font Awesome — cuál se sirve REALMENTE (convención)
La librería FA realmente servida es **Font Awesome 5 Free**, vía `public/assets/css/icons.min.css` (importado en `head.blade.php:15`). **NO** es el `node_modules/font-awesome` 4.7 (ese paquete existe pero no se sirve), ni `app.css` (que no contiene glifos `fa-*`).

Regla al elegir/cambiar un icono `fa-*`:
- Validar el nombre grepeando el **CSS SERVIDO**, no `node_modules` ni `package.json`:
  ```bash
  grep -o "NOMBRE:before{content:[^}]*}" public/assets/css/icons.min.css
  ```
  Debe devolver una regla con `content: "\fXXX"`. Si no hay regla de content, el glifo no existe en la build → el botón saldrá **vacío**.
- Nombres FA4 con sufijo `-o` (`fa-file-text-o`, `fa-file-o`, `fa-handshake-o`) **NO existen en FA5**. En FA5 el `-o` desapareció; usar el nombre FA5 (ej. `fa-file-text-o` → `fa-file-alt`).
- Iconos **solid** de FA5 renderizan con el prefijo `fa` en este bundle (probado con `fa-upload` y `fa-file-contract`).
- Ante la duda, `fa-file-alt` / `fa-file` son dual-style (regular+solid) y renderizan siempre.
- Botones **Quasar `q-btn`** usan **Material Icons** (prop `icon="download"`, `icon="fullscreen"`), NO Font Awesome.

Incidente de origen: se cambió un icono a `fa-file-text-o` (nombre FA4) → botón vacío, porque se validó contra `node_modules` 4.7 en vez del CSS servido FA5. Corregido a `fa-file-contract` (`\f56c`).

---

## BASE DE DATOS

- DB activa: la definida en `/var/www/megaisp/.env`
- SmartImport UI en: `/configuracion/smart-import`

## MÓDULOS IMPORTANTES

### JARVIS, el asistente del sistema — robotsito (`resources/js/components/ia/IaChatFloat.vue`)
- Backend: `app/Http/Controllers/IA/IAChatController.php` → toda la lógica en `app/Services/Asistente/`.
- **Conocimiento en archivos** (`resources/asistente/`): `system-prompt.md`, `guia/*.md`, `enlaces.json`,
  `limites.json` (por herramienta: permitida / confirmar / bloqueada), `memoria.json` (autocompactado).
- **Herramientas** en `app/Services/Asistente/Herramientas/`, cada una con el permiso de su pantalla;
  se registran en `RegistroHerramientas::CLASES`. Los cambios solo se aplican con el "sí" del usuario
  (validado por el servidor) y quedan en `activity_log` con `log_name='jarvis'`.
- **Altas** (`crear_cliente`, `crear_prospecto`) van por el MISMO FormRequest + `store()` de la
  pantalla (`Herramientas\Formulario`), no copian reglas. Lo que JARVIS no pudo hacer queda anotado
  como `activity_log` `log_name='jarvis'` + `description LIKE 'Pendiente:%'`: es la lista de qué
  capacidad agregarle después.
- **Entrenamiento:** `php artisan asistente:aprender [módulo...]` escribe `resources/asistente/guia/
  modulos/<módulo>.md` (+ índice `_temas.md`) con la IA del sistema (clave `asistente.entrenamiento`)
  desde `docs/modulos/*.md`, el menú real, lo que pide cada alta (calculado de las reglas, no
  adivinado) y el manual; solo regenera lo que cambió. **Al cambiar la documentación de un módulo,
  correrlo y commitear las guías.** Para corregir una guía: su doc o `resources/asistente/
  entrenamiento.json` (notas / guías del equipo), nunca editar el `.md` generado.
- **Pruebas:** `php artisan asistente:evaluar [id...] [--tema=]` corre `resources/asistente/pruebas.json`
  con la IA real dentro de una transacción que se deshace. Correrlo antes de mergear cambios a sus
  instrucciones, guías o herramientas.
- **Memoria** en BD: `asistente_conversaciones/mensajes/recuerdos/acciones`. IA: Integraciones →
  Módulos IA, claves `asistente.chat_flotante` (requiere herramientas) y `asistente.memoria`.
- Acceso: permiso `usar-ia-chat`.
- **Todo el sistema (2026-11-28):**
  - `explorar_datos` / `consultar_datos` / `exportar_excel` leen CUALQUIER tabla con el permiso
    `ia-chat-consultar-todo` (solo super-administrator y DESARROLLADOR; a otros roles a mano).
  - Pasan por `Datos\LectorBaseDatos`: una sola SELECT/WITH revisada por tokens, conexión propia en
    READ ONLY de MySQL, secretos que no se pueden nombrar y se tapan, tablas de sesiones/llaves
    bloqueadas. Probado en `tests/Feature/Asistente/LectorBaseDatosTest.php`.
  - `buscar_funciones` / `consultar_funcion` / `hacer_en_sistema` usan las rutas del personal vía
    `Sistema\DespachadorInterno`: misma ruta, permisos, validación y controlador que un clic.
  - Consulta o cambio se decide con `SoloLectura::esLectura`. Los cambios (hasta 100 por «sí») se
    confirman y la tarjeta muestra las operaciones reales.
  - `limites.json → rutas_bloqueadas` excluye sesión, módulos, versiones, roles/permisos, edición de
    usuarios y circuito.
- **Archivos del chat:** tabla `asistente_adjuntos`; bytes en `storage/app/asistente/adjuntos`.
  - Suben en partes de 1 MB y `Adjuntos\ProcesadorAdjuntos` los lee una vez: foto, PDF (texto o
    páginas si es escaneado), Excel/CSV (hojas con columnas limpias), Word/texto, video (cuadros +
    transcripción) y audio.
  - Los Excel se cruzan con el sistema como tablas `archivo_<id>` (JSON_TABLE).
  - Se borran solos: `limites.json → adjuntos.horas_de_vida`, «tema nuevo» y
    `asistente:purgar-adjuntos` (cada hora).
  - ffmpeg y poppler-utils los instala «Instalar dependencias» del add-on Asistente IA.

---

## PORTAL CLIENTE (`app/Modules/Addons/PortalCliente/`)

### Estado: ✅ Operativo en /portal/*

**Autenticación (actualizado Fase 2 — unificado contra la ficha):**
El login valida contra la columna **`client_main_information.password`** (la "Contraseña WEB" de la ficha del admin), en **texto plano** vía `hash_equals` — **NO** contra `portal_password`.
- Guard: `cliente` (session driver, provider `portal_clients` → `PortalClient` model)
- Tabla auth: `client_main_information`, columna de credencial = **`password`** (Contraseña WEB)
- `AuthController::login`: acepta como identificador **email**, columna **`user`** (Usuario WEB) o **`client_id`**; tolera ceros a la izquierda (`004981` ↔ `4981` vía `ltrim`). Compara `password` con `hash_equals` y luego `->login($cmi)` solo para abrir sesión.
- "Crear cuenta" (`registro`) y "Olvidé mi contraseña" (`recuperar`): tras verificar **teléfono** (`phone`/`phone2`/`phone3`), escriben la nueva contraseña en la columna **`password`** (texto plano) — **autoservicio activo**. El guard "ya tiene cuenta" fue **eliminado**.
- ⚠️ Cambiar la contraseña desde el portal **se refleja en la Contraseña WEB de la ficha del admin** (es el mismo campo `password`).
- `portal_password` (bcrypt) queda **en desuso para login** (legacy; solo 4 filas históricas auto-registradas, todas con `password` poblado → entran sin fricción). Columnas `portal_registered_at`/`portal_last_login_at` se siguen usando como timestamps.
- Deuda registrada en Hoja de Ruta: evaluar migración a bcrypt (Opción B) y normalizar el padding de `user`.
- Middleware: `auth.portal` (registrado en ModuleServiceProvider)
- Rutas: `/portal/*` (guard `cliente`, independiente del guard admin `web`)

**Aislamiento multi-tenant:**
- `PortalClientScope::clientId()` → scoping forzado en todas las queries
- Test: `php artisan portal:test-idor` (verifica cliente A ≠ cliente B)
- Condición de paro #9: si una query no se puede filtrar por client_id → no se expone

**Módulos activables:**
- MegaFamilia: activable desde `/portal/servicios` (crea `parental_accounts` con plan Demo gratuito)
  - Llave tenant: `parental_accounts.user_id` via `users.login_user = CMI.user`
- Flotas: panel **"Mi Flota" de solo lectura** ya scopeado por `fleet_vehicles.client_id` (item roadmap #152,
  commits `cd25a346`+`de850de2`+`0b557790`, ver detalle en `docs/portal-flotas-item-152-verificacion.md`).
  `client_id` nullable = flota interna Meganet (excluida por diseño vía `BelongsToClientTenant`, `allowNullTenant`
  desactivado para el cliente). Sigue **sin alta self-service** desde el marketplace (`MarketplaceController`
  gatea "MegaFlotas" como "en preparación" — activar requiere que un admin dé de alta vehículos/suscripción
  para ese cliente; abrir venta self-service es decisión de producto pendiente, fuera de alcance de #152).
- VoIP: GATEADO (en preparación)

**Cliente de prueba:**
- `clients.id` = 6810 (nombre y teléfono fuera del repo: es público)
- Contraseña de portal para validar en navegador: pedirla en sesión; nunca se escribe aquí (el repo es público)
  ⚠️ Rotar esta contraseña luego de validar — es temporal de prueba

---

## HOJA DE RUTA — Items pendientes

### Pendientes de producción — permisos y roles (resumen)

> Detalle completo de las Fases 1, 2, 2.5 y 3a (qué se aplicó en dev, commits y queries de
> detección): `docs/claude-md/permisos-rectificacion.md`. Leerlo antes de tocar roles en prod.

| Item | Estado | Prioridad |
|------|--------|-----------|
| **Replicar en PROD el saneo de espejos** (Fase 2.5: migraciones `2026_07_06_130000_*` y `130100_*`). Verificar antes con el query de detección. | ⚠️ Pendiente | **Alta** |
| **Replicar en PROD la revocación del rol client** (Fase 2: `2026_07_06_120000_*`). Verificar antes la lista real de permisos del rol. | ⚠️ Pendiente | Alta |
| **Replicar el flip de permisos de rol en PROD** (Fase 3a). Solo DESPUÉS de las dos de arriba. | ⚠️ Pendiente | **Alta** |
| **Sanear las cuentas client + rol staff** (en dev quedaban 10). Se hace por cuenta, con su propio gate. | ⚠️ Pendiente | **Alta** |
| **Verificar `conciliacion.manage` del rol Mostrador en PROD.** | ⚠️ Verificar | Media |
| Fase 3b (quitar la copia rol→directo del `store`) · Fase 4 (roles muertos y duplicados) · huérfanas. | ⚠️ Pendiente | Media/Baja |

### ✅ CHECKLIST PRE-DEPLOY A PROD (verificar ANTES de cada release)

> **V1.20 se CANCELÓ el 2026-07-03** (prod intacta: sin push a origin, sin tag, remote:deploy nunca disparado). Preparar bien el release antes de subir.

1. **Backfill `portal.colaborador` portable** — la migración `Talento/…/create_portal_colaborador_permission.php` ya resuelve por `TalentoColaborador` activo (sin ids). El `4818` hardcodeado se movió a resolución por `login_user` en `SyncColaboradoresCommand` (commit `5efe0887`). ⚠️ **DECISIÓN ABIERTA:** el backfill da el permiso a **todo colaborador activo sin filtrar rol** (en dev incluye a `4818` rol `client` puro). **Verificar en prod que `talento_colaboradores` activos sean SOLO staff real** antes de subir, o decidir guard por allowlist de roles staff (`whereHas`, nunca `whereDoesntHave('client')`; ojo colaboradores nuevos sin rol). Staff-cliente legítimo (p.ej. técnico suscriptor) SÍ debe recibirlo.
2. **`TALENTO_PAYWEEK_CUTOVER` (es PLATA)** — setear explícito en `.env` de PROD: `TALENTO_PAYWEEK_CUTOVER="2026-07-11 18:00:00"` (default seguro ya en `config/talento.php:27` si falta). PROD: 0 pagos reales → primera semana 07-11→07-18, sin histórico.
3. **Migraciones aditivas** — confirmar que todas sean `create table`/`add column` (con guard `hasColumn`)/`firstOrCreate`; ninguna destructiva en `up()` (drops solo en `down()`). El `migrate_dryrun` aborta el deploy si truena (necesita `GRANT ALL ON megaisp_dryrun.*`). **NUNCA `migrate:fresh`.**
4. **ids dev≠prod** — JAMÁS resolver una cuenta por id entre entornos; siempre por `login_user`/email/rol (Irving en prod = `id=13` login `Meganet`, NO id=8).
5. **Validar en DEV antes de subir** — captura visual de Irving: pestañas "Mi material" (ASSET_VER 14) + Fase A. **Pendiente.**
6. **`NO Payments/`** — V1.20 arrastraba todo el módulo Conciliación WhatsApp F1–F6; si no va a prod aún, separar ramas antes del deploy (freno maestro `payments.auto_apply_enabled` = OFF por default).
7. **`DOMICILIACION_COBRO_LIVE_ENABLED` (es PLATA)** — kill-switch de cobros REALES de `domiciliacion:cobrar`, independiente de `OPENPAY_SANDBOX` (`config/domiciliacion.php`). Default seguro `false` si falta el env. **NO poner `true` en PROD sin decisión explícita de Irving** — sube en `false` y actívalo aparte cuando él lo confirme. (Antes el gate de producción dependía de `OPENPAY_SANDBOX=false`, que es justo lo que pide este mismo checklist para OpenPay → bloqueaba el cobro real en silencio; item #225.)
10. **`FLOTAS_BILLING_ENABLED` (es PLATA)** — kill-switch del cobro de Flotas dentro de la factura (`config/flotas_billing.php`, `ClientRepository::calculateAmounts`). Default `false`; **solo Irving lo prende**. Modelo (item #622, Decisión 7): cada proforma del período P lleva (1) cargo por adelantado del bloque de las unidades al generarla y (2) ajuste del último mes CERRADO (el anterior al mes en que se genera; con la proforma del día 25 es P-2) = uso real por días − lo adelantado, solo si ese mes tuvo adelanto y una sola vez (eventos `billed`: adelanto `{periodo, unidades, monto_adelantado, invoice_id}` y ajuste `{ajuste_de, monto_ajuste, invoice_id}`). La promoción entra desde el día siguiente a su fin; las proformas retroactivas (`payment_method=retroactive`) no llevan Flotas. Bloques/precios desde `FleetPlans`. No toca facturas ya emitidas.
11. **`BILLING_NO_CARGAR_MES_BLOQUEADO` (es PLATA)** — interruptor (`config/billing.php` → `no_cargar_mes_bloqueado`, item #1090, de #573 q4) que deja de cargar el mes de servicio a un cliente recurrente **Bloqueado** (rama de cobro sin saldo de `ClientBillingService::billingServicesByClient`; el mes en que se bloquea sí se cobró). Default `false` si falta el env. **Solo Irving lo prende**; sube apagado. No toca facturas emitidas ni saldos existentes.
12. **`BILLING_PROMO_MESES_SIN_COBRO` (es PLATA)** — interruptor (`config/billing.php` → `promo_meses_sin_cobro`, item #1357, F2 de #1346) de la promo «meses sin cobro»: con él encendido, el cobro recurrente de un cliente con `billing_configurations.promo_meses_sin_cobro > 0` no carga el mes, resta 1, avanza fecha de pago y corte un periodo y deja línea interna de $0 «Mes de promoción» (sin CFDI ni folio Medussa); baja o cambio de paquete le pierde los meses. Default `false` si falta el env. **Solo Irving lo prende**; sube apagado. Solo promos capturadas después del despliegue (#1361), sin backfill.
9. **`PAGOS_RECURRENTES_CRON_ENABLED` (es PLATA)** — kill-switch del schedule diario de `pagos:enviar-recurrentes` (recurrencia asistida del Portal de Pago; `config/pagos.php` → `recurrentes_cron_enabled`, gatea `app/Console/Kernel.php`), mismo patrón que `DOMICILIACION_COBRO_LIVE_ENABLED` de arriba. Default seguro `false` si falta el env (el cron ni se registra en `schedule:list`). El comando en sí NO cobra (solo genera ligas y las loguea, sin auto-débito), pero **decisión de Irving (item roadmap #163, q1): primero validar el `--dry-run` en dev unos días** (log dedicado `storage/logs/pagos-recurrentes.log`, canal `pagos_recurrentes`) **antes** de poner `true` en PROD. Resumen diario opcional por correo/WhatsApp vía `PAGOS_RECURRENTES_RESUMEN_EMAIL`/`PAGOS_RECURRENTES_RESUMEN_WHATSAPP` (vacíos por default = sin destinatario, el resumen queda solo en el log).
8. **`APP_DEBUG=false` + `DEBUGBAR_ENABLED=false` en PROD (fuga de info)** — en dev (.11) `APP_DEBUG=true` y la Debugbar están activos a propósito; en producción (.198) deben ir en `false` para no exponer stack traces/queries/env por HTTP. Acción manual de Irving en el `.env` de .198 (nunca tocar el `.env` de dev): setear ambos flags y luego `php artisan config:clear && php artisan route:clear && php artisan queue:restart` (**NUNCA `config:cache`** con debug activo por error). Item roadmap #156 — el circuito no lo ejecuta (frontera dura: no toca `.env` ni servicios de producción). Runbook paso a paso (con verificación y rollback) en `deploy/README-prod-debug-off-item-156.md`.

**Commits retenidos:** `deploy/release-retenidos.txt` lista los commits que no pueden salir a producción hasta validarlos. El pipeline de emisión y `releases:publish-github` se detienen si la versión trae alguno, también por cherry-pick; `--force` no lo salta. Se libera borrando su línea y commiteando.

### Infraestructura de producción — verificación pendiente

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Cron schedule:run en PROD** | Verificar que el servidor de producción tenga `* * * * * cd /var/www/megaisp && php artisan schedule:run` activo como `www-data`. Si está caído: billing (`invoice:create-proformas`), notificaciones de cobranza (`billing:send-pending-notifications`), CobranzaBlaster, domiciliación y backups reales no corren. | ⚠️ Verificar | Alta |
| **Modo mantenimiento en deploy de prod (EL fix del susto)** | `RemoteDeployCommand` **NO** hace `php artisan down`/`up` → durante el `migrate` (ALTER largo) el usuario ve **500 crudo**, no una página de mantenimiento (esto fue lo que dejó el sitio caído ~15 min en V1.19→V1.21). Diseñar modo mantenimiento que **excluya el endpoint de progreso del `DeployProgressModal`** (`DeploymentLog`/polling) para que el modal siga vivo y el admin vea el avance mientras el resto del sitio muestra "en mantenimiento". | ⚠️ Pendiente | **Alta** |
| **Aplicar `--timeout=3600` del worker Supervisor en PROD** | Los commits `dde9e8c5` (.conf) **NO** reconfiguran el worker vivo. Acción de provisioning en prod: `sudo cp deploy/megaisp-deploy-worker.conf /etc/supervisor/conf.d/` → `sudo supervisorctl reread && update && restart megaisp-deploy`. (El timeout de la migración —`config('deployment.migrate_timeout')=2400`— ya viaja en el código y aplica solo al desplegar.) | ⚠️ Pendiente | **Alta** |
| **Decidir Sub-paso B (auto-pausa de writes de Marketing en deploy)** | **CONGELADO** hasta tener `total_row_versions` de `marketing_messages` en prod (query en `information_schema.innodb_tables`). Bloqueado además por privilegios: el deploy corre como `www-data`, el socket de Supervisor es `0700 root:root` → no hay control de Supervisor sin sudo interactivo. Si se retoma, la única vía sin privilegios es un flag-en-cache que los jobs de Marketing (cola `default`) consulten para auto-pausarse durante el `migrate`. | ⏸️ Congelado | Alta |
| **Permisos /var/backups/mysql en PROD** | Ajustar a `750 www-data:www-data` (sin group-write) una vez el cron esté activo. Actualmente en dev: `770` para pruebas manuales. | ⚠️ Pendiente | Media |
> Filas ya resueltas (plan_bundles, retención de respaldos, reintentar deploy, git en español, tag lightweight): `docs/claude-md/release-y-deploy.md`.

### Deploy remoto (`remote:deploy`) — orden de pasos y dry-run de migraciones (2026-06-30)

**Orden actual del deploy en prod** (`RemoteDeployCommand`, consumidor; se dispara por webhook o por el botón "Buscar actualizaciones" → `UpdateController::apply`, que en prod corre en `sync` lanzando `nohup php artisan remote:deploy {logId} … > storage/logs/self-update-{id}.log`):

1. `backup_db` (crítico) — `backup_db:process`
2. `git_sync` (crítico) — `git checkout tags/{version}` (trae código + migraciones nuevas)
3. **`migrate_dryrun` (crítico)** — `php artisan deploy:dry-run-migrations` (timeout **900s**, alineado con `migrate`)
4. `npm_build` (crítico) — `npm ci && npm run prod` bajo `timeout` (techo `DEPLOY_NPM_TIMEOUT`, default **1800s**; antes 600 fijo → la V1.59 falló en prod el 2026-10-14) con `NODE_OPTIONS=--max-old-space-size` (`DEPLOY_NPM_MAX_OLD_SPACE_MB`, default 4096). Omite `npm ci` si `package*.json` no cambió y `node_modules/.package-lock.json` existe (si así falla, reintenta con `npm ci`). Al vencer mata al grupo npm+node: sin eso un webpack huérfano publicaba el JS nuevo tras el rollback.
5. `migrate` (**fatal-sin-rollback**, timeout **900s**) — `php artisan migrate --force` (subproceso, NO `Artisan::call`: el `--force` programático no salta el prompt de prod en contexto nohup → se cuelga)
6. `optimize` · 7. `queue_restart` · 8. `save_release`

**Reglas de orden que NO se deben romper:**
- `migrate` es el **punto de no retorno**: el rollback (`performRollback`) solo hace `git reset --hard` del **código**, la BD **no se restaura sola**. Por eso TODOS los pasos críticos abortables (`backup`/`git`/`dryrun`/`npm`) van **antes** de `migrate`. **No mover `npm_build` después de `migrate`** (un fallo de build dejaría esquema nuevo + código viejo).
- Un cambio al propio `remote:deploy` recién surte efecto en el deploy **siguiente** (PHP ya cargó el comando viejo en memoria antes del checkout). Las **migraciones** sí se aplican del checkout nuevo (corren por subproceso).

**`deploy:dry-run-migrations`** (`app/Console/Commands/Active/DryRunMigrationsCommand.php`): corre las migraciones **pendientes** contra una copia desechable `{db}_dryrun`. Esquema-only por defecto (mysqldump `--no-data` + copia de la tabla `migrations`, segundos) → caza fallos **estructurales**. Para fallos **dependientes de datos** (unique contra duplicados como el de `plan_bundles`, `data-too-long` al achicar, FK): `--with-data=tabla1,tabla2` copia solo esas tablas. Usa el **Migrator** directo (no el comando `migrate`) para no colgarse en el prompt de prod, y restaura la conexión por defecto en `finally`.
- **Modo de fallo:** si **falla una migración** → exit 1 → **aborta** el deploy (rollback limpio). Si **no se puede construir el sandbox** (privilegio/infra) → warning ruidoso + exit 0 → **NO bloquea** (cae al migrate real). Así un grant faltante nunca brickea todos los deploys.
- ⚠️ **PRE-REQUISITO de infra (correr una vez como root en dev Y en prod):** el usuario MySQL de la app necesita poder crear/borrar `{db}_dryrun`. Mientras no esté, el dry-run solo se **omite con warning** (no protege):
  ```sql
  GRANT ALL PRIVILEGES ON `megaisp_dryrun`.* TO 'megaisp_user'@'localhost'; FLUSH PRIVILEGES;
  ```
  (En prod ajustar usuario/host reales.) **No se puede hacer dry-run sobre la BD viva** con transacción: en MySQL los `ALTER`/`CREATE INDEX` hacen commit implícito.

> Historia de los bugs ya resueltos del deploy (`save_release`, `migrate` fallido que cerraba `success`): `docs/claude-md/release-y-deploy.md`.

### Regla de publicación de versiones (item #9990678, épica #9990668)

> "si se hizo una versión se debe publicar" — regla textual de Irving.

**Por qué existe:** varias versiones (V1.34, V1.33, V1.16–V1.19) quedaron creadas en dev sin
publicarse — el release existía en la BD/UI del circuito pero nunca llegó a producción, así que
nadie fuera de dev podía verlo ni consumirlo. La épica **#9990668** ("Emisión atómica de
versiones: una versión existe si y sólo si está publicada") existe para cerrar ese hueco: una
versión "a medias" (emitida pero no publicada) deja de ser un estado válido del sistema.

**Qué implica desde la F3 de esa épica** (`ReleasePublisherService`, item #9990674 — emisión
atómica): emitir una versión deja de ser reversible en dos tiempos (crear el release primero,
publicarlo después como paso separado) — el acto de emitir publica al mundo en el mismo acto,
con compensación si algo falla a medio camino. Por eso el botón "+ Nueva versión" y la ruta
`POST /releases/store` se gatean con un permiso Spatie **separado**, `releases.emitir` (items
#9990678/#9991141), distinto de `release_view_release` (ver el historial de releases, sin
emitir nada) — quien puede emitir puede publicar, así que debe ser una decisión consciente, no
un efecto colateral de "guardar un borrador". El estado de esas piezas (F3/F7a) se sigue en sus
propios items de la Hoja de Ruta, no en esta nota.

### IMPORTANTE — Para pasar a producción (solo configuración, sin código nuevo)

1. Completar certificación de sitio en dashboard.openpay.mx (actualmente al ~35%)
2. Sustituir llaves sandbox por las de producción en `.env` (solo modificar `.env`)
3. Cambiar `OPENPAY_SANDBOX=false` en `.env`
4. Publicar `portal.meganet.mx` con nginx + certbot
5. Configurar webhook en dashboard OpenPay: `https://portal.meganet.mx/portal/openpay/webhook`

---

## FIXES APLICADOS (no revertir)

| Archivo | Fix |
|---|---|
| `resources/js/bootstrap.js` | X-CSRF-TOKEN header en axios |
| `resources/js/components/DevtoolsPanel.vue` | position relative + height calc(100vh - 70px) |
| `app/Modules/Core/Layout/views/sidebar.blade.php` | MegaFamilia + Desarrollador agregados |
| `app/Modules/Addons/DevTools/views/index.blade.php` | `master-without-nav` → `master` |

---

## NGINX

- `/etc/nginx/sites-enabled/megaisp.conf` → puerto 80, **activo**
- `/etc/nginx/sites-enabled/meganet.conf` → **deshabilitado**

---

## COMANDOS FRECUENTES

```bash
# Frontend
npm run dev          # build único
npm run watch        # rebuild en cambios
npm run watch-poll   # cuando inotify no funciona (Docker/WSL)
npm run prod         # producción (versioning + drop_console)

# Backend
php artisan migrate
php artisan test
php artisan schedule:run   # cron lo llama cada minuto en prod
```

**Caveat tests:** `TestCase.php` corre `migrate:fresh --seed` en cada test — usar DB separada (`APP_ENV=test`), nunca dev/prod.

### ⚠️ Guardrail de migraciones en dev (item #534, raíz de las migraciones fantasma)
`php artisan migrate` (cualquier flujo: manual, worker del circuito, `migrate:fresh`/`refresh`) exige en
dev que cada migración **pendiente** esté **commiteada** y en una rama con **ruta registrada a main**
(main mismo, o una rama `circuito/item-N-...` ligada a un item vivo del roadmap). Si no, aborta con
mensaje claro — así una migración escrita en un worktree ya no puede aplicarse contra la BD compartida
sin quedar rastreable a main, que era el mecanismo del incidente original (fantasmas: `add_reporte_dual`,
`add_decision_metadata`). Escape hatch para casos legítimos (rollback de emergencia/debug):
`php artisan migrate --force-uncommitted` (queda auditado en `storage/logs/migration-guard.log`).
Solo enforcea con `APP_ENV=local` fuera de tests (`MigrationGuardService::shouldEnforce`); no toca
`migrate:fresh --seed` de los tests ni el deploy de prod. Implementación:
`app/Services/MigrationGuardService.php` + `app/Console/Commands/GuardedMigrateCommand.php`, inyectado
sobre el `MigrateCommand` nativo en `AppServiceProvider::boot()`.

### ⚠️ `php artisan config:cache` — SÓLO detrás de `config:auditar-env` (item #790)
Esto **NO es folclore, y ya no es una regla de memoria**: `config:cache` rompe el sistema porque, al
cachear, Laravel **se salta `LoadEnvironmentVariables` al bootear** (`if ($app->configurationIsCached())
return;`) → el `.env` no se lee y **toda** llamada a `env()` fuera de `config/*.php` cae a su default
(o `null`) desde ese momento.

La auditoría de 2026-08-18 encontró credenciales vivas justo ahí — `CLAUDE_MODEL`/`CLAUDE_API_KEY` en
12 archivos que llamaban a la IA **directo**, sin pasar por el adaptador único de `app/Services/Core/`
(ver "SERVICIOS COMPARTIDOS ÚNICOS" abajo), `WHATSAPP_API_BASE`/`WHATSAPP_INSTANCE` del driver de
publicación de Marketing (**distinto** del `config/whatsapp.php` del gateway principal),
`AMI_SECRET`/`AMI_HOST` de CobranzaBlaster y `CONECTION_MIKROTIK` de MegaFamilia. **Esas ya están
migradas** (#792/#793). Lo que quede se pregunta, no se recuerda:

#### El warm-up de cierre (ya NO es una regla de memoria — la verifica un comando)

```bash
php artisan config:clear && php artisan route:clear && php artisan queue:restart
php artisan config:auditar-env && php artisan config:cache      # ← el && es el candado
```

`config:auditar-env` (item #790, `app/Console/Commands/Active/AuditarEnvRuntimeCommand.php`) lista
las llamadas **reales** a `env()` en runtime fuera de `config/` y devuelve **exit 1** si queda
alguna, así que **`config:cache` sólo corre cuando ya es seguro**. Encuentra las llamadas con el
tokenizador de PHP, no con grep: no cuenta comentarios, ni `getenv()`, ni el método privado
`$this->env()` de `MysqldumpEngine`, ni el literal de regex `'/\.env(\b|\.)/'`, ni el
`env(safe-area-inset-bottom)` que es **CSS** dentro de un blade — y sí mira dentro de `{{ }}`.

**Esto es lo que hace que la convención y el código dejen de contradecirse.** Antes la regla escrita
mandaba cachear y el código mandaba no cachear, justo en el punto del que depende que el circuito
pueda llamar a Claude; ahora el checklist se verifica solo y "hacer lo correcto" ya no puede tumbar
nada. **No escribas `config:cache` suelto**: siempre detrás del `&&`.

- `env()` **SÍ es correcto** dentro de `config/*.php` (ahí es el patrón estándar de Laravel) y en
  migraciones/seeders que corren a mano (no viven en el ciclo de request/worker cacheado). Por eso
  el auditor no escanea ni `config/` ni `database/`.
- **Migración por fases** (mover cada `env()` de runtime a una clave `config/` + refactorizar el
  llamador a `config('...')`): #792 **hecho** (12 archivos de IA: `CLAUDE_MODEL`/`CLAUDE_API_KEY` →
  `config('services.anthropic.*')`), #793 **hecho** (`WhatsAppStatusDriver` → `config/marketing.php`,
  AMI de CobranzaBlaster → `config/voip.php`, voz TTS → `config/cobranza.php`, `CONECTION_MIKROTIK`
  → `config/megafamilia.php`), **#794 pendiente** = lo que hoy siga listando el auditor. La lista no
  se re-audita a mano: se corre el comando.
- ⚠️ El caso que **no** es mecánico: `app/Services/Core/UsesApiIntegration.php` llama `env($envFallback)`
  con clave **dinámica**. Mover eso necesita un mapa proveedor→clave de config, no un reemplazo.
  Es el respaldo #2 de las API keys (el #1 es el Hub `api_integrations` en BD) — ver abajo.

> Por qué un `config:cache` sin auditar falla **callado** (análisis medido el 2026-08-18): `docs/claude-md/release-y-deploy.md`.

## INTEGRACIONES EXTERNAS

- **MikroTik RouterOS** via `pear2/net_routeros` → `MikrotikService` (toggle: `ROUTER_LOCAL`, `CONECTION_MIKROTIK`)
- **FreeRADIUS** — segunda conexión DB opcional (`DB_RADIUS_*`)
- **OLT / SmartOLT** → `app/Services/OLTsService.php`
- **Asterisk AMI** para VoIP (`AMI_*` env)
- **Google Maps + Leaflet** (`MIX_VUE_APP_GOOGLEMAPS_KEY`)
- **WhatsApp Evolution API** (`WHATSAPP_API_*` env)
- **Claude API** → `IAChatController` (`CLAUDE_API_KEY`, `CLAUDE_MODEL`)
- **Red en solo lectura** (`config/red.php`, `App\Support\Red\SoloLectura`): fuera de producción el candado se pone solo y MikroTik (`ClienteRouterOs`), SmartOLT (solo GET) y la OLT Huawei (`execWrite`) rechazan todo cambio con `RedSoloLecturaException`. `RED_ROUTERS_REALES_EN_DEV=true` deja a dev LEER los routers reales (sin él se desvía a `MIKROTIK_DEV_*`); `RED_SOLO_LECTURA=false` lo quita para probar escrituras en el laboratorio.

---

## CONVENCIONES

### 🔒 SECRETOS SOLO EN `.env` — placeholders en TODA la documentación
Las **bitácoras, runbooks, docs y configs de deploy versionados** llevan **solo placeholders** de secretos (`<READ_TOKEN>`, `<API_KEY>`, `<SECRET>`, …), **JAMÁS valores reales** (tokens, API keys, contraseñas, cadenas de conexión). Los valores viven **únicamente en `.env`** (gitignored). Antes de commitear cualquier doc, `git grep` el patrón del secreto para confirmar que no se cuela. Si un secreto se filtró a git: **rotarlo** (ya está comprometido) + redactar a placeholder + limpiar historial **antes** del primer push si aún no se subió. (Incidente 2026-07-08: los tokens del circuito quedaron en `docs/bitacora-sesiones.md` commiteado; se rotaron y redactaron. Ver `docs/circuito-seguridad-tokens.md`.)

### 🤖 JARVIS = el nombre de cara al usuario, y desde el item #650 también el del código

Decisión de Irving (2026-08-27, #648/#649). **Un solo asistente.** Todo lo que Irving VE se llama
**JARVIS**: el widget flotante, la pestaña, los avisos, la bandeja, los textos de la Torre y la
compuerta que antes decía «Vigilancia de Thomas».

**El código YA se renombró (item #650, 2026-08-28).** `ThomasService` → `JarvisService`,
`ThomasCommand` → `JarvisCommand`, `ThomasVigilarCommand` → `JarvisVigilarCommand`,
`ThomasVigilia` → `JarvisVigilia`; las claves `config('circuito.thomas.*')` →
`config('circuito.jarvis.*')`; la clave de compuerta `thomas` → `jarvis`; los comandos
`circuito:thomas`/`circuito:thomas-vigilar` → `circuito:jarvis`/`circuito:jarvis-vigilar`; los env
`CIRCUITO_THOMAS_*` → `CIRCUITO_JARVIS_*`; y los actores de log que se ESCRIBEN a partir de ahora
(`jarvis-mecanico`, `jarvis-ya-decidido`, antes `thomas-mecanico`/`thomas-ya-decidido`).

⚠️ **Lo histórico NO se migró, a propósito** (decisión explícita del propio item #650): las ~784
entradas ya persistidas en `roadmap_items.log`/`aprobado_por` con los valores viejos
(`thomas`/`thomas-mecanico`/`thomas-ya-decidido`) se quedan como texto congelado — igual que un log
de git no se reescribe. Ninguna lógica de negocio compara contra esos valores históricos (se
verificó antes de renombrar); `mecanicosHoy()` filtra por `whereDate(hoy)`, así que se autosana
al primer día posterior al cambio. Si alguna vez lees un `"por":"thomas-mecanico"` en un item
viejo, es correcto — es historia, no un bug.

Fuera del rename (a propósito, sin relación): `config/inversiones.php` (`'thomas'` ahí es
`THOMAS_TOKEN`, un bot de trading sin ninguna relación con el circuito) y las migraciones ya
corridas (su contenido histórico no se toca).

Regla práctica:
- **Cadena de texto que ve un humano → «JARVIS».**
- **Identificador (clase, config, clave de log, permiso, nombre de compuerta interno) → `jarvis`
  desde ahora hacia adelante; `thomas` solo sobrevive en filas históricas ya escritas.**
- Al leer código, `JarvisService` **es** JARVIS. No son dos cosas.

⚠️ **ACTUALIZACIÓN 2026-10-07 — el robotsito es JARVIS, el asistente del sistema, y NO tiene relación
con la Torre.** Decisión del equipo: el widget flotante (`IaChatFloat.vue`, el robot morado) se llama
JARVIS y es el ayudante del personal dentro del sistema (consulta clientes, pagos, tickets; prepara
cambios que el usuario confirma). Es independiente de `JarvisService`/la burbuja de la Torre (lo
de arriba). Antes estaba apagado (#649) porque contestaba solo desde lo registrado; ya no aplica.
En código vive como `Asistente` (`app/Services/Asistente/`) justamente para no confundirse con el
`JarvisService` de la Torre. Ver la sección "JARVIS, el asistente del sistema — robotsito".

### 🧩 SERVICIOS COMPARTIDOS ÚNICOS — PROHIBIDO DUPLICAR
Antes de construir **cualquier capacidad** en **cualquier módulo** (existente o futuro), verificar si ya existe en el sistema. Si existe, el módulo se **CONECTA** al servicio existente; **nunca** construye su propia versión. Servicios únicos designados:
1. **WhatsApp** → `WhatsAppAgent` es el **gateway único**. Los consumidores usan `WhatsAppGateway` + **eventos** (`WhatsAppMessageReceived`/`TextReceived`/`MediaReceived`); **nadie** monta webhook ni línea propia.
2. **Mapas** → un solo módulo provee mapas y credenciales; los demás **agregan sus funciones dentro del mapa compartido** (no su propio mapa/clave).
3. **IA** → los proveedores viven **solo** en el módulo IA (`ia_proveedores`, `/ia/configuracion`); cualquier uso de IA se conecta a los **adaptadores existentes**, sin clientes HTTP propios ni keys por módulo.

La lista **crece** al designar nuevos servicios únicos. **Ante la duda, inventario (grep cross-módulos) ANTES de escribir código nuevo.**

### 🌳 Convención OFICIAL de permisos jerárquicos por módulo (item #538, 2026-08-08)
Estándar para permisos `.view` granulares dentro de un módulo (pantalla → bloque/tarjeta → info puntual),
**ya en uso en Dashboard** (10 permisos reales en `config/route_permission.php` + consumidos en
`HomeController.php` + `Dashboard.vue`) y adoptado como convención para instrumentar módulos futuros:

```
{modulo}_view_dashboard        → pantalla/módulo completo (equivalente al "Ver módulo")
{modulo}_view_block_{seccion}  → bloque/sección dentro de la pantalla
{modulo}_view_card_{tarjeta}   → tarjeta individual
{modulo}_view_info_{x}         → info puntual
```

Guion bajo, sin puntos (difiere de otros permisos `modulo.accion` del sistema — decisión de Irving:
cero riesgo de renombrar permisos ya asignados a roles en BD por algo estético).

**Editor de roles (`administracion/rol` → `PermissionAssignmentModal.vue` +
`rol/helper/constants.js`):** cada permiso hijo se declara con `depend: "{permiso_padre}"` dentro del
array plano del módulo en `fieldsJson`, y el módulo agrupa sus anclas en `accordions[modulo]`
(`{title, filter}`). El modal ya **indenta visualmente** (clase `.perm-child`) cualquier permiso con
`depend` dentro de su accordion — el árbol se arma solo con declarar `depend`, sin tocar el template.
Los 10 permisos de Dashboard son el piloto: 1 padre (`dashboard_view_dashboard`) + 9 hijos, todos bajo
un único accordion "Ver Dashboard". **NO requiere crear permisos intermedios** ("sección" como nodo
propio) — dos niveles (padre → hijos planos indentados) bastan; no inventar un tercer nivel sin un
caso real que lo necesite.

**Denegación (alcance confirmado, sin cambio de código):** el 403 duro de
`CheckRoutePermission.php` para navegación directa por URL sin permiso **se mantiene intacto** — es
el único punto de denegación de rutas del sistema (~1750 líneas de `routes/web.php`), cambiarlo es
alto blast radius y no se justificó. La "denegación silenciosa" que pedía el item ya existe donde
importa: sidebar/tarjetas se **ocultan** (no error) vía `auth()->user()->can(...)` en Blade y `v-if`
en Vue — eso YA es el comportamiento correcto, no un gap.

### ⚠️ CRÍTICO — Los `user_id` (y otros PK) de DEV y PROD NO coinciden
DEV (`192.168.105.11`) y PROD (`192.168.105.108` en la LAN, `38.123.192.198` pública) son **bases distintas que divergieron** (auto-increments independientes). **Un id de un entorno NO mapea al otro.**
- Ejemplo real: en **DEV** `users.id=8` = **Irving** (dueño); en **PROD** `users.id=8` = **Oscar Adrian, un CLIENTE** (rol `client`), e Irving en prod es **`id=13`** (`login_user=Meganet`).
- **Regla dura:** antes de tocar roles/permisos/datos de una cuenta **en prod**, resolver SIEMPRE la cuenta por **`login_user`/email**, JAMÁS por un `id` copiado de dev. Lo mismo aplica a cualquier PK sensible (módulos, clientes) entre entornos — ya documentado para `modules` más abajo.
- **Por qué:** por poco le damos `super-administrator` a un cliente de prod arrastrando el `id=8` de dev. Lo evitó **investigar (read-only) antes de tocar**. (Ver también la nota "IDs de módulo divergentes dev↔prod".)

- Vocabulario de dominio en español: `cliente`, `pago`, `factura`, `vendedor`, `morosos`, `red`, `caja`, `colonia`
- Al agregar endpoint: registrar permiso correspondiente en tabla `permissions`
- No saltear la capa repositorio para queries no triviales
- `BaseModel` auto-llena `created_by`/`updated_by` — no setear manualmente
- Después de cambiar `webpack.mix.js` o agregar componente Vue: `npm run dev`

---

## SCHEDULING Y JOBS EN BACKGROUND

`app/Console/Kernel.php` hace dos cosas:
1. **Schedule dinámico desde DB** — lee `command_configs` via `CommandConfigRepository`
2. **Schedule hard-coded** — jobs críticos: `invoice:create-proformas` (03:00), `mikrotik:sync` (5m), `smartolt:sync-critical` (10m), `activitylog:archive` (02:00 diario), `backup_db:process` (02:00 diario)

Comandos en: `app/Console/Commands/Active/`, `Commands/Olts/`, `Commands/Scripts/` (los de Scripts son one-off, algunos destructivos — revisar antes de correr).

### Backup de base de datos (`backup_db:process`)
- **Ruta:** `/var/backups/mysql/megaisp-YmdHi.sql.gz` (mysqldump → gzip nativo vía Symfony\Process, socket `--host=localhost`)
- **Credenciales:** `config('database.connections.mysql.*')`, nunca `env()` directo
- **Validación:** `gzip -t` + tamaño > 0 tras cada dump; si falla → `Log::channel('backup')->error()` + salida con `$this->error()`
- **Retención:** 14 días; archivos `megaisp-*.sql.gz` con `filemtime` anterior al corte se eliminan automáticamente
- **Log propio:** `storage/logs/backup-db-YYYY-MM-DD.log` (canal `backup`, daily, 30 días)
- **Tamaño de referencia (2026-06-17):** ~140 MB comprimido

### ⚠️ Requisito de producción — cron de schedule:run
**En desarrollo NO hay cron activo** (se corre manualmente o se prueba con `php artisan schedule:run`).

**Al pasar a producción**, el administrador del servidor debe instalar el cron con privilegios correctos:
```
# Agregar a crontab de www-data (sudo crontab -u www-data -e):
* * * * * cd /var/www/megaisp && php artisan schedule:run >> /dev/null 2>&1
```

**Permisos de producción para /var/backups/mysql:**
```bash
sudo chown www-data:www-data /var/backups/mysql
sudo chmod 750 /var/backups/mysql   # solo www-data escribe; sin group-write
```
(En desarrollo se usa 770 para que el usuario `meganet` pueda correr pruebas manuales. En producción, el cron es el único escritor → 750.)

---

## GEO DATA

Tablas `states`, `municipalities`, `colonies` populadas desde dumps SQL en `config/state_municipalities_and_colonies/`. Al importar dump nuevo: la tabla `colonies` requiere `ALTER TABLE` en vez de `CREATE TABLE`, y remover `PRIMARY KEY (id)` explícito — ver `README_DOC.md`.

---

## PORTAL DE COLABORADOR — estrategia de migración + Fase 0

> Detalle de esta sección (estrategia, fases, histórico) en `docs/claude-md/talento.md`. Aquí queda solo la regla que debe llegar cargada.

### ⚠️ REGLA DE PERMISOS (CLAVE) — son ACUMULATIVOS
Los permisos Spatie se **SUMAN**. Para AGREGAR usar SIEMPRE **`givePermissionTo`** (aditivo); **JAMÁS `syncRoles`/`syncPermissions`** (destructivos: reemplazan TODO). Así subir cualquier proyecto **no degrada a nadie** — una admin-colaboradora (Diana/Ariana/Tere) que recibe `portal.colaborador` conserva **todos** sus permisos admin.
- `TalentoColaboradorObserver` cumple (`givePermissionTo`/`revokePermissionTo`, nunca sync).
- ⚠️ **Footgun PENDIENTE de blindar:** `UserController::update` (~línea 278) hace `$user->syncRoles($roles)` **destructivo** desde el form de editar usuario, sin preservar roles de sistema → al guardar el form puede quitarle `super-administrator` a un dueño (pasó con Irving id=8 en dev). **NO está blindado todavía** (blindaje propuesto, no aplicado). **NO existe** ningún comando `talento:sync-user-roles` (mito descartado — el único punto destructivo es ese form).

## MOTOR DE COMPENSACIÓN TALENTO — Ventana de la semana de pago (arreglo 2026-07-02)

> Detalle de esta sección (estrategia, fases, histórico) en `docs/claude-md/talento.md`. Aquí queda solo la regla que debe llegar cargada.

### 🎯 Punto único del conteo de unidades — `countBillableUnits()`
`LiquidationService::countBillableUnits($colaboradorId, $window)` es el **punto único de verdad** de "cuántas unidades cuentan para el pago": OTs (`talento_work_orders`) + órdenes de Talento en `tasks`, de campo o internas (desde 2026-10-26; cuenta lo que tenga puntos y sea cobrable) + puntos de proyecto externo (`ProjectActivityService`, Fase 5a) + llamadas de clientes que entraron por un grupo de timbrado y contestó (`LlamadasAtendidasService`, 2026-11-29: leídas del CDR, puntos por llamada configurables con historial en Reglas de desempeño; si la central no se puede leer, `calculate()` se detiene para quien tiene extensión en un grupo). Lo comparten **`calculate()`** (liquidación) y **`breakdown()`** (desglose del Portal Técnico / `avance`) → **el portal muestra EXACTAMENTE lo que se paga**, no pueden divergir. **NO agregar cálculos de unidades paralelos** (antes `avance`/`breakdown` contaban WO-only y divergían del pago cuando había tasks/proyectos). Portal "Mi dinero": endpoints self-scoped `/talento/portal/dinero/{cuenta,desglose,fondo,prestamos}` (commit `eeb419f4`).

## Adjuntos del roadmap (#9991162 → #9991163/#9991164/#9991165, 2026-09-14) — maquetas y evidencia amarradas a items

Origen: #9990934 exigía `docs/maquetas/panorama-arbol.html`, nunca existió en el repo, la terminal
construyó a ciegas y el Árbol salió a medias. Ahora **Panorama → 📎 Adjuntos** (colapsado) sube
archivos (html, md, txt, csv, png, jpg, jpeg, webp, gif, pdf, xlsx, docx, json, zip; 25 MB; MIME
real con finfo; dedupe sha256) y los amarra a 1..N items. Bytes en el disco `roadmap_adjuntos`
(`/var/www/megaisp/storage/app/roadmap/adjuntos/<uuid>.<ext>`, **fuera de public/**, ruta absoluta
del checkout principal); se sirven solo por `GET /api/roadmap/adjuntos/{id}/descargar` con
`roadmap.adjuntos.view` (HTML/SVG **siempre** `attachment` + `application/octet-stream`; imagen/PDF
inline con `?inline=1`). Borrar = lógico + 30 días (`roadmap:adjuntos-purgar` diario).

**Regla para las terminales:** si el prompt empieza con `## ADJUNTOS DE ESTE ITEM (léelos antes de
empezar)`, esas rutas son el **contrato** del item — leerlas con Read/cat antes de decidir nada.
El bloque lo antepone `vuelta.sh` vía `circuito:adjuntos-prompt {id}` (no vive en el `prompt` de
BD). **Fail-closed:** si un adjunto registrado no está en disco, `claimNextParalelo()` no reclama
el item y `adjuntos-prompt` sale 2 → la vuelta **no arranca**; el item queda `requiere_irving` +
`motivo_espera=adjunto_faltante` (bandeja "Esperan un insumo") con las rutas en `motivo_bloqueo`.
Re-subir el mismo archivo revive el registro. La ficha (`/roadmap/item/N`) lista los adjuntos y la
fila del árbol muestra `📎 N`. Para versionar un adjunto duradero:
`php artisan roadmap:adjunto-promover {id} --destino=docs/maquetas` (copia + imprime el commit,
**no** commitea).

⚠️ Gotcha (item #9991170): con `CACHE_DRIVER=file` la caché de permisos Spatie es **por checkout**.
Tras una migración que crea permisos (corre desde el worktree), el principal responde **403** hasta
`php artisan permission:cache-reset` en `/var/www/megaisp`; el post-merge del runner no lo hace.

## Candado por worktree (#502, 2026-10-16) — una sesión por worktree

Dos sesiones de la cuenta compartida usaron el mismo worktree (`/var/www/megaisp-cc`) y una le
cambió la rama a la otra. Ahora un hook PreToolUse (`/var/www/megaisp/.claude/settings.json` →
`deploy/circuito/candado-worktree.sh`) le da a la primera sesión que edita o mueve el HEAD de un
worktree el candado de ese worktree; una segunda sesión viva recibe un bloqueo con instrucciones.
- **Trabaja en tu propio worktree:** `php artisan circuito:provision-worktree --sesion=<nombre>`
  (crea `/var/www/megaisp-<nombre>`). Fuera del candado: el checkout principal (ahí se mergea;
  verificar `git branch --show-current` = main) y los slots del circuito (`/home/meganet/circuito/*`).
- El candado vence solo si la sesión dueña terminó o lleva 3 h sin usar el worktree.
  Ver: `bash deploy/circuito/candado-worktree.sh estado`; soltar a mano: `… soltar <ruta>`.
  Bitácora de tomas/bloqueos: `storage/logs/candado-worktree.log` del principal.

## Persona en commits — de quién es cada sesión (2026-10-26)

La cuenta la usan varias personas y antes todo salía firmado "Irving MegaISP", así que los
resúmenes del día se mezclaban. Ahora un hook `SessionStart` (`deploy/persona/persona.sh`) le pone a
cada sesión la persona que está del otro lado, y git firma commits y merges con su nombre. La
persona se toma de `claude-como <persona>` (SSH) o del login de la terminal web.
- Si al arrancar sale **PERSONA SIN DECLARAR**: antes del primer commit o merge, preguntar quién es
  y correr `bash /var/www/megaisp/deploy/persona/persona.sh declarar <persona>`.
- **Resumen del día de una persona** = `persona.sh commits <persona> [fecha]` + `persona.sh sesiones
  <persona> [fecha]`; nunca todo el `git log` del día. El texto sigue en voz impersonal.
- Mapa de personas fuera del repo (`~/.config/megaisp/personas.tsv`); detalle en
  `deploy/persona/README.md`. Los slots del circuito siguen firmando como antes.

## Registrar items de la Hoja de Ruta (#3933)

Antes de crear cualquier item (a mano, auditor, observer, ayudante o terminal), leer
`docs/circuito/guia-items-autoejecutables.md`: un módulo, un cambio verificable, cabe en una vuelta,
criterio de terminado con prueba por archivo y decisión recomendada escrita.

## Compuerta de rendimiento — Mapa de Red (#1320, fase 3 de #1247)

Decisión de Irving (q5 de #1247): **obligatoria**. Todo item con `modulo=MapaRed` debe, **antes de
cerrarse**:

1. Correr `RendimientoApiTest` (`tests/Feature/MapaRed/`, lo crea M1.1; **por nombre de archivo**, nunca
   el directorio — ver la memoria «No correr directorios de pruebas»; DB de pruebas separada, nunca dev/prod).
2. Reportar **antes / después** (tiempos y número de queries de los endpoints medidos) en su cierre
   (`circuito:reportar --tipo=cierre`) y en su entrada de `docs/bitacora/`. La línea base de referencia
   es la de `docs/bitacora/2026-11-11-item-1247.md` (#1317).
3. Si el «después» empeora la línea base, el item no se cierra: se corrige o se registra la decisión.

Mientras `RendimientoApiTest` no exista (M1.1 pendiente), el cierre reporta las mediciones a mano contra
la línea base y deja anotado que falta el test.

## Criterio de Mapa de red e Inventario frente al módulo OLTs (Irving, 2026-12-16)

Irving cierra Mapa de red antes de trabajar el módulo OLTs (plan #2074). Ese plan tiene tres capas:
pantallas, servicio MegaISP con copia local, y conectores. SmartOLT es solo un conector: a futuro
habrá uno nativo y un importador de migración desde SmartOLT con corte guiado.

Por eso, todo cambio NUEVO en Mapa de red o Inventario debe:

1. **Usar identificadores fijos, nunca el nombre.** El nombre es solo una etiqueta.
2. **No hablar directo con SmartOLT.** OLT, tarjeta, puerto y ONU se leen de la copia local
   (`olt_onus` y sus tablas relacionadas).
3. **Guardar el vínculo caja–puerto–ONU–cliente en nuestra base**, para que un conector futuro lo
   llene sin cambiar Mapa.

Si un item choca con esto, se avisa en su «Canal de respuesta» ANTES de construir.
El módulo OLTs es de mezcla manual: lo decide Irving.

**Cadena de punta a punta (Irving, 2026-12-16, item #3108).** Mapa de red, drops, Inventario,
Talento y clientes potenciales van ligados en UNA cadena:

1. venta;
2. búsqueda previa;
3. orden;
4. consumo, o reconexión sin consumo (reconectar un drop ya instalado no gasta material);
5. material recuperado por el técnico, en estado reutilizable, dañado o basura;
6. entrega y auditoría semanal;
7. comisión.

Cada paso se liga al anterior por identificador fijo. Ningún dato personal sale en reportes ni
pantallas de vendedor: solo códigos, conteos y «hay coincidencia» con su tipo. Si un item choca,
Canal de respuesta antes de construir.

## Detalle fuera de este archivo (#1078 y #1372)

Para que cada sesión arranque con menos contexto, el detalle e histórico vive fuera de este archivo. El texto se movió sin cambios.

**Cada línea dice cuándo hay que leer ese archivo: hazlo ANTES de investigar el código.**

**`docs/claude-md/`:**

- `items-resueltos.md` — léelo antes de tocar un item viejo del circuito o un «bucle reap sobre paraguas». Son las 56 notas «Item #…» ya resueltas; desde #1078 ese bucle lo resuelve solo `circuito:cerrar-vuelta`.
- `modulo-flotas.md` — léelo antes de tocar Flotas: vehículos, GPS, portal de flotas o su cobro. Es la bitácora completa de las Fases 1 a 3.4.
- `permisos-rectificacion.md` — léelo antes de tocar roles, permisos, cuentas espejo de clientes o replicar en prod las Fases 1, 2, 2.5 o 3a. Trae los queries de detección.
- `pagos-conciliacion.md` — léelo antes de tocar pagos:
  - referencia MEG;
  - captura en mostrador o «Crear Gasto»;
  - usuario MEGAISP;
  - lectura de comprobantes con IA;
  - conciliación por WhatsApp.
- `release-y-deploy.md` — léelo antes de tocar el pipeline de release, `remote:deploy`, la infraestructura de prod o `config:cache`. Trae los bugs resueltos y el análisis de por qué `config:cache` falla callado.
- `catalogo-modulos-data-drift.md` — léelo antes de tocar el catálogo `modules`, los formularios por BD (`getfields`) o `migrations_old/`.
- `frontend-deudas.md` — léelo antes de tocar handlers jQuery globales (`$(document).on`) o el estado compartido de `crudHook`.
- `portal-cliente.md` — léelo antes de tocar el Portal Cliente: estado, lo implementado y lo pendiente. Su autenticación está arriba, en «PORTAL CLIENTE».
- `modulo-marketing.md` — léelo antes de tocar Marketing: Evolution API, motor de video MVM o Integration Hub.
- `modulo-cobranza-blaster.md` — léelo antes de tocar Cobranza Blaster o Asterisk/AMI. Trae también la tabla vieja de «módulos pendientes del sistema».
- `talento.md` — léelo antes de tocar Talento:
  - órdenes, evidencias, tipos de OT o umbrales dBm;
  - app de campo;
  - portal técnico o de colaborador;
  - liquidaciones o compensación.
- `modulos-varios.md` — léelo antes de importar una BD de prod o tocar SmartImport, DevTools o MegaFamilia.
- `claude-md-completo-2026-11-12.md` y `contexto-megaisp-completo-2026-11-12.md` — copias completas de antes de #1372. Léelas solo si algo parece perdido; no se editan.

**`docs/contexto/` (mapa técnico; índice en `CONTEXTO-MEGAISP.md`):**

| § | Archivo | Léelo antes de… |
|---|---|---|
| 2 | `02-hoja-de-ruta.md` | crear o mover items de la Hoja de Ruta |
| 3 | `03-pagos.md` | tocar pagos, saldos, facturas o conciliación; es lo más re-investigado |
| 4 | `04-otros-modulos.md` | tocar un módulo sin archivo propio (IA, Medussa, inventario…) |
| 5 | `05-bloqueos-produccion.md` | preparar cualquier cosa para producción |
| 6 | `06-personas.md` | atribuir trabajo o redactar reportes del día |
| 7 | `07-whatsapp.md` | tocar WhatsApp: gateway, Evolution o Marketing |
| 8 | `08-circuito.md` | tocar el circuito, la Torre, el autopilot o los workers |
| 9 | `09-actualizaciones-pull.md` | tocar «Buscar actualizaciones» o el modelo PULL de instancias |
| 10 | `10-candados-incidente-25-ago.md` | correr pruebas o tocar los guards de la base de pruebas |
| 11 | `11-terminal-web.md` | tocar la terminal web (ttyd + tmux) |

§0 y §1 (entornos y reglas duras) están arriba, en «REGLAS DURAS».
