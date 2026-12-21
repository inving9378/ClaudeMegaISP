## 2026-12-19 12:25 — App de clientes «Mi Meganet» 2.0: pantallas propias y promociones por audiencia

Persona: david. Solo dev; nada sube a producción sin el visto bueno de Irving. Sin item del roadmap.

**Pedido:** recrear desde cero la app de clientes, azul como la de técnicos, con un banner de promociones general y por
tipo de cliente. Se eligió: pantallas propias (no el portal dentro), audiencia por segmento, estado de pago y tipo de
servicio, y que el banner salga de las promociones de la app (Configuración → Portal Cliente → Promociones de la app).

**Servidor** (rama feat/app-clientes-api, merge 0c8e7a05f, migrado en dev y en megaisp_test):
- 7a0c930b5 — `CredencialesPortal`: el portal y la app comparten quién es el cliente y si su contraseña es correcta
  (incluye el hash de #1155); el inicio de sesión del portal no cambia (AuthTest 19/19).
- a2b603a20 — migración `2026_12_19_130000`: `portal_app_llaves` (huella sha256 de la llave, vence a 90 días o al
  cambiar la contraseña) y `segmentos` / `estados_pago` / `servicios` en `portal_app_promociones`;
  `AudienciaCliente` (segmento de la ficha o su tipo_cliente, bloqueado / con adeudo = facturas Atrasadas / al
  corriente, servicios contratados).
- fc9fb8044 — `/portal/api/app`: entrar, salir, inicio, promociones, plan, facturas y enlace de un solo uso al portal
  (`/portal/app/entrar/{codigo}`, 2 minutos). Tabla propia y no Sanctum: una llave de cliente no abre rutas de la app
  de campo (probado). Sin sesión (app 1.0 y conmutador de Blaster) solo salen las promociones generales. Contrato en
  `docs/portal-cliente/app-clientes-api.md`.
- 666e7a0ee — pantalla de Promociones: elegir a quién le sale cada una; lista vacía = todos.
- Pruebas: AppClientesApiTest 10/10 (nueva), PromocionesAppTest 5/5, AuthTest 19/19, ConmutadorCampanasTest 16/16.
  AislamientoTest 9/11 igual que en main (2 errores previos: variable sin definir en la prueba y columna de MegaFamilia).
- En dev: 4 promociones de ejemplo (general «Paga en línea» como aviso al abrir; «Ponte al corriente» para con adeudo y
  bloqueados; «Tu internet al doble» para quien tiene internet; «Internet para tu negocio» para Negocio, PyME y
  Dedicado). Recorrido completo por http contra dev con un cliente temporal (residencial, con adeudo, con internet):
  vio las 3 que le tocan y no la de negocio; el enlace al portal sirvió una vez; al salir la llave dejó de servir.
  Cliente, usuario temporal y sesión borrados al terminar.

**App** (/home/meganet/MeganetClientes, master 780f1da): reescrita en React Native con pestañas Inicio, Facturas,
Mi plan y Cuenta; azul #1565C0 de la app de técnicos, claro y oscuro; banner que avanza solo, aviso al abrir una vez
por día; pagar y soporte abren el portal ya con sesión. versionCode 2 / 2.0, mismo paquete y firma (actualiza a la
1.0). tsc y eslint sin errores, jest 4/4, bundle sin errores. `bash scripts/compilar.sh dev|prod` compila contra dev
(http solo a 192.168.105.11, network_security_config) o producción y deja el APK en public/downloads.

**APK de prueba:** David compiló \`bash scripts/compilar.sh dev\` → \`public/downloads/mimeganet-v2.0-dev.apk\` (57 MB,
versionCode 2 / 2.0, apunta a dev; solo abre en la red de la oficina). Se ignoraron en git los archivos que genera el
bundle al compilar (master 46af834 de la app).

**Falta:** la versión de producción de la app (\`compilar.sh prod\`) no funciona hasta que el servidor de esta API esté
publicado y aplicado en producción; publicar necesita el visto bueno de Irving.
