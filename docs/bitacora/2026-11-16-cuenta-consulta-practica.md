## 2026-11-16 — Cuenta de solo consulta y persona en práctica (Yordanis)

David: crear un usuario para Yordanis, que va a conocer el sistema «a modo prueba»: que vea cómo funciona sin poder
hacer cambios, y que si le pide algo a Claude, solo se haga en una rama aparte sin afectar nada. Decisiones de David:
sistema y terminal con Claude; puede ver los clientes reales de dev («es de confianza»).

### Sistema web (dev)
- Middleware `App\Http\Middleware\SoloLectura` (global para peticiones con token y en el grupo `web`): para el rol
  «Solo lectura», PUT/PATCH/DELETE nunca; POST solo si el método del controlador es de lectura (table, index, get…,
  search, preview…) sin palabra de acción; GET pasa salvo métodos que ejecutan algo (procesar facturación, suspender,
  sincronizar, borrar…). Se decidió por el método y no por la URL: de 1,464 POST, 262 son lecturas (las tablas leen
  con POST) y hay GET peligrosos (`billing_services`, `suspend_clients`, `clean-all-client-service`…).
- El login solo dejaba entrar `STAFF_ROLES`: se agrega «Solo lectura» aparte (esa lista acota también comandos de
  contraseñas). El rol abre DevTools y su terminal (rutas, `isAuthorized` y menú).
- `SoloLecturaTest` (6). Merges `2d17005ea` y `c7f59ceb3`.
- En dev: rol «Solo lectura» con todos los permisos menos `usar-ia-chat` y la cuenta de Yordanis con ese rol
  (contraseña dada en el chat). Probado por HTTP real: entra; listados, tablas y DevTools abren; guardar, PUT,
  suspender clientes, procesar facturación y el chat de DevTools dan 403 con el aviso.

### Claude (terminal)
- `deploy/persona/limites.py` en la configuración de usuario de Claude Code (PreToolUse + SessionStart): para una
  persona con `practica` en la columna 5 de `personas.tsv`, solo su worktree `/var/www/megaisp-<persona>` y ramas
  `<persona>/…`; bloquea merge/push/ramas de otros, base de datos, pruebas, builds, otros checkouts, red a otros
  equipos, credenciales y conversaciones de otros. 31 casos simulados y dos sesiones reales (`git switch main`
  bloqueado; `git switch -c <persona>/…` permitido). Merges `cecfd4209` y `f404b6427`. ~43 ms por acción a los demás.
- Su worktree se creó con `circuito:provision-worktree` y se le quitó el enlace a `.env` (no corre contra la base).
- Fuera del repo: línea nueva en `personas.tsv`, hooks en `~/.claude/settings.json` (respaldo `.bak-20261116-antes-practica`)
  y en `~/.bashrc` su terminal web abre Claude directo en su worktree (respaldo `.bashrc.bak-20261116-antes-yordanis`).

### Límites conocidos
- No es hermético: lo que teclee con `!` dentro de Claude no pasa por el hook, y la cuenta del servidor es la de todos.
  Aislarlo de verdad = cuenta propia del servidor y una base sin clientes reales (lo aplica Irving con root).
- Ve los clientes reales de dev (copia de prod del 10-nov).
- Las peticiones con token (app) se revisan antes de conocer la ruta: ahí solo pasan lecturas por GET.

## 2026-11-16 — Verificación a fondo y endurecimiento

David: «asegúrate de que no pueda hacer nada que modifique el sistema… todo en una rama aparte… sin reporte ni nada
extra… en una sesión independiente». Revisado como si fuera él:
- **Hueco cerrado — tmux:** en su terminal, `Ctrl+B c` abría una ventana con shell completo y `Ctrl+B :` la línea de
  comandos de tmux. Su sesión ahora no tiene prefijo ni ratón y se abre con `exec` (si Claude se cierra, la terminal se
  cierra). Probado con una sesión de prueba: `C-b c` no abre nada.
- **Hueco cerrado — historia compartida:** su worktree compartía el `.git` del principal. Ahora es un clon independiente
  sin remoto (sus ramas no existen en el repositorio de los demás), sin `.env` ni `node_modules`.
- **Sesión independiente:** su Claude usa su propia configuración (`~/.claude-yordanis`: ajustes, historial,
  conversaciones, permisos) con el inicio de sesión compartido; Sonnet, modo manual, sin memoria automática, cron,
  workflows ni artifacts; primer arranque ya completado (abre directo en el prompt).
- **Guard por listas cerradas** (herramientas y comandos), nada extra (bitácoras, reportes, memoria, `.claude/`,
  `storage/`), sin registro en `sesiones.tsv`, WebFetch sin direcciones internas. 60 casos simulados en verde y una
  sesión real: contestó la pregunta y rechazó escribir la bitácora y `echo > archivo`; nada quedó escrito.
- Web: también se bloquean los GET `setX`/`createX` (p. ej. la API externa del roadmap). `SoloLecturaTest` (6).
- Docs de Claude Code (vía agente): lo que él teclee con `!` no pasa por los hooks y no se puede apagar; solo el sandbox
  lo encierra en Linux con `CLAUDE_CODE_SUBPROCESS_ENV_SCRUB` (ya puesto) y requiere `socat` (no instalado, root).
  `/logout` y `/permissions` no se pueden desactivar; con su configuración aparte, `/permissions` y `/config` solo
  tocan la suya.

### Pendiente (root, Irving)
1. `sudo apt install socat` → el sandbox ya configurado en su Claude se enciende solo y encierra también los `!`.
2. Inicio de sesión de Claude propio para él (otra cuenta o llave), para que un `/logout` suyo no afecte a nadie.

## 2026-11-16 11:51 — Terminal apagada: queda solo la web de consulta

Decisión de David: mientras el servidor no tenga `socat` (los `!` dentro de Claude no pasan por el
guardián), Yordanis se queda solo con la web de consulta.

- El rol «Solo lectura» sale de DevTools: ruta (`role:`), `DevToolsController::isAuthorized` y el menú.
  `/devtools` y `/devtools/terminal-auth` le responden 403, así que nginx ya no le abre ttyd; el
  menú «Desarrollador» desaparece. La web sigue igual (ve todo, no guarda nada).
- `SoloLecturaTest`: la prueba de la terminal ahora exige 403 (6/6).
- Se queda preparado, sin uso: su clon `/var/www/megaisp-yordanis`, `~/.claude-yordanis`, la rama de
  `~/.bashrc` y la persona `practica` en `personas.tsv` (el hook sale rápido para las demás sesiones).

**Para volver a encenderla** (tras `sudo apt install socat`): regresar «Solo lectura» a esas tres
líneas y a la prueba (`git revert` de este cambio), y probar una sesión real como en la sección de arriba.
