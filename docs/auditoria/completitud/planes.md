# Auditoría de completitud — Planes (parte de #3609, item #3646)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app.

## 1. Inventario
- **Código:** `app/Modules/Addons/Planes/` (6 controladores, `Services/CatalogoPlanesInternet.php`, 2 migraciones). Modelos en `app/Models/` (`Internet`, `Voise`, `Custom`, `Bundle`, `Contratable/*`).
- **Pantallas (GET con vista):** `/internet`, `/voz`, `/custom`, `/paquetes` (index, crear, editar, success), `/internet/catalogo`, `/planes/contratables` (+crear/editar) y la pestaña «Servicios contratados» de la ficha. Vue en `resources/js/components/module/planes/` (registro `resources/js/registro/planes.js`).
- **Permisos:** `plan_{view,add,edit,delete}_{internet,voz,custom,package}` (+ `plan_export_*`) y `contratables.manage`, mapeados en `config/route_permission.php:39-57`.
- **Pruebas:** solo `tests/Feature/Planes/PlanesALaVentaTest.php` (interruptor «a la venta», #2363). Ninguna para CRUD de Voz/Custom/Bundle, ni para el catálogo contratable, ni JS.
- **Docs:** `docs/modulos/planes.md` (46 líneas, vigente).
- **Hoja de Ruta existente:** #6 (motor contratables), #223, #387, #391, #393, #1004, #1169 (completados); #2363 (JARVIS planes, aprobado).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | CRUD planes de Internet | hecha |
| 2 | CRUD planes VoIP | hecha |
| 3 | CRUD planes Custom | hecha |
| 4 | CRUD paquetes (Bundle) | hecha |
| 5 | Casilla «a la venta» + catálogo para JARVIS/bots | hecha |
| 6 | Catálogo de servicios contratables con rangos | hecha |
| 7 | Pestaña «Servicios contratados» (activar/suspender/reactivar) | hecha |
| 8 | Promociones ligadas al plan de Internet | hecha |
| 9 | Importación legacy desde dump | hecha |
| 10 | Exportación del catálogo (permisos `plan_export_*` existen) | parcial (permiso sin ruta de exportar) |
| 11 | Borrado seguro (no dejar clientes sin plan) | parcial: `InternetController::destroy` (l.170) borra los servicios de clientes sin avisar; Custom/Voz/Bundle borran sin revisar uso |
| 12 | Conteo de clientes por plan en listados | parcial (solo en `CatalogoPlanesInternet::resumen`) |
| 13 | Ruta destroy de Custom coincide con su permiso | parcial: permiso `/custom/destroy` vs ruta `/custom/destroy/{id}` |
| 14 | Validación de velocidad/precio coherente (kbps vs Mbps) | parcial (#1169 corrigió datos, no la captura) |
| 15 | Pruebas de CRUD Voz/Custom/Bundle | falta |
| 16 | Pruebas del catálogo contratable (rangos, solape) | falta |
| 17 | Pruebas de la pestaña contratados | falta |
| 18 | Duplicar un plan | falta |
| 19 | Archivar/desactivar plan sin borrarlo | falta (solo Internet tiene «a la venta») |
| 20 | Código muerto `contractable_services` (con «c») | falta limpiar |
| 21 | Doc ampliada (flujos, campos, pruebas) | parcial |
| 22 | Historial de cambios de precio de un plan | falta |

**Avance real: 9 hechas + 5 parciales×0.5 = 11.5 de 22 → ≈ 52 %.**

## 3. Items nuevos
ITEM | Planes · Pruebas del CRUD de Voz | A | Crear `tests/Feature/Planes/VozCrudTest.php` (alta, edición, listado `/voz/table`, baja de `VozController`, rutas en `app/Modules/Addons/Planes/routes.php:49-58`) con datos inventados contra la base de pruebas. No cambia código de la app. Terminado = `VozCrudTest.php` en verde. Decisión recomendada: probar el comportamiento actual sin modificarlo.
ITEM | Planes · Pruebas del CRUD de Custom | A | Crear `tests/Feature/Planes/CustomCrudTest.php` (alta, edición, tabla, baja de `CustomController`, rutas `routes.php:60-69`). Incluye fijar con una prueba que `/custom/destroy/{id}` responde con permiso `plan_delete_custom`. Terminado = `CustomCrudTest.php` en verde. Decisión recomendada: solo prueba, sin tocar el mapeo.
ITEM | Planes · Pruebas del CRUD de Paquetes | A | Crear `tests/Feature/Planes/BundleCrudTest.php` (alta con Internet+VoIP, edición, tabla, baja de `BundleController`, 249 líneas). Terminado = `BundleCrudTest.php` en verde. Decisión recomendada: datos inventados, solo lectura del comportamiento actual.
ITEM | Planes · Pruebas del catálogo de servicios contratables | A | Crear `tests/Feature/Planes/ContratableCatalogTest.php` sobre `ContratableCatalogController` (`validatePackageRanges` l.181, `syncPackages` l.226): rango sin solape, un solo `rango_max` abierto y el mayor, módulo fuera de la lista fija rechazado, baja con cascada de paquetes. Terminado = `ContratableCatalogTest.php` en verde.
ITEM | Planes · Pruebas de la pestaña Servicios contratados | A | Crear `tests/Feature/Planes/ClientContratableTest.php` sobre `ClientContratableController` (108 líneas): `data`, activar, suspender, reactivar, prueba gratuita (`ContratableTrialService`), precio por rango con vehículos/dispositivos inventados. No factura. Terminado = `ClientContratableTest.php` en verde.
ITEM | Planes · Aviso y bloqueo al borrar un plan en uso | B | En `InternetController::destroy` (l.170-175), `CustomController::destroy` (l.162), `VozController::destroy` y `BundleController::destroy` (l.238): hoy Internet borra `ClientInternetService` de los clientes sin avisar. Cambiar a: si el plan tiene clientes, responder con mensaje «El plan lo usan N clientes; márcalo como no disponible» y no borrar. Un helper compartido `Services/PlanEnUso.php` cuenta usos. Prueba: `tests/Feature/Planes/BorradoPlanEnUsoTest.php` (con clientes inventados). Decisión recomendada: bloquear el borrado y no borrar nada; no cambia quién puede borrar.
ITEM | Planes · Conteo de clientes por plan en los listados | A | Agregar columna «Clientes» (solo lectura) al `fetch_datatable_data` de Internet, Voz, Custom y Paquetes reutilizando el conteo de `CatalogoPlanesInternet::clientesPorPlan`. Prueba: `tests/Feature/Planes/PlanesConteoClientesTest.php`. Decisión recomendada: columna informativa, sin filtros nuevos.
ITEM | Planes · Interruptor «a la venta» en Voz, Custom y Paquetes | B | Replicar la columna `a_la_venta` (migración aditiva con `down()`, default true) de `2026_12_10_100000_planes_internet_a_la_venta.php` a `voises`, `customs` y `bundles` y su casilla en los formularios Vue (`VozCrud`, `CustomCrud`, `BundleCrud`), para archivar sin borrar. Prueba: `tests/Feature/Planes/PlanesALaVentaOtrosTest.php`. Decisión recomendada: default true para no cambiar lo existente.
ITEM | Planes · Duplicar un plan | A | Botón «Duplicar» en `InternetCrud`/`VozCrud`/`CustomCrud`/`BundleCrud` que abre el formulario de alta precargado con los datos del plan (título con sufijo «copia»), sin endpoint nuevo: solo prellenado en cliente desde `/editar/{id}`. Prueba: `tests/js/planesDuplicar.test.mjs`. Decisión recomendada: prellenar, el usuario guarda con el alta normal.
ITEM | Planes · Validación de velocidad en el alta de Internet | A | En `InternetCreateRequest`/`InternetUpdateRequest` rechazar velocidades de bajada/subida ≤ 0 o subida > bajada×10 y mostrar la unidad (kbps) junto al campo en `InternetCrud`; relacionado con #1169. Prueba: `tests/Feature/Planes/InternetValidacionVelocidadTest.php`. Decisión recomendada: solo validar datos nuevos, sin tocar planes existentes.
ITEM | Planes · Quitar la tabla muerta contractable_services | A | La migración `app/Modules/Addons/Planes/migrations/2026_06_01_000001_create_contractable_services_table.php` crea `contractable_services` (con «c») sin modelo ni consumidor (confirmar con grep en app/ resources/ routes/ config/). Nueva migración aditiva que la elimina solo si está vacía (`Schema::dropIfExists` condicionado a `count()==0`, con `down()` que la recrea). Prueba: `tests/Feature/Planes/ContractableMuertaTest.php`. Decisión recomendada: borrar solo si está vacía.
ITEM | Planes · Ruta de exportar planes (permiso plan_export_*) | B | Existen permisos `plan_export_*` sin ruta que los use. Agregar `GET /internet/exportar` (y voz/custom/paquetes) bajo el permiso ya existente que devuelva CSV del catálogo con las columnas visibles (sin permisos nuevos). Prueba: `tests/Feature/Planes/PlanesExportarTest.php`. Decisión recomendada: CSV simple reutilizando el helper de la tabla.
ITEM | Planes · Historial de cambios de precio | B | Registrar en `activity_log` (`log_name='planes'`) el precio anterior y nuevo al actualizar en `InternetController::update` (l.143) y los otros tres; mostrar «Últimos cambios» en la ficha de edición. Aditivo, sin tabla nueva. Prueba: `tests/Feature/Planes/PlanesHistorialPrecioTest.php`. Decisión recomendada: usar `activity_log`, solo lectura en la UI.
ITEM | Planes · Ampliar documentación del módulo | A | Ampliar `docs/modulos/planes.md` con campos de cada catálogo, flujo de contratación, interruptor «a la venta», lista de pruebas existentes tras estos items y referencias a #2363/#1169. Terminado = doc actualizado y revisado contra el código. Decisión recomendada: solo docs.

## 4. Decisiones para Irving
Ninguna: los items nuevos no tocan dinero, permisos nuevos, llaves ni producción. Los de nivel B (borrado en uso, interruptor en otros catálogos, exportar, historial) cambian comportamiento visible pero no quién ve qué. Se decide con la opción recomendada de cada uno; no se crea item «Decisiones de Irving».
