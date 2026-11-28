## 2026-11-20 00:00 — Hoja de visto bueno · CRM, Talento, DevTools y circuito (item #1922)

Solo lectura: no se mezcló ni se movió ninguna rama. Mezcla medida con
`git merge-tree --write-tree main <rama>` contra `main` al momento de escribir esto.
Todas las ramas están en «Esperando merge de Irving» (auto-merge de B y C en pausa).
**Ninguno de los 15 tiene capturas** (`/home/meganet/circuito/capturas-<id>/` no existe en ningún caso).

| # | Qué cambia (antes → ahora) | Ruta a revisar | Capturas | Mezcla limpio (atrás de main / commits propios) | Pruebas según el cierre |
|---|---|---|---|---|---|
| 561 | Plantillas Markdown de CRM Empresarial salía en blanco → ahora carga (las llaves de ejemplo de variables ya no se toman por código). | 8081: `/crm-empresarial/plantillas-markdown` | sin capturas | Sí (134 / 4) | Blade compila y artisan bootea. **Falta** validación visual claro/oscuro. |
| 566 | No había forma de enviar a firma desde el expediente → se puede enviar propuesta/contrato; al firmar todos el contrato queda firmado y bloqueado, la propuesta pasa a aceptada. Solo API (estado, reenviar, cancelar). Incluye los commits de #561. | API `/crm-empresarial/api/expedientes/{id}/firmas`; la pestaña visual queda en #1837 | sin capturas | Sí (39 / 8) | FirmaExpedienteTest (5) y PlantillaMarkdownServiceTest (2) verdes en `megaisp_test`; `route:list` OK. |
| 1202 | En Mi día las órdenes de planta externa no distinguían una caja de otra → ahora muestran «Zona 3 · Caja 12» bajo «#N · Tipo». | `/talento/portal` → Mi día, con una orden de planta externa asignada | sin capturas | Sí (218 / 1) | `php -l` y `npm-build.sh` OK. |
| 1289 | El número de serie de la foto de evidencia se perdía → el servidor ya lo guarda. La app aún no lo envía ni lo mete en la cola sin conexión (sub-item #1742). | `/talento` (efecto visible solo con la app) | sin capturas | Sí (3 / 1) | `php -l` y bootea. Faltan pruebas Feature del serial. |
| 1295 | La terminal de DevTools solo copiaba el historial → ahora trae botón de descargar `.txt` y lupa de búsqueda con anterior/siguiente. | `/devtools` → pestaña Terminal → botones del encabezado | sin capturas | Sí (179 / 2) | `npm-build.sh` compila OK. Sin prueba visual. |
| 1801 | El expediente del prospecto no mostraba contratos → pestaña Contratos (folio, tipo, firma, precio, fechas) y botón de descarga Word/PDF, con permiso `contratos.descargar`. | `/crm` → prospecto → Expediente → Contratos | sin capturas | Sí (134 / 1) | `php -l`, rutas y build npm OK. Sin prueba Feature citada. |
| 1824 | Un item que dependía de otro en «Esperan tu merge» se quedaba parado → ahora arranca sobre la rama del previo y el previo entra primero a main. | `/releases` → Hoja de ruta (item con `depende_de` sobre un previo en Esperan tu merge) | sin capturas | Sí (39 / 5) | EncadenarPrevioEsperandoMergeTest 4/4. |
| 1880 | Las terminales podían hacer `chmod/chown/rm -r` fuera de su worktree → guardia que lo bloquea, helper de sesión de navegador y alerta de permisos de `storage/framework/sessions` en la Torre. **Falta** cablear el hook en `.claude/settings.json` del principal (no versionado). | `/releases` → Torre → alertas del watchdog | sin capturas | Sí (66 / 4) | `guardia-permisos.sh` 15 casos OK; `sesion-navegador.php` probado. |
| 1886 | Con la última medición de cuota de 1–24 h el circuito bajaba a 4 terminales → ahora usa ese porcentaje (>80 % pausa, si no tope normal). | `/releases?tab=configuracion` (texto del ritmo) | sin capturas | Sí (58 / 2) | RitmoCircuitoLimiteTest 4 pasan; `php -l`. |
| 1887 | La medición de cuota solo se renovaba si corría una vuelta → comando `circuito:cuota-renovar` cada 5 min, sin llamadas de IA. | `/releases` → Torre → cabecera de cuota | sin capturas | Sí (58 / 1) | CuotaRenovarCommandTest 3/3; `php -l`. |
| 1896 | El endpoint de cola de la Torre no daba el detalle del ritmo → ahora devuelve `ritmo_detalle` (motivo, % de cuota, hora de medición). | `/releases` (endpoint `/api/roadmap/torre/cola`) | sin capturas | Sí (58 / 1) | `php -l` y artisan OK. Sin prueba Feature. |
| 1897 | La pestaña Configuración no decía el ritmo → línea «Ritmo: hasta N terminales — cuota X % medida a las HH:MM» (sin medición lo dice; cuota alta → 0). Depende de #1896. | `/releases?tab=configuracion` | sin capturas | Sí (56 / 1) | Build con semáforo OK. Sin prueba visual. |
| 1911 | Menú de Talento sin «Mi espacio» → entrada «Mi espacio» (a tu ficha propia), oculta mientras `UNIFICACION_MI_ESPACIO_MENU_N21` esté apagado; el menú actual no cambia. | `/talento/portal` (con interruptor encendido) | sin capturas | Sí (33 / 1) | Tinker: OFF no aparece, ON sí; `php -l` y JSON válido. |
| 1912 | Entrar a Talento sin ficha de colaborador daba 403 → aviso claro, sin crear ficha; tras interruptor `UNIFICACION_FICHA_PROPIA_SIN_FICHA_N22` apagado. Estado del item: `aprobado_revisor`. | `/talento` (usuario sin ficha, interruptor encendido) | sin capturas | Sí (33 / 1) | `php -l` y render de vista OK. |
| 1920 | El correo externo de avisos comerciales ya estaba apagado → ahora tiene un segundo candado: aun encendido el flag solo registra en log (dry-run) hasta `crm.avisos.correo_externo` = live. | `/crm-empresarial` (sin cambio visible; ver log) | sin capturas | Sí (2 / 1) | `php -l` y boot de artisan. Sin prueba Feature. |

### Mezcla
Las 15 ramas mezclan limpio hoy (código 0). Ninguna choca. Notas de orden:
- #566 trae dentro los commits de #561: mezclar #561 primero (o #566 solo).
- #1897 depende de #1896; #1886/#1887/#1896/#1897 tocan el mismo frente (ritmo).
- Las que van más atrás de main (#1202: 218, #1295: 179, #561/#1801: 134) pueden volverse a chocar si main toca esos archivos; conviene mezclarlas pronto.

### Orden sugerido de revisión
Ninguno tiene capturas, así que el criterio es: mezcla limpio y mejor cobertura de pruebas, luego lo visual.
1. **Circuito con pruebas Feature:** #1824, #1886, #1887, #1880 (la guardia exige además cablear el hook a mano).
2. **Torre del ritmo:** #1896 → #1897 (revisar la línea en `/releases?tab=configuracion`).
3. **CRM:** #561 → #566 → #1801 (los tres con revisión visual pendiente), luego #1920.
4. **Talento (detrás de interruptor apagado, bajo riesgo):** #1911, #1912, #1289, #1202.
5. **DevTools:** #1295 (revisión visual de los botones).

Conflictos: ninguno. Atrasados: #1202, #1295.
