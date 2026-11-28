# Release y deploy: historia resuelta y análisis

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

### Infraestructura de producción — verificación pendiente

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Índice unique de `plan_bundles` (RESUELTO en dev — item #147)** | Re-habilitado el índice unique (`plan_bundles_bundle_plan_type_unique` sobre `bundle_id, plan_bundle_id, plan_bundle_type`) en la migración `2026_06_17_145346_add_unique_to_plan_bundles.php` — el `up()`/`down()` estaban comentados en el archivo pero el índice **ya existía aplicado** en la BD de dev compartida (creado por el commit original `148f3dec` antes de comentarse; `migrate:status` lo muestra `Ran` batch 525) y `0` duplicados verificados (`plan_bundles` 107 filas). El archivo solo estaba desincronizado de lo ya aplicado. **PROD sigue sin verificar** (duplicados no depurados ahí) — pero queda protegido por el `migrate_dryrun` del pipeline de deploy, que usa **exactamente este caso** (unique contra duplicados de `plan_bundles`) como ejemplo documentado de fallo dependiente-de-datos que aborta el deploy sin dañar prod; si prod tiene duplicados, el dry-run lo atajará antes del `migrate` real. | ✅ Resuelto (dev) | — |
| **Retención de respaldos por versión (RESUELTO — item #146)** | `storage/backup_test/{version}/{version}.zip` se acumulaba ~135 MB/versión sin límite. Comando `php artisan backups:purge-test` (commit `701fd574`, keep-last-N por mtime, dry-run por defecto, solo toca `{V}/{V}.zip` con match exacto) ya existía pero no corría solo. Agregado a `Kernel.php`: `backups:purge-test --force` diario **02:20** (keep=7 por defecto), análogo a la retención de 14 días de `backup_db:process`. | ✅ Resuelto | — |
| **Bug Reintentar deploy (RESUELTO)** | `DeploymentController::retry` despachaba `DeployJob::dispatch($newLog)` con un solo argumento → `Too few arguments, at least 2 expected` (`DeployJob` exige `version` obligatoria). Corregido para despachar con `(log, version, title)` tomando la version/title de la release del deploy original. | ✅ Resuelto | — |
| **Bug git_commit dependiente del idioma (RESUELTO)** | El paso `git_commit` detectaba "nada que commitear" parseando el texto inglés `nothing to commit` del output, pero el git del server responde en **español** → un árbol limpio (commits ya hechos, solo falta pushear) se trataba como **fallo** (exit 1) y cortaba el deploy. Corregido: (1) `LC_ALL=C/LANG=C` en `buildEnv()` para salida de git en inglés en todo el pipeline; (2) detección previa independiente del idioma con `git diff --cached --quiet` (stage vacío → commit `skipped` como éxito, no fallo). | ✅ Resuelto | — |
| **Bug tag lightweight no llegaba a origin (RESUELTO)** | `git_tag` creaba un tag **lightweight** (`git tag {version}`) y `git push origin main --follow-tags` solo empuja tags **anotados** → el tag nunca llegaba a GitHub (commits sí). Corregido a `git tag -a {version} -m "Release {version}"`. El tag `V1.2.1` (creado antes del fix) se subió a mano con `git push origin V1.2.1`. | ✅ Resuelto | — |

## HOJA DE RUTA — Items pendientes

### Seguridad del pipeline de release — staging amplio (RIESGO)

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Pipeline de release hace `git add -A` amplio del working tree** | El paso `git_add` (`config/deployment.php`) ejecuta `git add -A` → barre **cualquier** archivo modificado/sin trackear del working tree al commit de release y lo empuja a `origin/main` (`git push origin main --follow-tags`). Evidencia real: V1.2.1 (`d472f1f5`) barrió `CLAUDE.md` y `public/js/app.js` que estaban sin commitear. El guard `executeSecretCheck` (`DeploymentService.php`) es **denylist** (solo `.env*`, `.pem`, `.key`, `credential`, `secret*.{json,yaml,yml,txt}`) → NO cubre `public/csv/`, backups `.sql/.gz`, `id_rsa`, `.p12/.crt`, `.token`, ni archivos arbitrarios. **Riesgo: un secreto o export de `public/csv/` sin commitear se empujaría a `origin/main`.** Migrar staging de denylist a **allowlist** (que el pipeline solo agregue los artefactos que él mismo construye/versiona, nunca `git add -A`). | ✅ **Resuelto** (commits c959e021 + 26d85aa1): paso `git_staging_gate` (allowlist, defensa primaria) + `git_add` explícito de 4 rutas; denylist conservado como 2ª capa | **Alta** |
| **`mix-manifest.json` gitignored no se despliega → cache-busting stale** | `public/mix-manifest.json` está en `.gitignore:24` y no se trackea, pero la app usa `mix()` en runtime (`head.blade.php`, `vendor-scripts.blade.php`). El remoto (`git checkout`, sin npm) no lo regenera ni lo borra → usa un manifest **manual stale** → el `?id=` de cache-busting queda viejo → los navegadores sirven el **JS cacheado anterior** tras cada deploy. | ✅ **Resuelto** (commit `6e014b77`): el bundle compilado (`app.js`, chunks, `app.css`, `mix-manifest.json`) salió de git y ahora se genera **en el servidor** con `npm run prod` (paso `npm_build` del deploy remoto). El `$releaseArtifacts` quedó solo en `chart.js` + `images/vendor` (estáticos que cambian rara vez). | **Alta** |
| **`config:cache` stale enmascaraba `config/deployment.php` → `git_add` fallaba** | El deploy V1.7 falló en `git_add` con `public/mix-manifest.json is ignored`: el `bootstrap/cache/config.php` traía el allowlist **viejo** (de cuando mix-manifest estaba des-ignorado, commit `3513eb16`), pero el código fuente ya lo había sacado (`6e014b77`). El cache nunca se regeneró → el pipeline usó la config stale. | ✅ **Resuelto**: `DeploymentService::run()` ahora corre `refreshDeploymentConfig()` **antes** de leer `config('deployment.steps')` — `config:cache` en subproceso (env correcto) + recarga de la sección `deployment` en memoria del proceso actual. Se muestra como primer paso `config_cache` en el log. Protege la corrida actual, no solo la siguiente (un step shell normal correría demasiado tarde). | **Alta** |

### Deploy remoto (`remote:deploy`) — orden de pasos y dry-run de migraciones (2026-06-30)

**Bug `save_release` (RESUELTO 2026-06-30):** `releases.summary` era `VARCHAR(255)` y las notas de release generadas por IA lo desbordaban → `SQLSTATE[22001] 1406` en el paso final. Peor: `saveRelease()` corría **sin try/catch** pese a ser no-crítico → la excepción mataba el comando y dejaba el `DeploymentLog` en `running` para siempre (el UI solo hace polling → "no se ve nada"). Fix (commit `56ca3e20`): migración `summary → TEXT` (corre en el paso `migrate`, **antes** de `save_release`, así el deploy se auto-sana) + try/catch en el paso inline (un fallo ahí marca solo ese paso `failed` y el deploy igual cierra `success`).

**Fix `migrate` fallido cerraba `success` (RESUELTO 2026-07-01, commit `7d3cde25`):** `migrate` era `critical=false`, así que un fallo (típicamente **timeout**) marcaba el paso `failed` pero el `foreach` seguía y el cierre ponía `status='success'` **incondicional** → una migración que timeouteaba se reportaba como deploy exitoso. Además el timeout del `migrate` real (300s) era **mayor** que el del `migrate_dryrun` (180s) → una migración lenta pasaba el dry-run y timeouteaba el real. Fix (decisión de Irving — opción 1: FAILED + alerta, **SIN** revertir): (1) flag nuevo `'fail_deploy_no_rollback'=>true` en `migrate` → al fallar marca `$deployFailed` y el loop cierra en `status='failed'` con `error_message`, **SIN** `performRollback` (el esquema pudo modificarse a medias; un `git reset` sería peligroso — **NO se reintroduce** el rollback de migrate); (2) `migrate` 300s→**900s** y `migrate_dryrun` 180s→**900s** (alineados). **NO se tocó** la rama `critical` (backup/git_sync/dryrun/npm siguen con `performRollback`+`rolled_back` idéntico) ni los pasos decorativos (`optimize`/`queue_restart`/`save_release`, que siguen corriendo aunque migrate falle → deploy sigue `failed` solo por migrate). `runShell`/`runArtisan` pasaron a `protected` solo para habilitar testeo. Verificado contra la clase real (subclase inyectando exit-codes): (a) migrate OK→`success`; (b) migrate falla→`failed` sin rollback, código intacto; (c) `git_sync` critical falla→`rolled_back` con rollback (intacto). ⚠️ Como todo cambio a `remote:deploy`, surte efecto en el deploy **siguiente** (por tag).

### ⚠️ `php artisan config:cache` — SÓLO detrás de `config:auditar-env` (item #790)

#### Con `config:cache` puesto, ¿el circuito falla ruidoso o callado? — **callado** (medido 2026-08-18)

Y esa es la parte importante, porque es la misma forma de las aprobaciones mudas: el sistema no se
cae, se **degrada a algo que parece una decisión legítima**.

- **Hoy el circuito NO se queda sin llave** con `config:cache`: `ClaudeApiClient` resuelve la key por
  `UsesApiIntegration::resolveApiKey()`, cuyo orden es **Hub (`api_integrations`, BD) → `env()` →
  `marketing_settings`**. En dev el Hub tiene la fila `anthropic-default` activa y validada, así que
  responde antes de llegar al `env()`. El ejecutor on-box tampoco: `vuelta.sh` autentica el CLI
  `claude` por OAuth y de hecho **hace `unset CLAUDE_API_KEY`** a propósito. Y todo `config/circuito.php`
  usa `env()` **dentro de config/**, que es el patrón correcto y sobrevive al cache.
- **Pero si esa fila del Hub se desactiva o se rota**, la cadena se cae entera y **sin ruido**:
  `RevisorService::callModel()` atrapa el `Throwable` y devuelve `veredicto: escala, confianza: baja`
  (falla-segura por diseño) → **todo escala a `requiere_irving`** y el circuito se ve *prudente*, no
  roto. `proponerPreguntas()`/`proponerOpciones()` devuelven arrays vacíos → los briefs se quedan sin
  `confianza`/`reversible` → **el autopilot no califica nada**, que es indistinguible de "briefs
  viejos sin datos". `briefarC()` escribe "(No se pudo generar el brief automáticamente: …)" dentro
  de `comentarios_claude`. No hay banner, ni contador, ni alerta: la razón queda enterrada en el
  texto del item.
- **Conclusión operativa:** el `&&` de arriba quita el escenario del gatillo, pero la fragilidad de
  fondo —una credencial que falta se ve igual que un circuito prudente— sigue viva. Es la misma
  familia que las aprobaciones mudas y merece su propia señal en la Torre.

---
