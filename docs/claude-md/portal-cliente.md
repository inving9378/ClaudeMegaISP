# Portal Cliente: estado e implementado

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## HOJA DE RUTA — Items pendientes

### Portal Cliente — estado al 2026-06-15

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **OpenPay producción** | Completar certificación + cambiar llaves en `.env` + `OPENPAY_SANDBOX=false` | ⏳ Config | Alta |
| **Webhook OpenPay** | Activar URL en dashboard OpenPay al publicar subdominio/SSL | ⏳ Config | Alta |
| Portal: subdominio + SSL | Configurar `portal.meganet.mx` con nginx + certbot. **Al publicar HTTPS, aplicar de una vez en el mismo corte**: `SESSION_SECURE_COOKIE=true` en el `.env` de PROD (.198) + warm-up (`config:clear && route:clear && queue:restart`, NUNCA `config:cache`) + probar login. Dejar `false`/vacío mientras siga por HTTP (si no, la cookie no viaja y rompe login). Acción manual de Irving en el box de prod — el circuito de dev no toca .198 (item roadmap #157). Receta copiar/pegar lista en `deploy/README-session-secure-cookie-prod.md`. | ⏳ Pendiente | Alta |
| Portal: CFDI timbrado | Generar PDF/XML de facturas fiscales desde el portal | ⏳ Pendiente | Media |
| Portal: cobro/tarifas premium MegaFamilia | Planes de pago MegaFamilia vía OpenPay | ⏳ Pendiente | Media |
| Portal: notificación pago por email | Enviar recibo al email del cliente tras pago OpenPay | ⏳ Pendiente | Media |
| Admin: migración base64 → bcrypt | `users.password` de base64 a bcrypt (admin interno) | ⏳ Pendiente | Baja |

### Portal Cliente — implementado y cerrado

| Item | Commits |
|------|---------|
| ✅ Guard `cliente` + auto-registro (originalmente bcrypt/`portal_password`; el login fue reapuntado a `password` plano en Fase 2 — ver sección **Autenticación** arriba) | fc13436 |
| ✅ Facturas (lectura, solo propias, anti-IDOR 404) | fc13436 |
| ✅ Pagos + CLABE (lectura) | fc13436 |
| ✅ Tickets (lectura + crear + responder) | fc13436 |
| ✅ Consumo (fix dual-pattern Meganet{id}/Meganet__{id}) | fc13436 |
| ✅ MegaFamilia activable (hardened para 878 CMI sin users) | 5f2cf26 |
| ✅ MegaFamilia — funciones cliente: perfiles, dispositivos, bloqueos, horarios, geocercas, tareas/recompensas, solicitudes, estadísticas (`/portal/megafamilia`) | 78ae1e4e (merge circuito #150, 2026-07-12) |
| ✅ Tests aislamiento (11 tests, DatabaseTransactions, sin migrate:fresh) | fc13436 |
| ✅ Editar perfil de contacto con audit trail (portal_profile_change_log) | 0329a1d |
| ✅ UX: estados vacíos en todas las vistas, responsive móvil, dark mode badges | c830944 |
| ✅ Tests auth (16 tests: login/registro/recuperar/rate-limit/anti-enum/guard) | 9340008 |
| ✅ OpenPay sandbox: SDK+config+OpenpayService+portal_payment_attempts | 8bade1d |
| ✅ OpenPay: modal tokenización en navegador (openpay.js, device_session_id) | dbdef17 |
| ✅ OpenPay: cargo síncrono + scope + idempotencia + write-back a payments | f167d90 |
| ✅ OpenPay: webhook de conciliación (listo, pendiente URL en dashboard) | e448008 |
| ✅ OpenPay: botón Pagar activo en facturas pendientes (sandbox) | 7f44adf |
| ✅ Tests OpenPay (6 tests: scope/idempotencia/completed/failed/pagada/auth) | 796513f |
| ✅ Flotas (item #152) — panel "Mi Flota" solo lectura, scope `fleet_vehicles.client_id` + tracking (última posición/estado en vivo) | cd25a346+de850de2+0b557790 |
