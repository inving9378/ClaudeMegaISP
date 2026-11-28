# Persona en commits y sesiones

La cuenta del servidor (`meganet`) y la de Claude las usan varias personas. Hasta el 2026-10-26
todos los commits salían firmados "Irving MegaISP", también los del circuito, así que el resumen
del día de una persona mezclaba el trabajo de todos. Con esto cada sesión de Claude Code sabe de
quién es y firma con su nombre. El resumen de cada quien sale de **sus** commits y **sus** sesiones.

## Cómo entra cada quien

| Entrada | Qué hacer | Persona |
|---|---|---|
| Terminal web (DevTools) | `claude`, como siempre | Sale del login del sistema (sesión tmux `web-<login>`) |
| SSH | `claude-como <persona>` en lugar de `claude` | La que se escribe |
| SSH con `claude` a secas | Claude pregunta "¿quién eres?" antes del primer commit y corre `persona.sh declarar <persona>` | La declarada |

Los slots del circuito y el merge-runner no se tocan: siguen firmando como hasta hoy.

## Piezas

- `deploy/persona/persona.sh`: todo el mecanismo; el encabezado del archivo explica cada parte.
- Hook `SessionStart` en `/var/www/megaisp/.claude/settings.json` (archivo local, no versionado):
  `bash /var/www/megaisp/deploy/persona/persona.sh hook`.
- `~/.config/megaisp/personas.tsv` (fuera del repo, porque trae logins del sistema): una línea por
  persona, separada por TAB: `persona`, nombre de autor, correo, logins de la terminal web
  (separados por coma). Para agregar a alguien basta con una línea nueva.
- `~/.local/bin/claude-como`: `exec bash /var/www/megaisp/deploy/persona/persona.sh lanzar "$@"`.
- Registro de sesiones: `~/.local/state/megaisp/persona/sesiones.tsv` (fecha, sesión, persona, origen, cwd).

## Para el resumen del día

```bash
bash deploy/persona/persona.sh commits <persona> [YYYY-MM-DD]    # sus commits, todas las ramas
bash deploy/persona/persona.sh sesiones <persona> [YYYY-MM-DD]   # sus sesiones con actividad desde esa fecha
```

El texto del reporte sigue en voz impersonal: la persona solo sirve para filtrar.

## Límites

- Lo anterior al 2026-10-26 no se separa por git: todo quedó firmado igual.
- El correo de cada commit se publica con el repo, que es público. Por eso las personas nuevas
  usan un correo `@megaisp.local`, no el real.
- Una sesión de SSH que se engancha a la sesión tmux de otra persona (`tmux attach -t web-…`)
  hereda la persona de esa sesión.

## Persona en práctica (16-nov-2026)

Para alguien que está conociendo el sistema (Yordanis): pregunta lo que quiera y puede pedir cambios, pero solo en
su copia y sin tocar nada compartido ni dejar nada extra. Se marca con `practica` en la **columna 5** de `personas.tsv`.

- **Su copia es un clon independiente** (`/var/www/megaisp-<persona>`), no un worktree: tiene su propia historia de git
  y **sin remoto**, así que sus ramas `<persona>/…` no existen en el repositorio de los demás. Para revisar su trabajo,
  quien lo pida hace `git fetch /var/www/megaisp-<persona> <persona>/<tema>`. Sin `.env` ni `node_modules`.
- **Su Claude tiene su propia configuración** (`CLAUDE_CONFIG_DIR=~/.claude-<persona>`): ajustes, historial,
  conversaciones y permisos aparte; el inicio de sesión es el compartido (enlace a `.credentials.json`). Modelo Sonnet,
  modo manual, sin memoria automática, tareas programadas, workflows ni artifacts.
- `deploy/persona/limites.py` (hooks `PreToolUse` y `SessionStart` en su configuración y también en la de usuario
  compartida, por si se lanzara sin la suya): listas cerradas de herramientas y de comandos (solo leer: ls, cat, grep,
  find, sed -n, git status/log/diff…; git switch/branch/commit solo en ramas `<persona>/…`); los archivos se cambian con
  la edición de Claude y solo dentro de su clon, nunca bitácoras, reportes, `.claude/` ni `storage/`; nada de base de
  datos, pruebas, builds, red, direcciones internas, credenciales ni conversaciones de otros. Falla abierto para los demás.
- Su terminal web (`~/.bashrc`, rama de `TTYD_USER`) abre Claude directo en su clon con `exec`; su sesión tmux no tiene
  tecla de prefijo ni ratón (no se puede abrir una ventana con shell). Si Claude se cierra, la terminal se cierra.
- En el sistema web su cuenta tiene el rol «Solo lectura» (middleware `SoloLectura`): ve todo, no guarda nada.
- **Lo que falta para que sea hermético (necesita root, lo hace Irving):**
  1. `apt install socat`: con eso se enciende solo el sandbox ya configurado en su Claude, que también encierra lo que
     él teclee con `!` (escribir solo en su clon, sin red, sin leer credenciales). Hoy `!` corre sin restricciones.
  2. Que `/logout` no afecte a todos: su propio inicio de sesión de Claude (otra cuenta o llave), o una cuenta del
     servidor propia. Hoy comparte el de todos.
