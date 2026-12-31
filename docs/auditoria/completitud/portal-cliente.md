# Auditoría de completitud — Portal Cliente (parte de #3609, item #3666)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app. Fuera de alcance por orden del item: pagos con tarjeta, OpenPay y contraseña (van a sus propios items, p. ej. #1153, #2034).

## 1. Inventario
- **Código:** `app/Modules/Addons/PortalCliente/` (40 controladores, 9 servicios, comando `portal:test-idor`, `routes.php` con ~190 rutas montadas bajo `/portal` y bajo el dominio dedicado).
- **Pantallas del cliente (GET con vista):** `/portal` (dashboard), `mi-plan`, `facturas` (+ detalle, CFDI xml/pdf, documento), `pagos`, `consumo`, `tickets` (+ detalle), `perfil`, `servicios` (marketplace), `embajadores`, `flotas` (+ panel completo), `megafamilia/*`, login, registro y recuperar (OTP por WhatsApp).
- **Pantallas del personal:** `/configuracion/portal-cliente` (apariencia con borrador/publicar) y promociones de la app; «Entrar como este cliente» (impersonación).
- **API de la app «Mi Meganet»:** `/portal/app/*` (entrar, inicio, plan, facturas, promociones, enlace al portal).
- **Permisos:** solo `portal-cliente.apariencia.{ver,editar,publicar}` (module.json). El cliente se autoriza por guard `cliente` + `PortalClientScope`, sin permisos Spatie.
- **Pruebas** (`tests/Feature/Portal/`, 13 archivos): Auth, PasswordOtp, Aislamiento, OpenPay, Domiciliacion, FacturasImpagadas, Apariencia, PromocionesApp, AppClientesApi, MegaFamiliaPortalEscrituras, PrivacidadClientes, TelefonoSinDigitos (+ `PortalDocumentoVigenteTest`). Sin pruebas JS (el portal es Blade).
- **Docs:** `docs/modulos/portalcliente.md` (75 líneas): no menciona OTP, la app, promociones ni impersonación.
- **Hoja de Ruta del módulo:** #518, #553, #621 (completados); #1153, #2034, #2197 (aprobados, fuera de este alcance).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Login / registro / recuperar con OTP | hecha |
| 2 | Aislamiento por cliente (`PortalClientScope`, `portal:test-idor`) | hecha |
| 3 | Dashboard (plan, saldo, vencidas, tickets) | hecha |
| 4 | Mi plan | hecha |
| 5 | Facturas, detalle, CFDI y documento vigente | hecha |
| 6 | Historial de pagos y CLABE | parcial (tope fijo de 50, sin «ver más») |
| 7 | Consumo de internet | parcial (solo últimos 30 días, sin selector de mes) |
| 8 | Tickets: crear, ver, responder | parcial (lista sin paginar ni filtro; sin cerrar/calificar) |
| 9 | Perfil de contacto | parcial (solo lectura; sin solicitud de cambio de datos) |
| 10 | Marketplace (MegaFamilia, interés) | hecha |
| 11 | Paneles Embajadores y Flotas | hecha |
| 12 | MegaFamilia del cliente | hecha |
| 13 | Apariencia administrable | hecha |
| 14 | App «Mi Meganet» (API + promociones) | hecha |
| 15 | Impersonación desde la ficha | hecha |
| 16 | Estado de conexión en el dashboard | falta |
| 17 | Solicitud de cambio de plan | falta |
| 18 | Pruebas: lectura (plan, pagos, consumo, dashboard) | falta |
| 19 | Pruebas: tickets | falta |
| 20 | Pruebas: marketplace | falta |
| 21 | Pruebas: impersonación | falta |
| 22 | Pruebas: paneles Embajadores/Flotas aislados | falta |
| 23 | Pruebas: descarga CFDI/documento | parcial |
| 24 | Estados vacíos en pagos, facturas, consumo y tickets | parcial (solo `plan.blade.php` usa `@forelse`) |
| 25 | `module.json` declara las rutas `/portal/app/*` | falta |
| 26 | Doc ampliada | parcial |

**Avance real: 11 hechas + 7 parciales×0.5 = 14.5 de 26 → ≈ 56 %.**

## 3. Items nuevos
ITEM | PortalCliente · Pruebas de las pantallas de lectura del portal | A | Crear `tests/Feature/Portal/PantallasLecturaTest.php` (extiende `PortalTestCase`): con un cliente de prueba inventado, `GET /portal`, `/portal/mi-plan`, `/portal/pagos` y `/portal/consumo` responden 200 y muestran su plan, saldo, pagos y consumo; con un segundo cliente inventado no aparece nada del primero. Solo pruebas, sin tocar los controladores (`PlanController`, `PagosController`, `ConsumoController`, `DashboardController`). Termina con esa prueba en verde.
ITEM | PortalCliente · Pruebas de tickets del portal | A | Crear `tests/Feature/Portal/TicketsPortalTest.php`: crear un ticket (`TicketsController::store`, l.71) deja ticket `[Portal] …` con `customer_lead` del cliente y su primer hilo; responder (l.116) agrega hilo y pasa «Esperando al cliente» a «Esperando al agente»; responder a un ticket «Cerrado» o «Resuelto» devuelve error; el cliente B recibe 404 al ver o responder un ticket del A. Termina con esa prueba en verde.
ITEM | PortalCliente · Pruebas del marketplace y su interés | A | Crear `tests/Feature/Portal/MarketplaceTest.php`: `GET /portal/servicios` carga; `POST /portal/servicios/interes` registra el interés una sola vez por servicio; Flotas y VoIP salen como «en preparación»; activar y desactivar MegaFamilia en un cliente de prueba sin fila en `users` muestra el aviso «contacta a soporte» (`MarketplaceController`). Termina con esa prueba en verde.
ITEM | PortalCliente · Pruebas de la impersonación «Entrar como este cliente» | A | Crear `tests/Feature/Portal/ImpersonacionTest.php` sobre `Controllers/Admin/ImpersonacionController.php`: un usuario del personal con acceso entra al portal como un cliente de prueba y `POST /portal/impersonacion/salir` regresa a su sesión; un usuario sin acceso no puede entrar; el guard `cliente` queda limpio al salir. Solo pruebas, sin cambiar permisos ni el controlador. Termina con esa prueba en verde.
ITEM | PortalCliente · Pruebas del aislamiento de los paneles de Embajadores y Flotas | A | Crear `tests/Feature/Portal/PanelesOtrosModulosTest.php`: `GET /portal/embajadores` y `/portal/flotas` con dos clientes inventados; cada uno ve solo lo suyo (`->forClient()`), y `/portal/flotas/{id}` de un vehículo ajeno da 404 (`FlotasController::ficha`, middleware `flotas.portal`). Termina con esa prueba en verde.
ITEM | PortalCliente · Pruebas de descarga de CFDI y documento de factura | A | Crear `tests/Feature/Portal/DescargasFacturaTest.php` sobre `FacturasController::downloadCfdi` (l.121) y `documento` (l.58): factura propia con archivo de prueba descarga; factura ajena da 404; factura sin archivo responde con mensaje y no con error 500; la ruta `documentos.ver` respeta su límite de 20 por minuto. Sin cambiar el controlador. Termina con esa prueba en verde.
ITEM | PortalCliente · Estados vacíos en pagos, facturas, consumo y tickets | A | Hoy solo `views/plan.blade.php:15-54` usa `@forelse/@empty`. En `views/pagos.blade.php`, `facturas.blade.php`, `consumo.blade.php` y `tickets/index.blade.php` agregar un mensaje corto cuando la lista viene vacía («Aún no tienes pagos registrados», etc.) y, si la CLABE no existe, un texto en lugar de la tabla vacía. Solo vistas Blade. Prueba: ampliar `PantallasLecturaTest`/`TicketsPortalTest` con un cliente sin datos y verificar el texto. Decisión recomendada: copiar el estilo de `plan.blade.php`.
ITEM | PortalCliente · Pagos y facturas: botón «Ver más» en lugar de tope fijo | A | `PagosController::index` corta en 50 (l.30) y `FacturasController::index` en 24 (l.39) sin avisar. Agregar paginación simple (`simplePaginate` de 25 y enlace «Ver más») conservando el orden actual y el filtro por `client_id`, sin cambiar montos, estados ni la lógica de cobro. Prueba: en `PantallasLecturaTest`, un cliente con 60 pagos ve 25 y la página 2 trae los siguientes sin repetir. Decisión recomendada: `simplePaginate(25)`.
ITEM | PortalCliente · Consumo: selector de mes y total del mes elegido | A | `ConsumoController::index` (l.24-72) solo muestra hoy, el mes en curso y los últimos 30 días. Agregar un parámetro `?mes=YYYY-MM` (validado, solo meses con datos en `daily_internet_consumptions`) que muestre el total de bajada/subida de ese mes y su tabla diaria, y un `<select>` en `views/consumo.blade.php`. Solo lectura, sin consultas al router. Prueba: caso en `PantallasLecturaTest` con datos de dos meses inventados. Decisión recomendada: lista de los últimos 12 meses.
ITEM | PortalCliente · Tickets: lista paginada con filtro por estado | A | `TicketsController::index` (l.17-28) trae todos los tickets del cliente sin límite. Paginar de 20 en 20 y agregar el filtro `?estado=` (abiertos / cerrados) en `views/tickets/index.blade.php`, siempre con `customer_lead = client_id`. Prueba: caso en `TicketsPortalTest` con 25 tickets inventados. Decisión recomendada: «abiertos» por defecto.
ITEM | PortalCliente · Tickets: el cliente puede marcar «ya se resolvió» | B | Botón en `tickets/show` que llama una ruta nueva `POST /portal/tickets/{id}/resuelto` en `TicketsController`: solo si el ticket es suyo y no está cerrado, deja un hilo «El cliente indica que ya se resolvió» y cambia el estado a «Resuelto». Sin permisos nuevos (misma protección `auth.portal`) ni cambio de quién ve qué. Prueba: `TicketsPortalTest` (propio sí, ajeno 404, ya cerrado no cambia). Nivel B porque cambia el flujo que ve el personal; decisión recomendada: aplicar, es reversible por el agente.
ITEM | PortalCliente · Perfil: «Pedir cambio de mis datos» como ticket | A | `PerfilController` solo muestra los datos. Agregar un formulario corto en `views/perfil.blade.php` que cree un ticket de tipo «Solicitud de función» con el dato a corregir (teléfono, correo, domicilio), reutilizando `TicketsController::store`, sin escribir en la ficha. Prueba: `TicketsPortalTest` (el ticket nace con `[Portal] Cambio de datos`). Decisión recomendada: ticket y no edición directa, para que el personal valide.
ITEM | PortalCliente · Mi plan: «Pedir cambio de plan» como ticket | A | En `views/plan.blade.php` agregar un botón por servicio activo que abra el formulario de ticket precargado («Quiero cambiar mi plan <título>»), sin cambiar el plan ni cobrar nada. Prueba: `PantallasLecturaTest` verifica que el enlace existe y que el ticket creado queda con `customer_lead` del cliente. Decisión recomendada: solo ticket; el cambio real lo hace el personal.
ITEM | PortalCliente · Dashboard: estado de conexión (en línea / sin reporte) | A | `DashboardController::index` (l.12-51) no dice si el servicio responde. Agregar una tarjeta que lea `internet_consumptions.updated_at` (misma fuente que `ConsumoController`, sin consultar el router): «En línea» si hay actividad en los últimos 30 minutos, «Sin reporte reciente» si no, con la hora. Prueba: `PantallasLecturaTest` con dos clientes inventados, uno con actividad reciente y otro sin ella. Decisión recomendada: umbral de 30 minutos, texto neutro (no «caído»).
ITEM | PortalCliente · module.json declara las rutas de la app y de promociones | A | `app/Modules/Addons/PortalCliente/module.json` lista 46 rutas, pero no las `/portal/app/*` (entrar, inicio, plan, facturas, promociones, enlace) ni las de promociones del personal. Agregarlas a `api_endpoints` con su descripción y `scope`. Sin cambiar rutas ni permisos. Prueba: `php artisan route:list --path=portal/app` coincide con lo declarado y el JSON sigue válido (`json_decode` en una prueba pequeña `tests/Unit/Modules/Addons/PortalClienteModuleJsonTest.php`).
ITEM | PortalCliente · Documentación: OTP, app «Mi Meganet», promociones e impersonación | A | Ampliar `docs/modulos/portalcliente.md` (75 líneas) con tres secciones nuevas: recuperación por OTP (`PasswordOtpController`, límites de intentos), la API de la app `/portal/app/*` con las promociones por segmento, y la impersonación; y corregir el aviso «Pendiente activar su URL en OpenPay». Solo texto, sin secretos. Terminado = el doc con las secciones y los nombres de archivo reales.

## 4. Decisiones de Irving
Registradas en el item «PortalCliente · Decisiones de Irving (auditoría de completitud)»:
1. Contraseña WEB en texto plano a bcrypt: ya existe #1153; recomendación: priorizarlo (seguridad).
2. Dar de alta Flotas por autoservicio en el marketplace (hoy «en preparación»): recomendación: no hasta definir el cobro.
3. Dejar al cliente editar sus datos de contacto directo en la ficha: recomendación: no, usar ticket.
4. Mostrar el CLABE y el saldo en la app «Mi Meganet»: recomendación: sí, solo lectura, después de publicarla (#2197).
