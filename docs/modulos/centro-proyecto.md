# Módulo Centro de Proyecto

> Microsistema de observabilidad del proyecto. `app/Modules/Addons/CentroProyecto/` · slug `addon-centro-proyecto` · addon, versión `0.1.0` (en construcción por fases, Hoja de Ruta #810).

## 0. En simple
Es una pantalla pensada para ver de un vistazo cómo va el proyecto: salud del sistema, indicadores del negocio, mapa de arquitectura y trabajo del Roadmap. Hoy solo existe la pantalla de bienvenida; los paneles se irán habilitando por fases.

## 1. Qué es
Addon con **una sola pantalla** (`/centro-proyecto`) que hoy muestra un texto descriptivo. Los paneles (salud, KPIs, mapa del proyecto, superficie del Roadmap) están **pendientes**.

## 2. Para qué sirve
Será el punto único para observar el estado del proyecto Meganet sin entrar módulo por módulo. Por ahora solo deja listo el andamiaje: permiso, entrada de menú y tarjeta en administración.

## 3. Cómo funciona
- **Ruta** (`routes.php`, bajo `['web','auth']`): `GET /centro-proyecto` → `CentroProyectoController@index` (nombre `centro-proyecto.index`). Es la única ruta (verificable con `php artisan route:list --path=centro-proyecto`).
- **Permiso:** `centro-proyecto.view`. El controlador hace `abort_unless(auth()->user()?->can('centro-proyecto.view'), 403)`.
- **Vista:** `views/index.blade.php` (`@extends('core-layout::master')`), tarjeta con migas de pan y texto estático. Sin Vue propio.
- **Migración** (`2026_08_19_000000_seed_centro_proyecto_permission_and_registry.php`, F1 del item #810): crea el permiso `centro-proyecto.view` y da de alta el módulo en `module_registry` y `module_sidebar_config`; el `down()` borra solo esas dos filas de registro.
- **Menú y administración:** `module.json` declara `menu[]` («Centro de Proyecto», `/centro-proyecto`) y `admin_cards[]`, ambos filtrados por `centro-proyecto.view`.
- **Sin modelos ni tablas propias.**

## 4. Qué EXPONE / qué CONSUME

**Expone**
- **Vista:** `/centro-proyecto`.
- **Endpoints (los 5 nuevos): pendiente.** Aún no existen; se documentarán aquí conforme se construyan sus items.
- **Permisos:** `centro-proyecto.view` (único).

**Consume**
- Hoy nada: no lee datos de otros módulos. Fuentes de datos de los paneles (salud, KPIs de negocio, Roadmap, mapa de arquitectura): **pendiente**.

## 5. Pruebas
Pendiente: no hay pruebas propias del módulo todavía.

## 6. Limitaciones conocidas
- Solo pantalla estática; ningún panel está habilitado.
- Los endpoints, fuentes de datos y pruebas se marcan «pendiente» hasta que se completen sus items.

> _Servicios compartidos únicos: este módulo no monta WhatsApp/IA/Mapas propios ni consume ninguno._

## 7. Permisos y rutas (#3832)

Addon `addon-centro-proyecto` (`app/Modules/Addons/CentroProyecto/`). Pantalla de solo lectura en `/centro-proyecto`.

## Permisos y rutas

- Permiso único: `centro-proyecto.view` (declarado en `module.json`).
- Las rutas (`routes.php`) van bajo `['web', 'auth']` y **NO** bajo `check_route_permission`; `config/route_permission.php` no tiene entradas de `centro-proyecto/*`.
- Por eso **cada método del controlador debe comprobar el permiso a mano**: `abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);` como primera línea. Hoy existen `index`, `salud`, `kpis` y `arquitectura`.
- Decisión (#3832): mantener la comprobación explícita en cada método y no agregar permisos ni cambiar quién ve qué.
- Candado: `tests/Feature/CentroProyecto/PermisosEndpointsTest.php` recorre todas las rutas GET del módulo y exige 403 sin permiso; una ruta nueva sin comprobación rompe la prueba.

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._

## 7. Permisos y rutas (#3832)
- Las rutas de `routes.php` van bajo `['web','auth']` y **no** bajo `check_route_permission`; `config/route_permission.php` no tiene entradas `centro-proyecto/*`.
- Por eso **cada método del controlador debe comprobar el permiso a mano** (`abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);` como primera línea), incluidos los de datos (`salud`, `kpis`).
- Decisión: mantener la comprobación explícita en cada método, sin permisos nuevos ni cambio de quién ve qué.
- Candado: `tests/Feature/CentroProyecto/PermisosEndpointsTest.php` recorre todas las rutas GET del módulo y exige 403 sin permiso; una ruta nueva sin comprobación rompe la prueba.
