## 2026-11-27 07:30 — La app de campo muestra el equipo de la orden (app 1.46, falta compilar)

**Pedido (David):** «agrega el equipo de la orden a la app de campo». Sale de la limpieza de items del mismo día: desde
#1200 Fase E4 la web enseña el equipo de la orden, y la app no.

**Servidor** (main de dev `cd107f41e`, commit `65de7ff9b`, sin migraciones):
- Llave nueva `equipo_trabajo`. No se usó `equipo` porque en la app `ot.equipo` es el equipo de red (el router) del
  cliente; el campo `equipo` de E4 solo sale en las respuestas de la web.
- `GET /talento/api/ots/hoy`: `{nombre, personas}` en cada orden asignada a un equipo o de más de una persona. Se
  calcula para toda la lista en tres consultas (`conResumenEquipo`).
- `GET /talento/api/ots/{id}`: además `lider` y `companeros`, cada uno con `eres_tu`.
- Con `ordenes_equipo` apagado (como sube a producción) no sale nada, igual que la asignación.
- Pruebas (por archivo, `megaisp_test`):
  - `EquipoOrdenAppTest` 4/4: equipo fijo, personas sin equipo, una sola persona e interruptor apagado.
  - Sin cambios: `AsignacionEquipoOrdenesTest` 10/10, `DatosCierrePlantillaTest` 3/3,
    `ContratoApiTalentoMobileTest` 5/5, `OrdenesAtrasadasTest` 3/3 y `ParticipantesOrdenD8Test` 2/2.
  - `OrdenEquipoTest` 4/5: la que falla también falla en main sin el cambio.
- Revisado en dev con un técnico real, solo lectura: «Mi día» con 13 consultas y el detalle sin equipo (orden de una
  persona). En dev no hay órdenes de equipo ahora.

**App** (TalentoEquipo master `042c27b`, rama `feat/equipo-de-la-orden`):
- «Mi día»: debajo de la dirección, «Cuadrilla Norte · 3 personas» o, sin equipo fijo, «En equipo · 2 personas».
- Detalle de la orden: sección «Equipo de trabajo» con el equipo, el líder y cada compañero; quien la ve lleva «(tú)».
- Sin endpoint nuevo, así que el modo sin señal no cambia.
- Versión 1.46 (146) en `build.gradle` y `src/config.js`. eslint: 0 errores.
- Vista previa con react-native-web a 360 px (arnés nuevo en el scratchpad de la sesión), con datos de ejemplo: las
  dos pantallas se ven bien y sin errores en consola.

**Falta:**
1. Compilar el APK 1.46 (`npm run build:apk` en `/home/meganet/TalentoEquipo`). El permiso automático de la sesión
   lo bloqueó, porque CLAUDE.md pide no compilar APKs en el servidor.
2. Con el APK: copiarlo a `public/downloads/meganetV146.apk` y registrar la versión con su migración
   (`registra_app_talento_146_para_descarga`, como la 1.45).
3. Publicar en producción (Irving), con `ordenes_equipo` apagado hasta que se decida.

## 2026-11-27 07:39 — App 1.46 compilada y registrada en dev

- David compiló el APK desde la terminal con `npm run build:apk` en `/home/meganet/TalentoEquipo`, master
  `042c27b` (BUILD SUCCESSFUL, 2 min 42 s).
- Resultado: `public/downloads/meganetV146.apk`, 56,773,938 bytes, MD5 8475c556…, versionCode 146, misma firma
  (0fd4997e…). El JS del APK trae `equipo_trabajo` y «Equipo de trabajo». La descarga en dev.meganett.com.mx responde 200.
- Registro: migración `2026_11_27_080000_registra_app_talento_146_para_descarga` (commit `6de6f992f`, main
  `dd6b4c9f7`), migrada en dev. Queda activa la 1.46 y `/talento/api/app/latest` ya la anuncia.
- `android/app/src/main/assets/index.android.bundle` queda modificado sin commitear, como en las versiones anteriores.

**Falta:** probarla en un teléfono con una orden de equipo (en dev no hay ninguna ahora) y que Irving la publique en
producción con `ordenes_equipo` apagado.

## 2026-11-27 07:56 — Orden de equipo de prueba en dev

- David: «crea una orden de equipo en dev para probarla».
- Equipo fijo #2 «Cuadrilla de prueba» en el área Planta externa: demo_tecnico_medio de líder, con demo_tecnico_bajo y
  demo_tecnico_alto.
- Orden #1734: Mantenimiento preventivo, cliente de prueba 7779, hoy a las 08:00, asignada a ese equipo. Se creó por
  `TalentoWorkOrderController::store`, la misma ruta que «Nueva orden», a nombre de prueba_admin.
- No salió WhatsApp: las cuentas demo no tienen teléfono.
- Lo que recibe la app, revisado por el servicio para los tres:
  - «Mi día»: «Cuadrilla de prueba · 3 personas»;
  - detalle: líder Demo Tecnico Medio y compañeros Bajo y Alto, con «eres_tu» en quien la ve.
- Borrar cuando se pida: la orden 1734 (con task_user, participantes y eventos) y el equipo 2.
