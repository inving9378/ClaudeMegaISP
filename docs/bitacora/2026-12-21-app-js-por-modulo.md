## 2026-12-21 10:41 — «Cargando…» al arrancar y app.js dividido por módulo

**Qué se veía:** las pantallas del administrador hechas en Vue (Custodia, por ejemplo) salían en blanco
unos segundos. Medido: el navegador tardaba ~3 s solo en procesar `public/js/app.js` antes de montar
Vue. app.js pesaba **20.9 MB** (4.2 MB comprimido) porque importaba de golpe los ~340 componentes de
todos los módulos, y cada pantalla lo bajaba completo aunque usara uno.

**1. «Cargando…» mientras arranca Vue** (commit 29b08547f, merge 932f32a47)
- CSS en `core-layout::head`: `#init-vue:not([data-v-app])::after`. Vue 3 marca el contenedor con
  `data-v-app` al montarse.
- Aparece a los 0.4 s, para no parpadear en cargas rápidas.

**2. app.js dividido por módulo** (rama `feat/app-js-por-modulo`, commit 318e5fa04, merge fa591bfd2)
- `resources/js/registro/<modulo>.js`: 37 archivos, uno por módulo. Cada componente se declara con
  `diferido()` (`registro/diferido.js`) y baja en `public/js/modulos/<modulo>.<huella>.js`, solo en
  las páginas que lo usan. Mientras baja se ve el mismo «Cargando…»; si falla, reintenta dos veces y
  luego ofrece recargar.
- `app.js` quedó en el núcleo: barra superior, Datatable, Message, Breadcrumb y MessageResponse.
  Pasó de 1,135 a ~300 líneas.
- Las apps flotantes (ayuda, asistente, JARVIS, teléfono) van en `registro/flotantes.js` y bajan
  después de pintar.
- Las pestañas de las fichas de cliente y CRM siguen globales (ClientCrud/CrmCrud las buscan en
  `appContext.components`), cada una en su archivo pequeño (`<modulo>-pestana`).
- Marketing conserva su `registrar.js`, también diferido.
- Los archivos de módulo llevan huella en el nombre: una página abierta con el app.js anterior sigue
  pidiendo los suyos. El plugin `LimpiarModulosViejos` (webpack.mix.js) borra los que ningún build
  produce en 7 días. `npm-build.sh` publica primero `modulos/` y después app.js.
- CLAUDE.md y la skill `pruebas-antes-de-avanzar` ya dicen dónde registrar un componente nuevo.

**Resultado**
- app.js: 20.9 MB → **3.6 MB** (4.2 → **0.94 MB** comprimido).
- Medición a igualdad de condiciones (8 pantallas, navegador en frío, los dos app.js servidos igual):
  cada pantalla baja 20 MB → 3.8–5.9 MB, y Vue monta entre 1.4 y 5 veces antes. El contenido es
  idéntico.
- Recorrido de 59 pantallas del menú en el 80, antes y después:
  - sin errores nuevos;
  - las que mostraron menos texto a los 4 s llegan al mismo contenido con más espera. Lo que tardaba
    era la API, con el servidor en carga 17–22 por otras sesiones. Ejemplo: `/api/roadmap/torre`
    tardó 16 s.
- `/tickets` dejó de dar 500 (ver `2026-12-21-tickets-panel-500.md`).
- Se verificó además:
  - ningún componente diferido usa `$parent`;
  - ninguna vista Blade depende de lo que dibuja un componente al montarse (las 16 que esperan
    `megaisp:vue-montado` trabajan sobre su propio HTML).

**Para quien siga**
- **Componente nuevo:** una línea en su `resources/js/registro/<modulo>.js`. Nunca importarlo en
  app.js, porque lo metería otra vez en el archivo que bajan todas las páginas.
- **Rama `feat/marketing-360-v2`:** agrega 3 pantallas a `marketing/registrar.js` con import fijo.
  Al mezclarla va a chocar en ese archivo; se resuelve escribiéndolas como
  `diferido(() => import(/* webpackChunkName: "marketing" */ "./v2/….vue"))`.
- **Siguiente candidato para bajar más el núcleo:** `ComponentFormDefault` (lo jala Datatable) y
  lodash completo.
