## 2026-12-02 12:49 — La rama de Marketing se puede probar en el 8081

Pedido de Irving en la sesión de guardia: que el trabajo de la rama de Marketing (`feat/marketing-a-dev`) se vaya
subiendo al 8081 para probarlo antes de decidir su mezcla a main. Nada va a main ni a producción.

- Vista previa nueva `preview/mapa-y-marketing` (worktree `/var/www/megaisp-cc`, 8081) = `preview/mapa-28nov`
  (mapa de red pendiente del visto bueno visual) + `feat/marketing-a-dev` en bf405e1db. Mezcla df3aac618, sin choques.
  Como esa rama ya trae main V1.110, el 8081 también trae main al 2-dic.
- Compilación del 8081 por `deploy/circuito/npm-build.sh`: 12:46–12:48, rc 0, carga máxima 5.04, steal 7 % al arrancar.
- Comprobado con sesión de prueba: `/marketing`, `/marketing/campanas-360`, `/integraciones/claves-api` y `/mapa-red` responden 200.
- Respaldo antes de migrar: `/var/backups/mysql/marketing_generated_content-antes-henry-8081-20261202-1244.sql.gz` (208 filas).
- **Migraciones pendientes, decisión de Irving:** `2026_11_14_100000_agrega_estado_editorial_a_marketing_generated_content`
  y `2026_11_14_110000_crea_entrada_prospectos_sofia` (ambas aditivas con `down()`). El candado de migraciones no
  las deja correr desde una rama sin camino a main; la única vía es `--force-uncommitted` (queda auditada), que la
  sesión de guardia no puede usar por su cuenta. Sin ellas, la biblioteca y el calendario de la Fase 3 y la entrada
  de prospectos de Sofía fallan; el resto de Marketing funciona.
- Seguimiento: un vigilante revisa las ramas de Marketing y, cuando hay commits nuevos que llevan 15 minutos quietos,
  se juntan al 8081 con una sola compilación. Las migraciones nuevas se muestran a Irving antes de aplicarse.
- Se avisó a la sesión de Marketing que ya puede probar en el 8081.
