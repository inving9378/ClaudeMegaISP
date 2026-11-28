# N7.3 — Copias de pantallas del antiguo portal de colaborador (#2262)

Fecha: 2026-11-27. Alcance: vistas Blade y componentes Vue. Resultado: **no queda ninguna copia sin consumidor; no se borra código**.

## Evidencia [código]

| Qué se revisó | Cuántos | Sin consumidor |
|---|---|---|
| `.vue` en `resources/js/components/module/talento/`: importado y además renderizado (etiqueta en Blade o Vue, o `:is`) | 55 | 0 |
| `.js` de apoyo en la misma carpeta, y `ViewTalento.vue` (war room) | 2 + 1 | 0 |
| Vistas Blade en `app/Modules/Addons/Talento/views/talento/`: referenciadas desde `app/`, `routes/`, `config/` o `resources/` | 37 | 0 |
| `views/portal/` y `public/talento-portal/` (shell PWA) | no existen | retirados en `4fc344ea8` |

- Las pestañas «Mi día», «Mi dinero», «Mi equipo» y «Mis prospectos» (`TalentoMi*.vue`) no son copias: son las pantallas
  vigentes, usadas por `TalentoColaboradorFicha.vue`.
- El portal anterior tenía su interfaz dentro de su propio Blade; no dejó componentes Vue aparte.
- Se conservan a propósito: `/talento/portal/sw.js` (service worker de baja) y `'/talento/portal'` en `resources/js/spa-nav.js`.

## Fuera de alcance: un recurso estático sin consumidor

No es una pantalla, así que no se borró. `public/chart.js/chart.js` (copia de `mix.copy`) tenía como consumidor conocido
`views/portal/shell.blade.php`, retirado en `4fc344ea8`; hoy `git grep` no encuentra ningún `src`/`asset()` que lo cargue.

Retirarlo exige hacer **en el mismo commit** todo esto; si falta el segundo punto, el paso `git_add` de la emisión de
versiones falla porque la ruta ya no existe:

1. `webpack.mix.js`: quitar el `mix.copy` de `chart.umd.min.js` y su comentario.
2. `config/deployment.php`: quitar `public/chart.js` de `$releaseArtifacts`.
3. `git rm public/chart.js/chart.js` y su línea en `mix-manifest.json`.
