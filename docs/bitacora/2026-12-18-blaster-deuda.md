## 2026-12-18 12:05 — Campañas/Blaster: la campaña nueva abre sin filtros y con la deuda a elegir

**Pedido de Irving:** en dev hay 2,047 clientes Activos y al crear una campaña salían muchos menos.
«No necesariamente vas a crear campañas para los que deben […] por defecto abrir sin filtros, luego
seleccionar estado y la condición si debe o no debe; no todas las campañas son para morosos».

**Causa:** el motivo de la campaña nueva arrancaba en «Cobranza», y eso marcaba «Solo los que deben»
(con factura vencida hace 1 día o más). De los Activos con teléfono solo 379 deben.

**Cambio (rama `feat/blaster-condicion-deuda`):**
- La campaña nueva abre con motivo «Aviso», los tres estados (Activos, Bloqueados, Inactivos) y la
  deuda en «Todos»: 5,896 clientes en dev. Elegir el motivo «Cobranza» sigue proponiendo «Los que
  deben» y el mensaje de saldo.
- La casilla «Solo los que deben» pasa a «Deuda»: Todos / Los que deben / Los que no deben. «No deben»
  = ninguna factura vencida con saldo, con los mismos días que «deben», así que entre las dos están
  todos (dev, 1 día: 1,064 + 4,832 = 5,896).
- Se guarda como `audiencia.no_deben` (sin migración: la audiencia ya es JSON). Con «solo los que
  deben» no cuenta y no se guarda. La carga de cada día lo vuelve a usar. Campañas anteriores: sin
  `no_deben` = a todos, como antes.
- Igual en el alta, la fija y la revisión antes de llamar; los resúmenes («A quién», Excel) lo dicen.

**Revisión:**
1. Pruebas: `tests/Feature/CobranzaBlaster/AudienciaDeudaTest.php` (6, nueva),
   `tests/Unit/VoIP/AudienciaCampanasTest.php` (11), `tests/js/audienciaDeuda.test.mjs` (4, nueva) y
   regresión de Campañas (AuditoriaEnvio, CanalesEnUso, LineaCampanasEncender, DashboardSql,
   LlamadaVivaSinCdr, OriginateSinRespuesta, CampanasFijasTemporales, ConmutadorCampanas): todo en verde.
2. Diff contra lo acordado, punto por punto.
3. Punta a punta en el navegador con datos de dev (worktree servido aparte): claro, oscuro, celular y
   revisión antes de llamar, con las peticiones a `/activar` bloqueadas en el navegador. El borrador
   de prueba (id 4) se borró.
4. Cacería de bugs (lógica de negocio): al activar, el servidor vuelve a armar la lista (quien empezó
   a deber no entra); la audiencia guardada solo acepta sus llaves; una campaña activada no cambia su
   deuda. Sin hallazgos.

Consulta «no deben» en dev: ~0.7 s, igual que «deben».
