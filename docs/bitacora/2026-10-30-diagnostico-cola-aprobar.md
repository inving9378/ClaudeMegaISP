## 2026-10-30 19:55 — Diagnóstico «80 en cola sin terminal» (complemento al destrabe de otra sesión)

Otra sesión ya había hecho el destrabe principal a las 19:40 (`docs/bitacora/2026-10-30-destrabe-cola-circuito.md`,
quedó sin commitear en el worktree `/var/www/megaisp-panorama`): 13 items devueltos al pool, 6/6 terminales con trabajo.

**Lo que agrega esta sesión:**
- El número venía de `estado_cola = en_cola` (estación «listo»): 82 items; solo 1 era tomable de verdad.
  Desglose por `motivoNoDespachable()` + dependencias: 24 apartados del pool, 24 esperando a otro item, 12
  paraguas, 6 secciones de #554 en orden, 4 anti-bucle, 2 sin aprobar (B), 1 sesión supervisada, 1 tomable.
- **Causa de fondo nueva:** «Aprobar» en la Torre solo ofrece «Quitar el freno y aprobar» para el freno humano.
  Para el freno automático (cerrar-vuelta #1078, anti-bucle, JARVIS) devuelve 422 y el item sigue fuera aunque
  Irving lo apruebe. Casos: #972, #965, #1092, #600, #987 (+#1000 por jarvis-mecanico).
- Escrituras (BD dev, `roadmap_items`, con log): «Meter al circuito» a #972, #965, #1092 (#987 no: espera merge con
  conflicto); #600 con `depende_de += 570` (su freno decía que espera el merge de #570, fuera de main; una terminal
  lo tomó en los segundos entre ambos pasos).
- #1110 nunca llegó a la cola de merges (sin resultado registrado): mergeado por `circuito:integrar --force` +
  `circuito:merge-run` (72347ccd2), migraciones aplicadas, `permission:cache-reset`.
- Items: #1118 (prueba de herramientas de solo lectura; ya en main, 3/3 OK), #1121 (aprobar suelta el freno
  automático, al frente), #1122 («en cola» solo para lo tomable).
