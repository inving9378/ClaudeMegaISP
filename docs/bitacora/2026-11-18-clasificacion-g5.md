## 2026-11-18 23:00 — Clasificación G5 (CRM, Vendedores, MegaFamilia, GestionRed, Roadmap/Circuito CC, Torre) — item #1787

Conteo: **A = 4 · B = 16 · C = 6** (26 items). Solo lectura del código; solo se tocó el estado de los A.

### A — destrabados (aprobado_revisor, sin motivo, excluir_pool_automatico=false)
- #554 — épica paraguas CRM empresarial: sin código propio, cierra con sus hijos; dev-only.
- #1036 — épica paraguas de la Panorama de la Torre: solo interfaz, dev-only.
- #1232 — marcar 5 items como solo_humano: solo dev, aditivo; el bloqueo era un consejo del clasificador, no un freno.
- #1730 — rutas OLT sin permiso: Irving ya eligió q1/q2/q3 y está descompuesto en 3 fases; falta ejecutar en dev.

### C — propuesta de cierre (no se cierran aquí)
- #72 — el backend FCM HTTP v1 ya quedó hecho; lo que resta (proyecto Firebase y credenciales) vive en #616 y #1133.
- #558 — CRM-E 04: la Fase 1 ya está en main; lo abierto es #965, seguimiento aparte.
- #1030 — el diagnóstico solo lectura ya se entregó; el seguimiento es #1036.
- #1719 — revisión de calidad Vendedores/CRM hecha (reporte en 2026-11-18-item-1719.md; hallazgo #1752).
- #1721 — revisión de calidad GestionRed hecha (2026-11-18-item-1721.md; respuesta #1730).
- #1722 — revisión de calidad Torre hecha (hallazgo #1741).

### B — para Irving (no se destraban)
- #703 — la pantalla de «apps permitidas» es del repo de la app móvil, y las terminales no pueden guardar ahí; requiere sesión con una persona presente.
- #1051 — auditoría «nada de clientes reales»: toca datos de clientes y está detenida hasta cerrar la Fase 4 de #988.
- #1208, #1217, #1218 — bloqueo de vendedor tras 3 descomisiones: toca dinero (comisiones); la política del §6 la cierra Irving.
- #1229, #1231, #1393 — candado solo_humano y aprobación desde terminal: seguridad de la aprobación; decisión de Irving.
- #1394 — revisión de las 22 integraciones sin aprobación registrada: la hace Irving.
- #1605, #1611 — OLTs: credenciales cifradas, OLT piloto y laboratorio real; ramas esperando merge de Irving.
- #616 — paraguas Firebase de MegaFamilia (credenciales).
- #1133 — ver mensaje abajo.
- #566 — firma electrónica de contratos desde el expediente: datos de clientes y proveedor de firma.
- #568 — reparto de permisos comerciales a roles: lo decide Irving.
- #569 — cierre de la épica CRM: Irving dijo el 18-nov que espera el caso real y no se despacha.

### Mensaje llano para Irving — #1133 (Firebase de MegaFamilia)
**Pregunta:** ¿Quieres crear tú el proyecto de Firebase de MegaFamilia y entregarme las credenciales?

Pasos para copiar y pegar (en una terminal del servidor, nunca en el repo):
1. En https://console.firebase.google.com crea un proyecto y registra la app Android `com.meganet.megafamilia`.
2. Descarga `google-services.json`; en Cuentas de servicio genera la llave privada JSON.
3. Copia la llave al servidor: `sudo install -m 640 -o www-data -g www-data llave.json /etc/megaisp/firebase.json`.
4. Agrega al `.env` de dev, sin usar el Edit tool: `printf 'FIREBASE_PROJECT_ID=<ID_DEL_PROYECTO>\nFIREBASE_CREDENTIALS_PATH=/etc/megaisp/firebase.json\n' | sudo tee -a .env`. Después `sudo chown meganet:www-data .env`.
5. Corre `php artisan config:clear && php artisan queue:restart`.
6. Entrega `google-services.json` por el canal privado (no al repo) para compilar el APK.

### Frontera dura de Irving (22:25) que no caen en G5
Los redacta la terminal de su grupo: #82 (Flotas), #522/#1059/#1061 (Facturación), #67 (CobranzaBlaster), #1279/#1206 (Talento), #1180 (Seguridad), #1593 (MapaRed), #1762 (Usuarios). Solo #1133 es de G5.
