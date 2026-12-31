# Auditoría de completitud — Portal de Pago (parte de #3609, item #3669)

Fecha: 2026-12-30. Solo lectura del código; no se cambió nada de la app. El módulo toca dinero (concilia pagos y marca facturas pagadas), así que los items nuevos son SOLO de documentación; todo lo demás va al item de decisiones de Irving.

## 1. Inventario
- **Código:** `app/Modules/Addons/PortalPago/` (~2,400 líneas): `PublicPagoController`, 4 controladores admin (`Conciliacion`, `Cuentas`, `Links`, `Dashboard`), `CepValidatorService`, `ConciliacionService`, `PortalPagoLinkService`, drivers `BanxicoCepDriver`/`ManualCepDriver`, `EnviarRecurrentesCommand`, 4 modelos, `routes.php` (65 líneas).
- **Pantallas (GET con vista):** públicas `/f/{token}` y `/f/{token}/estado`; admin `/pagos`, `/pagos/conciliacion`, `/pagos/cuentas`, `/pagos/links`, `/pagos/comprobante/{report}` (descarga).
- **Vue:** `resources/js/components/module/portalpago/` (`PagosDashboard`, `PagosConciliacion`, `PagosCuentas`, `PagosLinks`), registro en `resources/js/registro/pagos.js`.
- **Endpoints:** 3 públicos (`throttle:10,1`) y 12 bajo `/api/pagos/*` (`routes.php:42-64`).
- **Permisos:** `pagos.view`, `pagos.conciliar`, `pagos.cuentas.manage`, `pagos.links.manage` (`module.json`). `pagos.links.manage` dice «reenviar y expirar», pero no hay ruta de reenviar ni de expirar.
- **Pruebas:** **ninguna** propia. Solo `ModuleLifecycleServiceKeepDataTest` menciona el módulo (ciclo de vida). Sin pruebas JS.
- **Docs:** `docs/modulos/portalpago.md` (vigente salvo un dato: §3.5 dice que el comando recurrente NO está en el schedule; hoy sí lo está, apagado por `config('pagos.recurrentes_cron_enabled')`, `app/Console/Kernel.php:235`; además existe `pagos:verificar-recurrentes`, Kernel l.317, que la doc no menciona).
- **Hoja de Ruta existente:** #346 (endpoints declarados) y el #163 (recurrencia, q1) ya hechos; no hay items abiertos del módulo.
- **Aclaración:** el cobro con tarjeta OpenPay vive en `PortalCliente` (otro módulo) y no se audita aquí.

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Liga única por factura con token, monto, referencia `PP{10}` y expiración | hecha |
| 2 | Pantalla pública de pago (CLABE, monto, días restantes), 404 neutro | hecha |
| 3 | Reporte de clave de rastreo + comprobante privado | hecha |
| 4 | Validación CEP Banxico con match de 3 condiciones y modos banxico/manual/hybrid | hecha |
| 5 | Conciliación automática (Payment, factura pagada, `InvoicePaid`) | hecha |
| 6 | Bandeja de conciliación manual (aprobar/rechazar, comprobante autenticado) | hecha |
| 7 | CRUD de cuentas de cobro (CLABEs) | hecha |
| 8 | Generar ligas desde admin (buscar cliente, facturas pendientes) | hecha |
| 9 | Dashboard de KPIs | hecha |
| 10 | Recurrencia asistida (comando, schedule apagado por interruptor) | hecha |
| 11 | Pantalla de estado para el cliente | hecha |
| 12 | Reenviar o expirar una liga a mano | falta (el permiso lo promete, sin ruta) |
| 13 | Alta/edición de recurrencias desde pantalla | falta (solo existe el modelo y el comando) |
| 14 | Envío real de la liga recurrente por WhatsApp | parcial (solo se loguea; decisión de Irving) |
| 15 | Pruebas de la liga y la pantalla pública | falta |
| 16 | Pruebas de CEP (guards, match de 3 condiciones, driver Banxico simulado) | falta |
| 17 | Pruebas de conciliación y bandeja (aprobar/rechazar, permisos) | falta |
| 18 | Pruebas de cuentas, ligas admin, dashboard y recurrentes | falta |
| 19 | Pruebas JS de las 4 pantallas | falta |
| 20 | Documentación al día (schedule, `verificar-recurrentes`, flujos, tabla de pruebas) | parcial |
| 21 | Guía de JARVIS del módulo | falta (`asistente:aprender portalpago`) |
| 22 | Contrato en `docs/contratos/` | falta |

**Avance real: 11 hechas + 2 parciales×0.5 + 9 faltan×0 = 12 de 22 ≈ 55 %.**
(Funciones de código: 11 de 14 ≈ 79 %; lo que baja el número es que no hay una sola prueba.)

## 3. Items nuevos
(Solo documentación, sin código ni dinero; las pruebas y cambios de comportamiento van al item de decisiones.)

ITEM | Finanzas · Portal de Pago: poner la documentación al día | A | En `docs/modulos/portalpago.md` corregir §3.5 (el comando `pagos:enviar-recurrentes` sí está en `app/Console/Kernel.php:235`, apagado por `config/pagos.php` → `recurrentes_cron_enabled`) y documentar `pagos:verificar-recurrentes` (Kernel l.317, leer su clase antes de describirlo); aclarar que `pagos.links.manage` hoy no tiene reenviar/expirar. Terminado = documento commiteado y `git grep` de cada ruta o clave citada sin referencias rotas. Decisión recomendada: solo describir lo que el código hace hoy.
ITEM | Finanzas · Portal de Pago: flujos y tabla de pruebas en la documentación | A | Agregar a `docs/modulos/portalpago.md` una sección «Flujos» (generar liga, cliente reporta, CEP valida, conciliación automática, caída a bandeja manual, recurrencia) y una tabla «Pruebas por función» que diga cuáles existen (hoy ninguna) y cuáles se proponen (filas 15-19 de esta auditoría). Terminado = documento commiteado y `git grep` de las rutas citadas sin referencias rotas. Decisión recomendada: la tabla marca «sin prueba» honestamente; no se escribe código de prueba en este item.
ITEM | Finanzas · Portal de Pago: contrato inter-módulos en docs | A | Crear `docs/contratos/portal-pago.md` con el mismo formato de los demás de esa carpeta: qué expone (rutas `/f/*`, evento `InvoicePaid`), qué consume (`ClientInvoice`, `Payment`, `User::systemBot()`, Banxico) y que `PortalCliente\PortalPagoController` (OpenPay) es otro módulo. Terminado = archivo commiteado y referencias verificadas con `git grep`. Decisión recomendada: solo documento, sin tocar `module.json`.
