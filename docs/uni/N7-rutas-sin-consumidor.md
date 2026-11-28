# N7.1 · Rutas web del portal de Talento sin consumidor (item #2260, fase 1 de #933)

Medición de solo lectura del 2026-11-27. No cambia código, rutas ni permisos. Solo conteos y nombres técnicos.
Marcas: [código] leído en el repositorio o en las fuentes de las apps · [DEV] observado en DEV · [por verificar].

## 1. Resultado

7 rutas candidatas: **1 retirar**, **0 redirigir**, **6 conservar**.

Todas en `app/Modules/Addons/Talento/routes.php` (aprox. líneas 815-837), grupo `talento/portal` con sesión web y
`portal.colaborador`.

| Ruta (`/talento/portal/…`) | Método del controlador | Consumidor actual | Consumidor planeado | Veredicto |
|---|---|---|---|---|
| GET `material` | `material` | ninguno | sí (doc 12 §2 y §5.2; doc 03 «Conservar») | **conservar** |
| GET `mi-calidad` | `miCalidad` | ninguno | la vista sí, **esta ruta no**: la ficha ya la sirve por otra | **retirar** |
| GET `mi-progreso-mostrador` | `miProgresoMostrador` | ninguno | sí (vista «Mi mostrador»: doc 12 §3 y doc 04) | **conservar** (ver §4.1) |
| GET `documentos` | `documentos` | ninguno | sí (doc 12 §2 y §5.2; doc 03 «Conservar») | **conservar** |
| GET `documentos/{docId}` | `documentoDetalle` | ninguno | sí (parte de «Mis documentos») | **conservar** |
| GET `documentos/{docId}/pdf` | `documentoPdf` | ninguno (solo la URL que arma el detalle) | sí (doc 12: «+firma, PDF») | **conservar** |
| POST `documentos/{docId}/firma` | `firmarDocumento` | ninguno | sí (doc 12: «+firma, PDF») | **conservar** (ver §4.2) |

«doc 12» = `docs/unificacion/12-mi-espacio-vistas-por-rol.md`; «doc 04» = `04-experiencia-usuario.md`;
«doc 03» = `03-mapa-funcionalidades.md`.

## 2. Evidencia por ruta

**Común a las 7** [código]:
- `git grep` en todo el repositorio (código, JS/Vue, Blade, configuración, base de datos, pruebas, `public/`
  versionado sin el paquete compilado): ningún llamador. Fuera de `routes.php`, las rutas solo aparecen en
  documentación, en `module.json` y en las URLs que arma el propio `PortalTecnicoController`.
- Ninguna prueba las llama.
- El consumidor que tuvieron fue el Portal aparte (`public/talento-portal/app.js`), retirado el 2026-10-23
  (commit `4fc344ea8`): usaba `material`, `mi-calidad`, `mi-progreso-mostrador`, `documentos` y el PDF.
- La app de campo no las usa. En sus cuatro árboles de fuentes en el servidor (ramas principal, de tienda, de
  iPhone y una de trabajo) no hay ninguna llamada a `talento/portal/…`, ni lectura de `pdf_url` ni de
  `signature_url`; llama a `talento/api/portal/…` (Sanctum). La app de clientes no menciona rutas de Talento.
  [por verificar] APK antiguos ya instalados (solo se revisaron las fuentes actuales).
- `TalentoMobileEquipoController` delega en `PortalTecnicoController` solo `equipoPenalizaciones`,
  `equipoConfirmarPenalizacion`, `miEquipoProgreso`, `fondoDe` y `prestamosDe`; **ninguno es candidato**. Sus
  métodos `documentos`, `custodia` y `documento*` son propios o delegan en `TalentoEmployeeDocumentController`.

| Ruta | Evidencia específica [código] |
|---|---|
| `material` | `Actor::sections()` expone la sección `material`; la ficha tiene la pestaña Custodia sobre `/talento/api/colaboradores/{id}/custodia`, que no sustituye lo planeado. Es la única candidata listada en `module.json` (línea 184). |
| `mi-calidad` | La ficha (`TalentoFichaCalidad.vue`) usa `/talento/api/colaboradores/{id}/progreso`, que llama al mismo `DashboardService::calidadTecnico()` y agrega mapa y regla de desempeño. La app usa `talento/api/portal/progreso`. |
| `mi-progreso-mostrador` | Único llamador de `DashboardService::progresoMostrador()`. La ficha muestra al mostrador el tablero de técnico, no este cálculo. |
| `documentos*` | La ficha tiene la pestaña Documentos sobre `/talento/api/colaboradores/{id}/documentos…` (`TalentoExpedienteDocumentos.vue`); la sección propia `documentos` de `Actor` sigue sin usarse. |

## 3. Accesos en DEV

[por verificar] **No se midieron.** Los registros de nginx (`/var/log/nginx/access.log*`, el actual, el anterior y
los comprimidos hasta `.14.gz`) son legibles solo por `www-data` y el grupo `adm`; la cuenta del circuito no
pertenece a ninguno y no se elevaron privilegios. Periodo disponible según las fechas de archivo: del
2026-11-13 aprox. al 2026-11-27 (posterior al retiro del Portal).

Para obtener solo conteos, quien tenga acceso de lectura puede correr:

```bash
zcat -f /var/log/nginx/access.log* \
 | grep -oE '"(GET|POST) /talento/portal/(material|mi-calidad|mi-progreso-mostrador|documentos(/[0-9]+(/pdf|/firma)?)?)[ ?]' \
 | sed -E 's#/[0-9]+#/{id}#; s#[ ?]$##' | sort | uniq -c
```

Un conteo mayor que cero en `mi-calidad` obliga a revisar el origen antes de retirarla. El veredicto se apoya
en el código; DEV no refleja el uso de producción. Dato de contexto [DEV]: las tablas de documentos del
colaborador y de sus firmas tienen 0 filas.

## 4. Observaciones para las fases siguientes (no se decide aquí)

1. **«Mi mostrador».** Los documentos de diseño la mantienen como vista propia, mientras la decisión del
   23-oct da al mostrador el mismo tablero que al técnico. Se conserva la ruta; si «Mi mostrador» se descarta,
   pasan a ser retirables la ruta, el método y `progresoMostrador()`.
2. **URL de firma sin ruta.** Las respuestas de `documentos*` y de la firma devuelven `signature_url` con
   `GET /talento/portal/documentos/{docId}/firma`, y solo existe el `POST`: esa imagen no cargaría. Hay que
   resolverlo antes de que la ficha consuma la sección `documentos`.
3. `module.json` no declara `mi-calidad`, `mi-progreso-mostrador` ni `documentos*`.

## 5. Alcance del retiro propuesto (`mi-calidad`)

Quitar la ruta y `PortalTecnicoController::miCalidad()`, detrás de un interruptor en
`config/unificacion.d/<clave>.php` apagado por defecto. `DashboardService::calidadTecnico()` se queda (lo usa la
ficha). Actualizar el comentario de `TalentoColaboradorController::progreso()` que menciona el método y
verificar el contrato de la app (`ContratoApiTalentoMobileTest`). Diferencia a considerar: la ruta aceptaba
`?dias=`; `progreso` usa siempre el periodo por defecto (180 días).
