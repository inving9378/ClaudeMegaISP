# Auditoría — módulos construidos que no están ligados al sistema (#4428)

Fecha: 2026-12-31. Solo lectura, solo dev. Pedido de Irving: «¿Qué otros módulos están construidos y no
están ligados o conectados al sistema?». No se cambió código, datos, permisos ni producción.

**Cómo se midió:** `php artisan module:list` (estado), `module.json` de cada addon (menú, tarjetas de
administración, permisos, `active`), existencia de filas Spatie para los permisos declarados,
`routes.php`, referencias en `sidebar.blade.php`/`resources/js`, y `git branch --no-merged main` +
`git cherry` para ramas con trabajo sin mezclar. «Ligado» = con entrada visible, permisos asignables y
rutas activas.

Hay 46 addons. Estos **no** tienen hallazgo (activos, con menú o tarjeta, permisos y rutas):
CentroProyecto, CobranzaBlaster\*, DocumentacionCorporativa, Embajadores, EvaluadorEmpresarial, Finanzas,
Flotas, GestionRed\*, Hub, IA, Inventario, Inversiones, LogsTerceros, Manual, MapaRed, Mapas, Marketing,
MegaFamilia, Mensajes, MonitoreoOficial, Payments, Planes, PortalCliente (portal propio, sin menú del
admin por diseño), PortalPago, Roadmap (se opera desde `/releases`), Scheduling, Seguridad,
SmartImportExport, Talento, Tickets, Vendedores, VoIP, WarRoom, WhatsAppAgent, DevTools, Empresa.
\* con un permiso declarado sin fila (ver tabla B).

## A. Addons completos o a medias que hoy no se ven o no se usan

| # | Módulo | Qué hace | Dónde vive | Qué tan completo | Qué le falta | ¿Choca con algo? | Recomendación |
|---|---|---|---|---|---|---|---|
| A1 | **Subastas** | Total de un lote (martillo, comisión, IVA) y sala en vivo | `app/Modules/Addons/Subastas` (solo `Services/` y `Events/`), `config/subastas.php`, 3 pruebas unitarias | Solo servicios; sin `module.json`, rutas, controladores, vistas ni permisos. El alta del addon (#4003) está en la rama `linea/c-4003` (2 commits) sin mezclar | Mezclar el alta (módulo, permisos, menú, índice) y luego pantallas | No | **Terminar**: mezclar `linea/c-4003` y registrar las pantallas |
| A2 | **Suscripciones** | Precio escalonado por volumen | `app/Modules/Addons/Suscripciones/Services/PrecioEscalonadoService.php` + 1 prueba | Un servicio suelto; sin `module.json` ni nada visible | Definir si es módulo propio o parte de Planes/Billing | Posible traslape con Planes y Flotas (bloques de precio) | **Decidir** (Irving): integrar a Planes o descartar |
| A3 | **Ipv6** | Direccionamiento IPv6 para routers y clientes (políticas, bloques, renumeración) | `app/Modules/Addons/Ipv6` (10 modelos, `module.json`), servicios en `app/Services/Ipv6`, ~13 migraciones en `database/migrations` | Modelos y servicios; sin `routes.php`, controladores, vistas ni menú; sus 8 permisos no tienen fila | Rutas + pantalla + sembrar permisos | No | **Terminar** (item hijo, Mikrotik es solo lectura en dev) |
| A4 | **VozMayorista** | Plano de control de la telefonía revendida (DID, canales, planes, tarificación) | `app/Modules/Addons/VozMayorista` (2 rutas, vistas) | `active:false`; declara menú y tarjeta pero sus 27 permisos no tienen fila | Decisión de negocio, permisos, sprints de PBX y borde de voz | Se traslapa con VoIP | **Decidir** (Irving): activar o descartar |
| A5 | **Domiciliacion** | Cobro mensual con tarjeta (OpenPay) | `app/Modules/Addons/Domiciliacion` (15 rutas) | `active:false`, sin menú; solo pestaña en la ficha | Piloto y encendido del cobro real | Toca dinero (`DOMICILIACION_COBRO_LIVE_ENABLED`) | **No tocar**: decisión de Irving |
| A6 | **Demo** | Addon de muestra | `app/Modules/Addons/Demo` | `active:false` | — | No | **Descartar o conservar como plantilla** (decisión menor) |
| A7 | **Ventas** | Motor de custodia de prospectos (ventana 7 días, renovaciones, retorno al pool) | `app/Modules/Addons/Ventas` (2 rutas, 14 archivos) | Activo pero sin menú, sin tarjeta y `permissions: []`; ninguna pantalla lo referencia | Permisos y entrada, y decidir su fusión con Vendedores+Talento (#9990780) | Choca con Vendedores y Talento | **Decidir** (Irving) antes de integrar |
| A8 | **CrmEmpresarial** | Expedientes, propuestas, contratos y documentos empresariales | `app/Modules/Addons/CrmEmpresarial` (68 archivos, 37 rutas, 17 permisos) | Activo; sin menú ni tarjeta. Solo se llega por la pestaña del CRM (`resources/js/registro/crm.js`) | Verificar que la entrada desde CRM sea suficiente o agregar `menu[]` | No | **Integrar**: declarar `menu[]` si Irving lo quiere visible |
| A9 | **FirmaElectronica** | Solicitudes de firma con enlaces, OTP y evidencia | `app/Modules/Addons/FirmaElectronica` (6 rutas) | Activo, sin menú; solo lo consume `CrmFirmasPanel.vue`; driver sandbox | Proveedor real y entrada propia | Depende de CrmEmpresarial | **Terminar** después de A8 |

## B. Permisos declarados sin fila en la base (no asignables hoy)

Dev solamente; en prod puede variar. Ipv6, VozMayorista y los dos de abajo no aparecen en el editor de roles.

| Módulo | Permisos sin fila | Recomendación |
|---|---|---|
| Ipv6 | 8 de 8 | Ligar con A3 |
| VozMayorista | 27 de 27 | Ligar con A4 si se activa |
| CobranzaBlaster | `cobranza.corte.lanzar` | Migración propia (aditiva); asignación es decisión de Irving |
| GestionRed | `red.discrepancias.ver` | Migración propia (aditiva); asignación es decisión de Irving |

## C. Trabajo en ramas sin mezclar a main

| Rama | Contenido | Estado | Recomendación |
|---|---|---|---|
| `feat/marketing-360-v2` (22 commits, 156 archivos), `feat/marketing-a-dev` (12 commits propios), `feat/marketing-claves-api-tmp` | Marketing 360 v2 (reels, objetivos de campaña, claves de API externa) | Fuera de main desde nov–dic; es trabajo del equipo de Henry | **Decidir** (Irving/Henry); no integrar desde el circuito |
| `preview/olts-2074`, `integra/lote-2074` | Rediseño de OLTs (capa propia + conector SmartOLT) | `integra/lote-2074` tiene 1 commit sin equivalente en main; `preview/*` son vistas previas | **Decidir** (Irving): el módulo OLTs es de mezcla manual |
| `linea/c-4003` | Alta del addon Subastas | 2 commits sin mezclar | **Integrar** (ver A1) |
| `talento/reglas-desempeno-pulido` | Pulido visual de Reglas de desempeño | 1 commit sin equivalente | **Integrar** (item hijo) |
| `feat/sofia-crm-prospectos` | Sofía → CRM (docs/bitácora, 2 commits) | Esperaba visto bueno de Irving | **Decidir** (Irving) |
| `integra/2486-minimos` (y `integra/2485-conteo`, `integra/2489-*`) | Inventario: mínimos, conteo, catálogo | Casi todo ya está en main (`git cherry`: 1 commit de 4 sin equivalente en 2486, 0 en 2485); `StockMinimoService` y `PorReabastecerController` existen | **Descartar** las ramas tras verificar el commit restante |
| `circuito/bitacora-rescate-*`, `tanda/*`, `linea/*`, `tmp/*`, `respaldo/*` | Rescates y andamios del circuito | Sin módulo asociado | Limpieza aparte (no es un módulo) |

**MultiOLT / addon-gestion-red:** no existe rama con ese nombre; la capa de OLTs vive ya en main en
`GestionRed/Olt` (conector SmartOLT, `config/olts.php`) y `addon-gestion-red` está activo.
**Medussa / multi-tenant:** no hay módulo ni rama; solo referencias en `PromoSinCobro` y servicios del
circuito. **MegaFamilia y Flotas:** activos, con menú, tarjeta y permisos; no hay hallazgo.

## D. Resumen de recomendaciones

- **Integrar / terminar (items hijos):** A1 Subastas (mezclar `linea/c-4003`), A3 Ipv6, A8 CrmEmpresarial (menú), A9 FirmaElectronica, `talento/reglas-desempeno-pulido`.
- **Decidir (Irving):** A2, A4, A5, A7, Marketing 360, OLTs 2074, Sofía-CRM.
- **Descartar:** A6 Demo (opcional), ramas `integra/2485-*`/`2486-*`/`2489-*` ya cubiertas.
