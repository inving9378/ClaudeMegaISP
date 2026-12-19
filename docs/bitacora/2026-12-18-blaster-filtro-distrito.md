## 2026-12-18 — Campañas/Blaster: filtro de lugar en cascada distrito → zona → caja

**Pedido de Irving:** la zona se repite (la zona 1 existe en varios distritos), así que el filtro de
«A quién se le llama» debe ir en cascada: el distrito da las zonas, la zona da las cajas. Lo de
después de «:» es la salida del splitter en la casa del cliente y no filtra.

**Lo que se vio antes (solo lectura, dev):**
- Catálogo `nomenclatures`: Z1–Z102 existen en D1, D2 y D21 (16 cajas × 16 salidas cada una).
  Ocupadas por clientes: 1,669 en D1, 79 en D2, 0 en D21.
- Mapa de red: la zona sale del puerto PON de la OLT; cada OLT numera las suyas.
- Por dentro Blaster ya separaba D1Z1 de D2Z1, pero la pantalla tenía un solo selector de zona con
  todas revueltas y no se podía elegir un distrito.

**Hecho (rama `feat/blaster-filtro-distrito`):**
1. Servidor (`AudienciaCampana`): la audiencia guarda `distrito`; la caja dice su zona y la zona su
   distrito; si no cuadran se queda el nivel de arriba (nunca se ensancha). El resumen trae
   `distritos` con cuántos clientes tienen. Validación `^D\d+$` al guardar, activar y contar.
2. Pantalla (`CampanasAudiencia`): Distrito → Zona → Caja; cada nivel se abre al elegir el de arriba y
   cambiar uno vacía los de abajo. Zonas sin el «· D1» porque el distrito ya está elegido; WiFi como
   «WiFi 10». En la revisión cada grupo va en su fila (los tres selectores no cabían junto a los estados).
3. Campañas guardadas con solo la zona: toman el distrito de su zona (servidor y pantalla).
4. Resumen «A quién»: «Activos · Distrito 1 · Zona 1 · Caja 3».
5. Docs del módulo y guía de JARVIS regeneradas.

**Pruebas:**
- `tests/Unit/VoIP/AudienciaCampanasTest.php` 13 OK; `tests/Feature/CobranzaBlaster/AudienciaDistritoTest.php`
  4 OK (nuevo, distritos 901–903 sintéticos); `AudienciaDeudaTest` 6 OK; regresión ConmutadorCampanas,
  CampanasFijasTemporales, CanalesEnUso, LineaCampanasEncender, AuditoriaEnvio OK.
- `node --test` audienciaDeuda + audienciaDistrito (nuevo) + urlCampanas + erroresFormularioCampana: 20 OK.
- Navegador (worktree, puerto 8197, /activar bloqueado): todos 5,896 → D1 2,117 → D1·Z1 64 → D1·Z1·C1 1;
  D2 128 con sus 9 zonas; volver a «Todos los distritos» limpia zona y caja; revisión con D2·Z20 = 33;
  campaña con solo la zona guardada abre como D1·Z1 y al quitar la zona se queda D1. Claro, oscuro y
  celular revisados. Único 404: el logo del worktree.

**Pendiente:** publicar en una versión cuando Irving lo pida (junto con lo de la deuda, que tampoco
está publicado). Los 3,651 clientes con solo la nomenclatura vieja (`T0P2C8:4`) siguen sin entrar al
filtrar por lugar; traducirla a D-Z-C necesitaría la tabla de prefijos de Irving.
