#!/usr/bin/env python3
"""Guardia de permisos para las sesiones del circuito (item #1880).

Por qué: 19-nov 14:09 una terminal corrió `chmod 660` con una variable vacía; cayó sobre
storage/framework/sessions del checkout principal y php-fpm (www-data) dio 500 en todo dev.

Hook PreToolUse (matcher Bash). Solo actúa en sesiones del circuito y solo mira chmod, chown,
chgrp y rm recursivo. Objeta cuando:
  - la ruta resuelta (symlinks y «..» incluidos) cae en storage/ o bootstrap/cache del principal,
    o fuera del worktree propio y de /tmp;
  - un argumento está vacío o lleva una variable que no se puede verificar (usar "${f:?}");
  - las rutas llegan por stdin (xargs) o son relativas tras un `cd` que no se puede verificar.
No toca lecturas ni git. Falla ABIERTO ante cualquier error propio.

Modos: --modo=avisar (anota lo que habría bloqueado y deja pasar) | --modo=bloquear (exit 2).
Uso:   guardia-permisos.py hook [--modo=…]        JSON de Claude Code por stdin
Prueba: python3 deploy/circuito/prueba-guardia-permisos.py

No es hermético (un script o un intérprete puede cambiar permisos sin pasar por aquí): es un
freno contra el accidente.
"""
import json
import os
import re
import sys
import time

PRINCIPAL = os.environ.get('GUARDIA_PRINCIPAL', '/var/www/megaisp')
RAIZ_CIRCUITO = os.environ.get('GUARDIA_RAIZ_CIRCUITO', '/home/meganet/circuito/')
REGISTRO = os.environ.get('GUARDIA_LOG', PRINCIPAL + '/storage/logs/guardia-permisos.log')

INTERES = re.compile(r'chmod|chown|chgrp|\brm\b')
PERMISOS = ('chmod', 'chown', 'chgrp')
RESERVADAS = {'if', 'then', 'elif', 'else', 'fi', 'do', 'done', 'while', 'until', '!', '{', '}', 'time'}
ASIGNACION = re.compile(r'^([A-Za-z_]\w*)\+?=')


class Bloqueo(Exception):
    def __init__(self, motivo, orden=''):
        super().__init__(motivo)
        self.motivo, self.orden = motivo, orden


# ── Lectura del comando ──────────────────────────────────────────────────────────────────────────
# Una palabra es una lista de partes: ('lit', texto, entrecomillado) | ('var', nombre, protegida).
# Una orden es {'palabras': [...], 'subs': [listas de órdenes], 'heredocs': [texto]}; un
# subshell ( … ) es {'subshell': [órdenes]}.

class Lector:
    def __init__(self, texto):
        self.s, self.i, self.n = texto, 0, len(texto)

    def ordenes(self, cierre=None):
        lista, palabras, subs, heredocs, pendientes = [], [], [], [], []
        palabra, redireccion = None, False

        def fin_palabra():
            nonlocal palabra, redireccion
            if palabra is not None:
                if not redireccion:
                    palabras.append(palabra)
                redireccion = False
                palabra = None

        def fin_orden():
            nonlocal palabras, subs, heredocs
            fin_palabra()
            if palabras or subs or heredocs:
                lista.append({'palabras': palabras, 'subs': subs, 'heredocs': heredocs})
            palabras, subs, heredocs = [], [], []

        def agrega(parte):
            nonlocal palabra
            if palabra is None:
                palabra = []
            palabra.append(parte)

        s = self.s
        while self.i < self.n:
            c = s[self.i]
            if c == cierre:
                self.i += 1
                fin_orden()
                return lista
            if c in ' \t\r':
                fin_palabra()
                self.i += 1
            elif c == '\n':
                self.i += 1
                fin_palabra()
                # Los cuerpos de heredoc empiezan tras el salto de línea; son datos, no órdenes.
                for delim, destino in pendientes:
                    cuerpo = []
                    while self.i < self.n:
                        j = s.find('\n', self.i)
                        j = self.n if j < 0 else j
                        linea = s[self.i:j]
                        self.i = j + 1
                        if linea.strip() == delim:
                            break
                        cuerpo.append(linea)
                    destino.append('\n'.join(cuerpo))
                pendientes = []
                fin_orden()
            elif c == '#' and palabra is None:
                j = s.find('\n', self.i)
                self.i = self.n if j < 0 else j
            elif c == '\\':
                if self.i + 1 < self.n and s[self.i + 1] != '\n':
                    agrega(('lit', s[self.i + 1], True))
                self.i += 2
            elif c == "'":
                j = s.find("'", self.i + 1)
                if j < 0:
                    raise ValueError('comilla sin cerrar')
                agrega(('lit', s[self.i + 1:j], True))
                self.i = j + 1
            elif c == '"':
                self.i += 1
                agrega(('lit', '', True))
                while True:
                    if self.i >= self.n:
                        raise ValueError('comilla sin cerrar')
                    d = s[self.i]
                    if d == '"':
                        self.i += 1
                        break
                    if d == '\\' and self.i + 1 < self.n and s[self.i + 1] in '"\\$`\n':
                        agrega(('lit', s[self.i + 1].strip('\n'), True))
                        self.i += 2
                    elif d in '$`':
                        agrega(self.expansion(subs, True))
                    else:
                        agrega(('lit', d, True))
                        self.i += 1
            elif c in '$`':
                agrega(self.expansion(subs, False))
            elif c in '<>':
                if s.startswith('<<<', self.i):
                    fin_palabra()
                    self.i += 3
                    redireccion = True
                elif s.startswith('<<', self.i):
                    fin_palabra()
                    m = re.compile(r'<<-?[ \t]*\\?([\'"]?)([A-Za-z_][\w-]*)\1').match(s, self.i)
                    if m:
                        pendientes.append((m.group(2), heredocs))
                        self.i = m.end()
                    else:
                        self.i += 2
                elif s.startswith('(', self.i + 1):
                    self.i += 2
                    subs.append(self.ordenes(')'))
                    agrega(('var', 'proceso', False))
                else:
                    if palabra is not None and all(p[0] == 'lit' and p[1].isdigit() for p in palabra):
                        palabra = None
                    fin_palabra()
                    while self.i < self.n and s[self.i] in '<>&|':
                        self.i += 1
                    redireccion = True
            elif c == '&' and s.startswith('>', self.i + 1):
                fin_palabra()
                self.i += 1
            elif c in ';&|':
                fin_orden()
                self.i += 1
            elif c == '(':
                fin_orden()
                self.i += 1
                lista.append({'subshell': self.ordenes(')')})
            elif c == ')':
                # `case x in patrón)`: no cierra nada que hayamos abierto.
                fin_orden()
                self.i += 1
            else:
                agrega(('lit', c, False))
                self.i += 1
        fin_orden()
        return lista

    def expansion(self, subs, comillas):
        s = self.s
        if s[self.i] == '`':
            j = s.find('`', self.i + 1)
            if j < 0:
                raise ValueError('acento grave sin cerrar')
            subs.append(Lector(s[self.i + 1:j]).ordenes())
            self.i = j + 1
            return ('var', 'orden', False)
        if s.startswith('$((', self.i):
            j = s.find('))', self.i + 3)
            self.i = self.n if j < 0 else j + 2
            return ('var', 'cuenta', False)
        if s.startswith('$(', self.i):
            self.i += 2
            subs.append(self.ordenes(')'))
            return ('var', 'orden', False)
        if s.startswith('${', self.i):
            nivel, j = 1, self.i + 2
            while j < self.n and nivel:
                nivel += {'{': 1, '}': -1}.get(s[j], 0)
                j += 1
            dentro = s[self.i + 2:j - 1]
            self.i = j
            m = re.match(r'[A-Za-z_]\w*|\d+|.', dentro)
            nombre = m.group(0) if m else ''
            resto = dentro[len(nombre):]
            if resto == '':
                return ('var', nombre, False)
            return ('var', nombre if resto.startswith(':?') else dentro, resto.startswith(':?'))
        m = re.compile(r'\$([A-Za-z_]\w*|[0-9@*#?$!-])').match(s, self.i)
        if m:
            self.i = m.end()
            return ('var', m.group(1), False)
        self.i += 1
        return ('lit', '$', comillas)


# ── Revisión ─────────────────────────────────────────────────────────────────────────────────────

def texto(palabra):
    """La palabra como se escribió (aprox.), para mensajes y para releer `bash -c`."""
    return ''.join(p[1] if p[0] == 'lit' else '${%s%s}' % (p[1], ':?' if p[2] else '') for p in palabra)


def resolver(palabra, entorno):
    """Sustituye las variables conocidas. Devuelve la lista de partes resultante."""
    partes = []
    for p in palabra:
        if p[0] == 'var' and entorno.get(p[1]) is not None:
            valor = entorno[p[1]]
            if valor == '' and p[2]:
                partes.append(p)
            else:
                partes.append(('lit', valor, True))
        else:
            partes.append(p)
    return partes


def dentro(ruta, base):
    return ruta == base or ruta.startswith(base.rstrip('/') + '/')


class Guardia:
    def __init__(self, raiz):
        self.raiz = os.path.realpath(raiz)

    def comando(self, orden_texto, cwd, entorno=None, nivel=0):
        if nivel > 4:
            return
        entorno = dict(entorno or {'HOME': os.path.expanduser('~')})
        for clave in ('CIRCUITO_WT', 'TMPDIR'):
            if os.environ.get(clave):
                entorno.setdefault(clave, os.environ[clave])
        self.lista(Lector(orden_texto).ordenes(), {'cwd': cwd, 'entorno': entorno}, nivel)

    def lista(self, ordenes, estado, nivel):
        for orden in ordenes:
            if 'subshell' in orden:
                self.lista(orden['subshell'], {'cwd': estado['cwd'], 'entorno': dict(estado['entorno'])}, nivel)
                continue
            for sub in orden['subs']:
                self.lista(sub, {'cwd': estado['cwd'], 'entorno': dict(estado['entorno'])}, nivel)
            self.orden(orden, estado, nivel)

    def orden(self, orden, estado, nivel):
        palabras = list(orden['palabras'])
        entorno = estado['entorno']
        entorno['PWD'] = estado['cwd']

        # Palabras reservadas y asignaciones iniciales.
        asignadas = {}
        while palabras:
            t = texto(palabras[0])
            primera = palabras[0][0]
            m = ASIGNACION.match(t) if primera[0] == 'lit' and not primera[2] else None
            if t in RESERVADAS:
                palabras.pop(0)
            elif m:
                partes = resolver(palabras.pop(0), entorno)
                valor = None
                if all(p[0] == 'lit' for p in partes):
                    valor = ''.join(p[1] for p in partes)[m.end():]
                    if valor.startswith('~/'):
                        valor = os.path.expanduser(valor)
                asignadas[m.group(1)] = valor
            else:
                break
        if not palabras:
            entorno.update(asignadas)
            return
        if texto(palabras[0]) in ('export', 'local', 'declare', 'readonly'):
            self.orden({'palabras': [w for w in palabras[1:] if ASIGNACION.match(texto(w))], 'subs': [], 'heredocs': []},
                       estado, nivel)
            return

        por_stdin = False
        base = os.path.basename(texto(palabras[0]))
        # Envoltorios: la orden real viene después.
        while base in ('sudo', 'env', 'nice', 'ionice', 'nohup', 'timeout', 'command', 'exec', 'xargs', 'stdbuf', 'setsid'):
            envoltorio = base
            palabras.pop(0)
            while palabras:
                t = texto(palabras[0])
                if t.startswith('-'):
                    palabras.pop(0)
                    con_valor = {'sudo': ('-u', '-g'), 'nice': ('-n',), 'ionice': ('-c', '-n'), 'timeout': ('-k', '-s'),
                                 'xargs': ('-I', '-n', '-P', '-d', '-L', '-a'), 'env': ('-u',)}
                    if t in con_valor.get(envoltorio, ()) and palabras:
                        palabras.pop(0)
                elif envoltorio == 'env' and ASIGNACION.match(t):
                    palabras.pop(0)
                else:
                    break
            if envoltorio == 'timeout' and palabras:
                palabras.pop(0)
            por_stdin = por_stdin or envoltorio == 'xargs'
            if not palabras:
                return
            base = os.path.basename(texto(palabras[0]))

        args = palabras[1:]
        visible = ' '.join(texto(w) for w in palabras)[:300]

        if base in ('bash', 'sh', 'zsh', 'dash'):
            for k, w in enumerate(args):
                if re.match(r'^-[a-z]*c$', texto(w)) and k + 1 < len(args):
                    self.comando(texto(args[k + 1]), estado['cwd'], entorno, nivel + 1)
                    break
            for cuerpo in orden['heredocs']:
                self.comando(cuerpo, estado['cwd'], entorno, nivel + 1)
        elif base == 'eval':
            self.comando(' '.join(texto(w) for w in args), estado['cwd'], entorno, nivel + 1)
        elif base in ('cd', 'pushd', 'popd'):
            estado['cwd'] = self.destino_cd(base, args, estado['cwd'], entorno)
        elif base == 'find':
            self.find(args, estado, nivel)
        elif base in PERMISOS or (base == 'rm' and self.recursivo(args, entorno)):
            if por_stdin:
                raise Bloqueo("'%s' con rutas que llegan por stdin (xargs): no se pueden revisar." % base, visible)
            try:
                self.rutas(base, args, estado['cwd'], entorno)
            except Bloqueo as b:
                raise Bloqueo(b.motivo, visible)

    def destino_cd(self, base, args, cwd, entorno):
        args = [a for a in args if texto(a) not in ('-L', '-P', '--')]
        if base == 'popd' or (args and texto(args[0]) == '-'):
            return None
        if not args:
            return os.path.expanduser('~')
        partes = resolver(args[0], entorno)
        if any(p[0] == 'var' for p in partes):
            return None
        ruta = ''.join(p[1] for p in partes)
        if ruta.startswith('~'):
            ruta = os.path.expanduser(ruta)
        if not ruta or (not ruta.startswith('/') and cwd is None):
            return None
        return os.path.realpath(os.path.join(cwd or '/', ruta))

    def recursivo(self, args, entorno):
        for w in args:
            t = texto(resolver(w, entorno))
            if t == '--':
                return False
            if t == '--recursive' or re.match(r'^-[A-Za-qs-z]*[rR][A-Za-z]*$', t):
                return True
        return False

    def find(self, args, estado, nivel):
        textos = [texto(a) for a in args]
        acciones = [k for k, t in enumerate(textos) if t in ('-exec', '-execdir', '-ok', '-okdir')]
        for k in acciones:
            hijo = []
            for w in args[k + 1:]:
                if texto(w) in (';', '+'):
                    break
                hijo.append(w)
            if not hijo:
                continue
            base = os.path.basename(texto(hijo[0]))
            if base not in PERMISOS and not (base == 'rm' and self.recursivo(hijo[1:], estado['entorno'])):
                continue
            inicios = []
            for w in args:
                t = texto(w)
                if t in ('-H', '-L', '-P'):
                    continue
                if t.startswith('-') or t in ('(', '!'):
                    break
                inicios.append(w)
            inicios = inicios or [[('lit', '.', False)]]
            # Lo que se toca son los resultados del find: se revisan sus puntos de partida.
            finales = [w for w in hijo[1:] if texto(w) != '{}']
            try:
                self.rutas(base, finales + inicios, estado['cwd'], estado['entorno'])
            except Bloqueo as b:
                raise Bloqueo(b.motivo, ' '.join(['find'] + textos)[:300])

    def rutas(self, base, args, cwd, entorno):
        modo_pendiente = base in PERMISOS and not any(texto(a).startswith('--reference') for a in args)
        solo_rutas = False
        for w in args:
            partes = resolver(w, entorno)
            t = texto(partes)
            if not solo_rutas and t == '--':
                solo_rutas = True
                continue
            if not solo_rutas and t.startswith('--'):
                continue
            opciones = r'^-[RcfvhHLP]+$' if base in PERMISOS else r'^-.+'
            if not solo_rutas and re.match(opciones, t):
                continue
            libres = [p for p in partes if p[0] == 'var' and not p[2]]
            if libres:
                raise Bloqueo("'%s' con un argumento que no se puede verificar (%s): si queda vacío cae donde no debe "
                              '(así se rompió storage el 19-nov). Usa "${variable:?}" o la ruta literal.'
                              % (base, texto([libres[0]])))
            if t == '':
                raise Bloqueo("'%s' con un argumento vacío." % base)
            if modo_pendiente:
                modo_pendiente = False
                continue
            self.ruta(base, partes, cwd)

    def ruta(self, base, partes, cwd):
        # Solo se puede revisar lo que va antes de una variable protegida o de un comodín.
        fijo, cortada = '', False
        for p in partes:
            if p[0] == 'var':
                cortada = True
                break
            m = None if p[2] else re.search(r'[*?\[{]', p[1])
            if m:
                fijo += p[1][:m.start()]
                cortada = True
                break
            fijo += p[1]
        completa = texto(partes)
        if cortada:
            if not fijo and partes[0][0] == 'var':
                return  # "${f:?}…": no vacía garantizada; la ruta no se conoce hasta ejecutar
            fijo = fijo[:fijo.rfind('/') + 1] or '.'
        if partes[0][0] == 'lit' and not partes[0][2] and fijo.startswith('~'):
            fijo = os.path.expanduser(fijo)
        if not fijo.startswith('/'):
            if cwd is None:
                raise Bloqueo("'%s' sobre la ruta relativa %s después de un `cd` que no se puede verificar. "
                              'Usa la ruta absoluta.' % (base, completa))
            fijo = os.path.join(cwd, fijo)
        # rm borra el enlace, no su destino; chmod/chown sí lo siguen.
        if base == 'rm' and not cortada and not fijo.endswith('/') and os.path.islink(fijo):
            real = os.path.join(os.path.realpath(os.path.dirname(fijo)), os.path.basename(fijo))
        else:
            real = os.path.realpath(fijo)
        principal = os.path.realpath(PRINCIPAL)
        for protegida in (principal + '/storage', principal + '/bootstrap/cache'):
            if dentro(real, protegida):
                raise Bloqueo("'%s' sobre %s, que es %s (storage/bootstrap-cache del principal)." % (base, completa, real))
        if dentro(real, self.raiz) or real.startswith('/tmp/') or (cortada and real == '/tmp'):
            return
        raise Bloqueo("'%s' sobre %s, que es %s: fuera de tu worktree (%s)." % (base, completa, real, self.raiz))


# ── Hook ─────────────────────────────────────────────────────────────────────────────────────────

def raiz_git(d):
    actual = d
    while actual and actual != '/':
        if os.path.exists(os.path.join(actual, '.git')):
            return actual
        actual = os.path.dirname(actual)
    return d


def raiz_de_sesion(cwd):
    """Worktree propio de una sesión del circuito; None si la sesión no es del circuito."""
    proyecto = os.environ.get('CLAUDE_PROJECT_DIR') or cwd
    if os.environ.get('CIRCUITO_SID') and os.environ.get('CIRCUITO_WT'):
        return os.environ['CIRCUITO_WT']
    if (os.path.realpath(proyecto) + '/').startswith(RAIZ_CIRCUITO):
        return raiz_git(os.path.realpath(proyecto))
    return None


def anotar(linea):
    try:
        with open(REGISTRO, 'a', encoding='utf-8') as f:
            f.write(time.strftime('%F %T ') + ' '.join(linea.split()) + '\n')
    except OSError:
        pass


def hook(modo):
    datos = json.load(sys.stdin)
    if datos.get('tool_name') != 'Bash':
        return 0
    orden = (datos.get('tool_input') or {}).get('command') or ''
    if not INTERES.search(orden):
        return 0
    cwd = datos.get('cwd') or os.getcwd()
    raiz = raiz_de_sesion(cwd)
    if raiz is None:
        return 0
    quien = '%s %s' % (os.environ.get('CIRCUITO_SID', 'sin-sid'), os.environ.get('CIRCUITO_ITEM', ''))
    try:
        Guardia(raiz).comando(orden, cwd)
    except Bloqueo as b:
        etiqueta = 'BLOQUEO' if modo == 'bloquear' else 'HABRIA-BLOQUEADO'
        anotar('%s [%s] %s | orden: %s' % (etiqueta, quien, b.motivo, b.orden))
        if modo != 'bloquear':
            return 0
        sys.stderr.write(
            '⛔ GUARDIA DE PERMISOS (#1880): %s\n'
            'Las terminales NO hacen chmod/chown/chgrp/rm -r fuera de su worktree ni sobre storage/ o bootstrap/cache '
            'del principal.\n'
            'Qué hacer: opera dentro de tu worktree (o /tmp) con rutas literales o "${variable:?}". '
            'Sesión de navegador de pruebas: php deploy/circuito/sesion-navegador.php <login_user> (no requiere chmod). '
            'Las pruebas usan SESSION_DRIVER=array. Si de verdad hace falta fuera de tu worktree, anótalo en el item: '
            'lo hace la guardia.\n' % b.motivo)
        return 2
    return 0


def main(argv):
    if not argv or argv[0] != 'hook':
        sys.stderr.write(__doc__)
        return 0
    modo = 'bloquear' if '--modo=bloquear' in argv else 'avisar'
    try:
        return hook(modo)
    except Exception as e:  # falla abierto: un hook roto no frena a todas las terminales
        anotar('ERROR del guardia (se deja pasar): %s: %s' % (type(e).__name__, e))
        return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
