## 2026-12-25 — Calificación de atención: el sistema le llama al cliente que habló con Mostrador

**Qué se pidió (Romelio):** para la evaluación «Atención al cliente» de las reglas de desempeño, una campaña que a las horas elegidas de
una llamada le llame a ese cliente, le diga nombre y apellido de con quién habló en Mostrador y le pida calificar del 1 al 5.

**Decisiones de Romelio:** solo cuentan las llamadas que Mostrador recibe (no las que hace), y las encuestas de los tickets siguen: las
dos se promedian juntas.

**Qué se hizo:**
1. Motivo nuevo en Campañas/Blaster, «Calificación de atención», con sus horas, cada cuándo repetirle al mismo cliente y desde cuántos
   segundos cuenta una llamada. Sin lista de clientes: entran solos. Detalle en `docs/modulos/cobranzablaster.md`, sección 8.
2. La nota la guarda la central en el registro de la llamada y un cron de cada minuto la pasa a la tabla de encuestas de Talento. No
   depende del servicio que escucha a la central: si estuvo caído, la nota no se pierde.
3. Reglas de desempeño dice si la llamada automática está encendida y lleva a verla o a crearla.
4. De paso: al buscar qué tickets ya tenían encuesta, una encuesta sin ticket hacía que la consulta no devolviera ninguno (`NOT IN` con
   nulos). Corregido antes de que existieran encuestas sin ticket.

**Migraciones:** `2026_12_25_100000` (encuestas sin ticket, con su llamada) y `2026_12_25_100100` (motivo nuevo y sus datos en campañas).
Se pueden deshacer. No cambian datos.

**Cómo se probó:** pruebas automáticas; el plan de marcado en un Asterisk aparte de la misma versión, marcando 4, 2, 5 (colgando en
seguida), 8 y luego 3, y sin marcar; las pantallas en navegador con datos inventados en la base de pruebas. No se le llamó a ningún
cliente.

**A saber:**
- Solo una campaña de este motivo puede estar activa.
- Una persona de Mostrador sin extensión propia no se califica por llamada.
- El plan de marcado cambia de versión (conmutador v5). Se regenera solo antes de la primera llamada; «Instalar dependencias» de VoIP
  también lo deja listo.
