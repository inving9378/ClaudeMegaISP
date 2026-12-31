# Módulo PortalCliente

> `app/Modules/Addons/PortalCliente/` · slug `addon-portal-cliente` · módulo **addon** (activo).

## 0. En simple
Es la oficina virtual donde el cliente entra con su usuario y contraseña para ver sus facturas, pagar, revisar su consumo de internet, abrir tickets de soporte y activar servicios extra — sin tener que llamar o ir a las oficinas de Meganet.

## 1. Qué es
Módulo addon que expone un **portal web de autoatención para clientes finales del ISP** bajo `/portal/*`, con su propio sistema de sesión (guard `cliente`, independiente del guard `web` del admin) y aislamiento estricto por `client_id` en cada consulta.

## 2. Para qué sirve
Le resuelve a los clientes finales de Meganet el poder autoatenderse sin depender de un agente humano:
- Ver su **plan de internet**, **facturas**, **historial de pagos** y **CLABE** asignada.
- **Pagar facturas con tarjeta** (OpenPay, cargo síncrono tokenizado en el navegador).
- Consultar su **consumo de internet**.
- Abrir y responder **tickets de soporte**.
- **Registrarse y recuperar su contraseña** por sí mismos (verificando teléfono, sin depender de un admin).
- Activar servicios adicionales del **marketplace** (hoy: MegaFamilia gratuito) y ver paneles de solo lectura de otros módulos que ya lo soportan (Embajadores, Flotas).

## 3. Cómo funciona

### 3.1 Autenticación (guard propio `cliente`)
- `ModuleServiceProvider::register()` registra en caliente el guard `cliente` (driver `session`) y el provider `portal_clients`, apuntando al modelo `PortalClient` (tabla `client_main_information`, la misma ficha que usa el admin). Es un guard **independiente** del guard `web` de los usuarios internos.
- `PortalClient` implementa `Authenticatable` a mano: el identificador de auth es `password` (la "Contraseña WEB" de la ficha del admin, **texto plano**, comparada con `hash_equals` para evitar timing attacks) — **no** `portal_password` (columna legacy en desuso, quedó de un diseño bcrypt anterior).
- `AuthController::login` — acepta como identificador **email**, **Usuario WEB** (columna `user`) o **número de cliente** (`client_id`, tolerante a ceros a la izquierda). Rate-limit por IP (5/min) **y** por cuenta (10/15min, `RateLimiter` keyed por id resuelto o identificador crudo — protege contra fuerza bruta distribuida).
- `AuthController::registro` / `recuperar` — autoservicio: el cliente se identifica con **número de cliente + teléfono** (contra `phone`/`phone2`/`phone3`); si coincide, escribe una contraseña nueva directo en la columna `password`. Mensajes de error genéricos (anti-enumeración).
- Middleware `auth.portal` (`Middleware/AuthPortal.php`, alias registrado en `ModuleServiceProvider::boot()`) protege todas las rutas privadas del portal.

### 3.2 Aislamiento multi-tenant (`PortalClientScope`)
- Clase estática con la **regla dura del módulo**: toda consulta que devuelva datos de cliente debe pasar por `clientId()` (deriva el `client_id` de la sesión activa del guard `cliente`), `assertOwns()` (aborta 404 si el registro no es del cliente) o `assertPolymorphic()` (para tablas polimórficas como `payments`). Si una query no se puede filtrar así, no se expone.
- Cada controller de lectura (`FacturasController`, `PagosController`, `TicketsController`, `ConsumoController`, `PlanController`, `DashboardController`) resuelve el `client_id` del cliente autenticado y lo aplica como `WHERE` explícito antes de devolver datos.
- Verificación: comando `php artisan portal:test-idor` (`AntiIdorTestCommand`) confirma en caliente que el cliente A no puede leer datos del cliente B.

### 3.3 Pagos con tarjeta (OpenPay)
- `PortalPagoController::cobrar()` — el navegador tokeniza la tarjeta con `openpay.js` (el PAN nunca toca el backend) y envía solo `token` + `device_session_id`. El controller re-valida que la factura pertenezca al cliente autenticado, toma el **monto de `client_invoices.total`** (nunca del request), registra el intento en `portal_payment_attempts` (idempotencia: bloquea reintentos si hay uno `pending` reciente) y delega en `OpenpayService::cobrarTarjeta()`.
- `OpenpayService` — wrapper del SDK Openpay; exige `OPENPAY_SANDBOX=true` en dev (aborta si no), guarda la `private_key` solo en config/backend.
- Si el cargo queda `completed`, se escribe en `payments` + se actualiza `client_invoices`; `PortalPaymentReceiptService::enviar()` manda el recibo por email (best-effort, fuera de la transacción de dinero — un fallo de envío nunca revierte el pago).
- `OpenpayWebhookController` — endpoint **fuera** del guard `cliente` (lo llama OpenPay, autenticado con Basic Auth donde el password es la `private_key`); actúa como capa de conciliación si el cargo se completó en OpenPay pero no se registró localmente (crash/timeout). La URL del webhook (`/portal/openpay/webhook`) se registra en el dashboard de OpenPay como paso de salida a producción (ver «Para pasar a producción» en `CLAUDE.md`); en dev no se registra.

### 3.4 Marketplace de servicios activables
- `MarketplaceController` — catálogo de servicios activables desde el portal. Hoy: **MegaFamilia** (tier gratuito, delega la creación/reactivación en `ParentalAccountActivationService`, único punto de escritura). **Flotas** y **VoIP** están gateados ("en preparación").
- El vínculo cliente↔usuario para MegaFamilia se resuelve por `login_user = client_main_information.user`; ~878 CMI sin fila en `users` reciben aviso de "contacta soporte" en vez del botón Activar.

### 3.5 Paneles de solo lectura de otros módulos
- `EmbajadoresController` y `FlotasController` — paneles read-only dentro del portal que reusan `CurrentClientResolver::resolve()` (rama guard `cliente`) y escopan **toda** consulta con `->forClient($clientId)` sobre los modelos de Referrals/Flotas ya existentes. No duplican lógica de negocio, solo consumen.

### 3.6 Presentación administrable de las pantallas de acceso (Configuración → Portal Cliente)
- Pantalla `/configuracion/portal-cliente` (tarjeta «Portal Cliente» en Configuración, solo visible con permiso). Pestañas: Apariencia (fotografía de escritorio, imagen móvil, respaldo, posición, degradado, oscurecimiento, transparencia), Identidad corporativa (logotipo del portal, título, subtítulo, eslogan, colores, estilo de tarjetas y formulario), Mensajes, Tarjetas de servicios (4, informativas: título, descripción, ícono del catálogo, color, visible, orden), Pantallas de acceso (login / crear cuenta / recuperar) y Vista previa y publicación.
- Flujo **Editar → Guardar borrador → Vista previa → Publicar**. El borrador no lo ve ningún cliente; publicar crea una versión numerada y la anterior pasa al historial, desde donde se puede restaurar al borrador. Candado optimista (`revision`): si otro administrador guardó antes, se responde 409 en vez de sobrescribir.
- Permisos: `portal-cliente.apariencia.ver`, `.editar`, `.publicar` (solo super-administrator y DESARROLLADOR de inicio).
- Datos: `portal_cliente_apariencia_versiones` (borrador/publicada/historial, config JSON) y `portal_cliente_apariencia_imagenes` (metadatos). Las imágenes se validan (extensión, MIME real, medidas) y se **re-codifican a WebP** en el disco privado; el público solo puede descargar las de la versión publicada (`/portal/apariencia/imagen/{uuid}`).
- Las tres pantallas usan la plantilla `auth/layout.blade.php`; la vista previa del panel usa esa misma plantilla. Sin configuración publicada se muestra el diseño de fábrica (`AparienciaCatalogo::defaults()`). No toca autenticación, validaciones ni redirecciones.

### 3.7 Recuperar la contraseña con código por WhatsApp (OTP, item #473)
- `Controllers/PasswordOtpController.php`, detrás del interruptor `config('portalcliente.recuperar_otp')` (env `PORTAL_RECUPERAR_OTP`, apagado por defecto): apagado, sus rutas responden 404 y sigue vigente `AuthController::recuperar`.
- Tres pasos (rutas `password.solicitar-otp`, `password.verificar-otp`, `password.restablecer` y pantallas `recuperar.verificar` / `recuperar.nueva`):
  1. `solicitarOtp`: número de cliente + teléfono (debe coincidir con `phone`/`phone2`/`phone3`). La respuesta es idéntica exista o no la cuenta (anti-enumeración); el código de 6 dígitos se guarda solo como hash en `portal_password_otps` (modelo `Models/PortalPasswordOtp.php`) y se envía por `WhatsAppGateway` al terminar la respuesta.
  2. `verificarOtp`: el código vive 10 min y admite **máximo 5 intentos** (`PortalPasswordOtp::MAX_ATTEMPTS`); `reservarIntento()` gasta el intento con un UPDATE condicionado antes de comparar, así peticiones simultáneas no rebasan el límite. Si acierta, emite un token de un solo uso con vigencia de 5 min y regenera la sesión.
  3. `restablecer`: con ese token fija la contraseña nueva (mínimo 8, confirmada) en `password` y `web_password_hash`, e invalida el token.
- Límites: solicitar = 3 por cuenta y 10 por IP por hora (se cuenta toda solicitud, coincida o no el teléfono); verificar = 10 por IP cada 10 min; además `throttle` por ruta. El id de la fila y el token viajan solo en la sesión del servidor. Cada paso queda en `portal_profile_change_log` sin guardar el código ni la contraseña.
- Bajo impersonación (3.9) estas tres rutas están bloqueadas.

### 3.8 API de la app «Mi Meganet» y promociones por segmento
- Contrato con la app: `docs/portal-cliente/app-clientes-api.md`. Rutas bajo `/portal/api/app/*` (`routes.php`), con llave propia (`portal_app_llaves`, middleware `auth.portal.app`), sin sesión web ni CSRF.
- `POST entrar` (público, `throttle:20,1`; además 5 intentos/min por IP y el mismo límite por cuenta que el login web) devuelve el token. Con llave: `POST salir`, `GET inicio`, `GET promociones`, `GET plan`, `GET facturas`, `GET facturas/{id}`, `POST portal`. Todo en `Controllers/AppClienteController.php`, filtrado por el cliente de la llave (`PortalClientScope`).
- `POST portal` crea un enlace de un solo uso (48 caracteres, vive 120 s en caché) a una sección del portal; `GET /portal/app/entrar/{codigo}` lo gasta, abre la sesión del guard `cliente` y redirige.
- Promociones (`Models/AppPromocion`, administradas en `Controllers/Admin/PromocionesAppController.php`):
  - Sin sesión: `GET /portal/app/promociones` (`AppPromocionesController`) devuelve solo las **generales** (sin segmento, estado de pago ni servicio) y su imagen en `/portal/app/promociones/imagen/{uuid}`, solo mientras la promoción esté vigente.
  - Con sesión: `GET promociones` e `inicio` aplican `AppPromocion::aplicaA()` al perfil que calcula `Services/AudienciaCliente.php`: **segmento** (el de la ficha o su `tipo_cliente`; sin nada, Residencial), **estado de pago** (`al_corriente`, `con_adeudo`, `bloqueado`) y **servicios** contratados (`internet`, `telefonia`, `paquete`, `personalizado`, sin Eliminado/Desactivado). Dentro de cada criterio basta uno; entre criterios deben cumplirse todos.

### 3.9 Impersonación («Entrar como este cliente», item #553)
- `Controllers/Admin/ImpersonacionController.php`: `POST /portal-impersonar/{clientId}` (ruta `portal.impersonar`, requiere el permiso `portal.impersonar`) abre el guard `cliente` como ese cliente y deja la marca `portal_impersonacion` en la sesión; la sesión del admin (guard `web`) no se toca. `POST /portal/impersonacion/salir` la cierra y regresa a la ficha.
- `Middleware/PortalImpersonacion.php` (alias `portal.impersonacion`, en todas las rutas del portal): la sesión caduca a los `PORTAL_IMPERSONACION_MINUTOS` (30 por defecto) y bloquea lo sensible: pagar, cambiar contraseña, ver pagos/CLABE, login, registro, recuperar, OTP, logout y el webhook; responde 403 JSON o redirige al dashboard con aviso.
- Cada entrada y salida queda en `activity_log` con `log_name='portal-impersonacion'` (admin, `client_id`, IP).

## 4. Qué EXPONE / qué CONSUME

**Expone**
- **Rutas públicas** (`/portal/login`, `/portal/registro`, `/portal/recuperar`) y **rutas protegidas** por `auth.portal` bajo `/portal/*`: dashboard, `mi-plan`, `facturas` (+ pago), `pagos`, `consumo`, `tickets` (listar/crear/responder), `perfil` (+ cambiar contraseña), `servicios` (marketplace), `embajadores`, `flotas`, y el árbol completo de `megafamilia/*` (perfiles, dispositivos, bloqueos, horarios, geocercas, tareas, recompensas, solicitudes de permiso).
- **Webhook público** `POST /portal/openpay/webhook` — fuera del guard `cliente`, autenticado por Basic Auth con la `private_key` de OpenPay.
- **Comando artisan** `portal:test-idor` — verificación de aislamiento, solo lectura.
- **Modelo/guard de autenticación propio**: guard `cliente` + provider `portal_clients` + modelo `PortalClient`, reusables por cualquier otro código que necesite operar "como el cliente autenticado del portal" (p. ej. `CurrentClientResolver`).

**Consume**
- **Clientes** — tabla/ficha `client_main_information` (misma que edita el admin) y modelo `App\Models\Client`; el portal no duplica el maestro de clientes, solo lo lee/actualiza (contraseña, perfil).
- **Facturación** — `client_invoices`, `payments`, `payment_clabes` (tablas del módulo Finanzas/Payments, leídas directo, sin capa propia).
- **MegaFamilia** — `ParentalAccountActivationService` (fuente única de creación/reactivación de `parental_accounts`); las rutas `megafamilia/*` del portal son la superficie de escritura completa del control parental para el cliente final.
- **Embajadores (Referrals)** — modelos `ClientReferralProfile`, `Referral`, `ReferralCommission`, `ReferralProspect`, `ReferralReward`, `ReferralSetting`, vía `CurrentClientResolver` + `->forClient()`.
- **Flotas** — modelos `FleetVehicle`, `FleetMaintenance`, `FleetGeofence` + `FleetSubscriptionService`, también vía `CurrentClientResolver` + `->forClient()`.
- **Tickets** — tabla `tickets`, el mismo modelo que usa el admin (filtrado por `customer_lead = client_id`).
- **OpenPay** — SDK oficial (`Openpay` PHP SDK) directo desde `OpenpayService`, credenciales en `config('openpay.*')`/`.env` (`OPENPAY_SANDBOX`).
- **Correo** — `Mail::queue()` para el recibo de pago (`PortalPaymentReceiptMail`), vía el mailer estándar de Laravel.

> _Nota de arquitectura: el guard/provider `cliente`/`portal_clients` es una convención propia del portal (sesión separada de los usuarios internos), no un servicio compartido único listado en las reglas del proyecto — pero cualquier módulo que necesite saber "qué cliente está autenticado en el portal" debe resolverlo vía `Auth::guard('cliente')` o `CurrentClientResolver`, no inventar su propio mecanismo._

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
