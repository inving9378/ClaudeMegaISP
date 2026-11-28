#!/usr/bin/env python3
"""Límites de una persona en «práctica» (16-nov-2026, pedido de David para Yordanis).

Quien tiene `practica` en la columna 5 de ~/.config/megaisp/personas.tsv puede preguntarle a Claude y pedirle
cambios, pero solo dentro de su worktree (/var/www/megaisp-<persona>), en ramas `<persona>/…`, sin tocar nada
compartido: ni main ni ramas de otros, ni la base de datos, ni pruebas sobre la base compartida, ni builds,
ni red, ni producción, ni credenciales, ni las conversaciones de otros.

Se engancha en la configuración de USUARIO de Claude Code (aplica en cualquier carpeta):
  PreToolUse   → python3 /var/www/megaisp/deploy/persona/limites.py
  SessionStart → python3 /var/www/megaisp/deploy/persona/limites.py inicio

Falla ABIERTO para todos los demás (una persona sin `practica` sale en silencio). Para la persona en práctica
falla CERRADO: si algo no se puede revisar, se bloquea.

No es hermético: protege lo que Claude hace con sus herramientas. Lo que la persona teclee con `!` en Claude
no pasa por aquí. El aislamiento completo es una cuenta propia del servidor y una base sin clientes reales.
"""
import json
import os
import re
import shlex
import subprocess
import sys

MAPA = os.environ.get('MEGAISP_PERSONAS', os.path.expanduser('~/.config/megaisp/personas.tsv'))
REGISTRO = os.path.join(os.environ.get('MEGAISP_PERSONA_ESTADO', os.path.expanduser('~/.local/state/megaisp/persona')), 'sesiones.tsv')
HOME = os.path.expanduser('~')

# Rutas que no se leen ni se escriben (credenciales, respaldos, cachés con secretos, conversaciones de otros).
SENSIBLE = re.compile(
    r'(^|/)\.env($|\.|/)|/\.ssh(/|$)|/\.config/(megaisp|gh)|/\.local/state/megaisp|personas\.tsv|credentials|\.claude\.json'
    r'|\.git-credentials|\.netrc|\.my\.cnf|\.npmrc|/auth\.json$|/etc/|bootstrap/cache/config\.php|/storage/logs/'
    r'|\.keystore$|\.jks$|/var/backups|\.sql(\.gz)?$|/storage/app/(roadmap|reportes|preservados)|/public/reportes',
    re.I)

# Herramientas que puede usar; todo lo demás (conectores, artifacts, monitores, tareas programadas…) no.
HERRAMIENTAS = {'Read', 'Grep', 'Glob', 'Edit', 'Write', 'MultiEdit', 'NotebookEdit', 'Bash', 'WebFetch', 'WebSearch',
                'Agent', 'Task', 'TodoWrite', 'ToolSearch', 'AskUserQuestion', 'EnterPlanMode', 'ExitPlanMode', 'Skill',
                'TaskOutput', 'BashOutput', 'TaskStop', 'KillShell'}

# Dentro de su worktree tampoco: bitácoras, reportes ni configuración de Claude («nada extra»).
NO_ESCRIBIR = re.compile(r'/docs/bitacora/|/public/reportes/|/\.claude/|/storage/', re.I)

# Bash: solo comandos que leen (lista cerrada); git con sus propias reglas.
COMANDOS = {'ls', 'cat', 'head', 'tail', 'wc', 'grep', 'egrep', 'fgrep', 'rg', 'find', 'sed', 'sort', 'uniq', 'cut', 'tr',
            'diff', 'file', 'stat', 'tree', 'pwd', 'echo', 'printf', 'which', 'date', 'basename', 'dirname', 'realpath',
            'readlink', 'du', 'nl', 'column', 'jq', 'md5sum', 'sha1sum', 'sha256sum', 'true', 'false', 'test', '[', 'cd',
            'git', 'php', 'comm', 'strings', 'od', 'sleep'}
GIT_PERMITIDO = {'status', 'log', 'diff', 'show', 'branch', 'switch', 'checkout', 'add', 'commit', 'restore', 'blame', 'grep',
                 'ls-files', 'ls-tree', 'rev-parse', 'merge-base', 'shortlog', 'describe', 'cat-file', 'rev-list', 'reflog',
                 'whatchanged', 'help', 'version', '--version'}
INTERNOS = re.compile(r'^https?://(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|38\.123\.192\.|[^/]*meganett?\.|[^/]*v1megaisp|[^/]*\.local\b)', re.I)

def leer_mapa():
    filas = []
    try:
        with open(MAPA, encoding='utf-8') as f:
            for linea in f:
                if linea.lstrip().startswith('#'):
                    continue
                c = linea.rstrip('\n').split('\t')
                if len(c) >= 3:
                    filas.append(c + [''] * (5 - len(c)))
    except OSError:
        pass
    return filas


def persona_actual(sesion):
    if os.environ.get('MEGAISP_DEV'):
        return os.environ['MEGAISP_DEV'].strip().lower()
    filas = leer_mapa()
    pane = os.environ.get('TMUX_PANE')
    if os.environ.get('TMUX') and pane:
        try:
            nombre = subprocess.run(['tmux', 'display-message', '-p', '-t', pane, '#S'], capture_output=True, text=True, timeout=2).stdout.strip()
        except Exception:
            nombre = ''
        if nombre.startswith('web-'):
            login = nombre[4:]
            for c in filas:
                if login in [x.strip() for x in c[3].split(',')]:
                    return c[0].strip().lower()
    if sesion:
        try:
            persona = ''
            with open(REGISTRO, encoding='utf-8') as f:
                for linea in f:
                    c = linea.rstrip('\n').split('\t')
                    if len(c) >= 3 and c[1] == sesion and c[2] not in ('', '-'):
                        persona = c[2]
            return persona.lower()
        except OSError:
            pass
    return ''


def en_practica(persona):
    return bool(persona) and any(c[0].strip().lower() == persona and c[4].strip().lower() == 'practica' for c in leer_mapa())


def dentro(ruta, raices):
    r = os.path.realpath(ruta)
    return any(r == x.rstrip('/') or r.startswith(x.rstrip('/') + '/') for x in raices)


def negar(motivo, persona):
    w = f'/var/www/megaisp-{persona}'
    print(json.dumps({'hookSpecificOutput': {
        'hookEventName': 'PreToolUse',
        'permissionDecision': 'deny',
        'permissionDecisionReason': (
            f'Modo práctica de {persona}: no se permite {motivo}. Solo se trabaja en {w}, en una rama {persona}/<tema>, '
            'sin tocar main, la base de datos ni nada compartido. Si hace falta algo de eso, explícaselo y que lo pida a David o Irving.'),
    }}, ensure_ascii=False))
    sys.exit(0)


def revisar_git(segmento, persona, cwd):
    try:
        partes = shlex.split(segmento)
    except ValueError:
        return 'un comando de git que no se pudo leer'
    if not partes or os.path.basename(partes[0]) != 'git':
        return None
    args = partes[1:]
    if any(a in ('-C', '--git-dir', '--work-tree') or a.startswith(('--git-dir=', '--work-tree=')) for a in args):
        return 'git sobre otra carpeta'
    while args and args[0] == '-c':
        args = args[2:]
    if not args:
        return None
    sub, resto = args[0], args[1:]
    if sub not in GIT_PERMITIDO:
        return f'git {sub} (solo se permiten leer, crear su rama y hacer commits en ella)'
    prefijo = f'{persona}/'
    if sub == 'branch':
        if any(a in ('-d', '-D', '--delete', '-m', '-M', '--move', '-c', '-C', '--copy', '-f', '--force', '-u', '--set-upstream-to', '--unset-upstream') for a in resto):
            return 'borrar, mover o forzar ramas'
        nombres = [a for a in resto if not a.startswith('-')]
        if nombres and not nombres[0].startswith(prefijo):
            return f'crear una rama que no empiece con {prefijo}'
    if sub in ('switch', 'checkout'):
        if '--' in resto or (sub == 'checkout' and any(not a.startswith('-') and os.path.exists(os.path.join(cwd, a)) for a in resto)):
            return None  # restaurar archivos del propio worktree
        nombres = [a for a in resto if not a.startswith('-')]
        if any(a in ('-B', '-C', '--force-create', '-f', '--force', '--orphan', '--detach', '-d') for a in resto):
            return 'forzar o despegar ramas'
        if nombres and not nombres[0].startswith(prefijo):
            return f'cambiar a una rama que no empiece con {prefijo}'
    if sub == 'commit':
        try:
            rama = subprocess.run(['git', '-C', cwd, 'branch', '--show-current'], capture_output=True, text=True, timeout=3).stdout.strip()
        except Exception:
            rama = ''
        if not rama.startswith(prefijo):
            return f'hacer commit fuera de una rama {prefijo}<tema> (primero: git switch -c {prefijo}<tema>)'
        if any(a in ('--amend',) for a in resto):
            return None
    return None


def revisar_bash(comando, persona, cwd, w):
    if not dentro(cwd or '/', [w]):
        return f'correr comandos fuera de {w} (la sesión está en {cwd})'
    if SENSIBLE.search(comando):
        return 'leer credenciales, respaldos o registros'
    if re.search(r'/home/|/var/www/(?!megaisp-' + re.escape(persona) + r'(/|\b))|/etc/|/root|(^|[\s=:\'"])~|\$HOME|(^|[\s=:\'"])\.\.(/|\s|$)', comando):
        return 'tocar rutas fuera de su worktree'
    # Escribir a archivos con redirección (solo se permite tirar la salida a /dev/null).
    sin_nulos = re.sub(r'\d?>&\d|&?\d?>{1,2}\s*/dev/null', '', comando)
    if '>' in sin_nulos:
        return 'escribir archivos con > (para cambiar archivos se usa la edición de Claude)'
    for segmento in re.split(r'&&|\|\||;|\||\n|\$\(|`|\(|\)', comando):
        segmento = segmento.strip()
        if not segmento:
            continue
        try:
            partes = shlex.split(segmento)
        except ValueError:
            return 'un comando que no se pudo leer'
        if not partes:
            continue
        cmd = os.path.basename(partes[0])
        if '=' in partes[0] or cmd not in COMANDOS:
            return f'correr «{partes[0]}» (solo comandos que leen: ls, cat, grep, find, git…)'
        resto = partes[1:]
        if cmd == 'find' and any(a in ('-delete', '-exec', '-execdir', '-ok', '-okdir', '-fprint', '-fprint0', '-fprintf', '-fls') for a in resto):
            return 'find con -delete o -exec'
        if cmd == 'sed' and (any(a == '-i' or a.startswith(('-i', '--in-place')) or (a.startswith('-') and not a.startswith('--') and 'i' in a) for a in resto)
                             or re.search(r'(^|[;/}\s])w\s|\be\s', ' '.join(resto))):
            return 'sed que escribe archivos'
        if cmd == 'php' and not (resto and resto[0] in ('-l', '-v', '--version')):
            return 'correr php (solo php -l para revisar la sintaxis)'
        if cmd == 'cd' and resto and not dentro(os.path.join(cwd, resto[0]), [w]):
            return 'salir del worktree'
        if cmd == 'git':
            motivo = revisar_git(segmento, persona, cwd)
            if motivo:
                return motivo
    return None


def hook():
    try:
        datos = json.load(sys.stdin)
    except Exception:
        datos = {}
    # Lo común: nadie está en práctica → salir sin preguntar quién es (es el hook de todas las sesiones).
    if not any(c[4].strip().lower() == 'practica' for c in leer_mapa()):
        return
    persona = persona_actual(datos.get('session_id', ''))
    if not en_practica(persona):
        return
    w = f'/var/www/megaisp-{persona}'
    propios = [w, f'/tmp/claude-{os.getuid()}/-var-www-megaisp-{persona}']
    herramienta = datos.get('tool_name', '')
    entrada = datos.get('tool_input') or {}
    cwd = datos.get('cwd') or os.getcwd()

    if herramienta not in HERRAMIENTAS and not herramienta.startswith('mcp__plugin_') or herramienta.startswith('mcp__'):
        negar(f'usar {herramienta or "esa herramienta"} (solo leer, editar en su worktree y preguntar)', persona)
    if herramienta in ('Edit', 'Write', 'MultiEdit', 'NotebookEdit'):
        ruta = entrada.get('file_path') or entrada.get('notebook_path') or ''
        if not ruta or not dentro(ruta, propios) or SENSIBLE.search(ruta) or NO_ESCRIBIR.search(os.path.realpath(ruta)):
            negar(f'escribir en {ruta or "(sin ruta)"} (nada fuera de su código en {w}: ni bitácoras, reportes o memoria)', persona)
    elif herramienta in ('Read', 'Grep', 'Glob'):
        ruta = entrada.get('file_path') or entrada.get('path') or ''
        if ruta and (SENSIBLE.search(ruta) or (ruta.startswith(f'{HOME}/.claude') and not dentro(ruta, propios))):
            negar(f'leer {ruta}', persona)
    elif herramienta == 'Bash':
        motivo = revisar_bash(entrada.get('command') or '', persona, cwd, w)
        if motivo:
            negar(motivo, persona)
    elif herramienta == 'WebFetch' and INTERNOS.match(str(entrada.get('url') or '')):
        negar('abrir direcciones internas (el sistema, dev o producción) desde aquí', persona)


def inicio():
    try:
        datos = json.load(sys.stdin)
    except Exception:
        datos = {}
    persona = persona_actual(datos.get('session_id', ''))
    if not en_practica(persona):
        return
    w = f'/var/www/megaisp-{persona}'
    print(f"""MODO PRÁCTICA — esta sesión es de {persona}, que está conociendo el sistema. Reglas (las hace cumplir un hook):
- Responde sus preguntas leyendo el código y la documentación; explícale en palabras sencillas.
- Si pide cambios: solo en {w}, en una rama nueva `{persona}/<tema>` (git switch -c {persona}/<tema>) con commits ahí.
  Nunca main ni ramas de otros, ni merge, push, tag, versiones o producción.
- Nada compartido: ni la base de datos (ni artisan, tinker o mysql), ni pruebas (usan la base compartida), ni npm/composer,
  ni otros checkouts, ni credenciales (.env), respaldos o conversaciones de otros.
- Nada extra: no escribas bitácoras, reportes, resúmenes del día, memoria ni items del roadmap, y no publiques nada.
  Lo que CLAUDE.md dice del flujo del equipo (mezclar a main, bitácoras, versiones, Torre) NO aplica en esta sesión.
- Bash solo para leer (ls, cat, grep, find, git log/diff…); los archivos se cambian con la edición de Claude.
- En el sistema web su cuenta es de solo consulta: ve todo y no puede guardar nada.
- Si algo requiere salir de esto, explícale por qué y que se lo pida a David o Irving.""")


if __name__ == '__main__':
    try:
        inicio() if len(sys.argv) > 1 and sys.argv[1] == 'inicio' else hook()
    except SystemExit:
        raise
    except Exception:
        # Falla abierto para los demás; para la persona en práctica, cerrado.
        try:
            p = persona_actual('')
            if en_practica(p):
                negar('esta acción (no se pudo revisar)', p)
        except SystemExit:
            raise
        except Exception:
            pass
