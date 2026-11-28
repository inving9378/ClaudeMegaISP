#!/usr/bin/env python3
"""Casos del guardia de permisos (#1880). Uso: python3 deploy/circuito/prueba-guardia-permisos.py

Arma un principal y un worktree de mentira junto a este archivo (fuera de /tmp). No ejecuta ningún
comando de los casos: solo se los pasa al guardia por su entrada de hook.
"""
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

AQUI = os.path.dirname(os.path.abspath(__file__))
GUARDIA = os.path.join(AQUI, 'guardia-permisos.py')


class Base(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        # Fuera de /tmp (que el guardia permite) para que «fuera del worktree» se pueda probar.
        cls.dir = os.path.realpath(tempfile.mkdtemp(prefix='.prueba-guardia-', dir=os.path.dirname(AQUI)))
        cls.principal = cls.dir + '/principal'
        cls.circuito = cls.dir + '/circuito'
        cls.wt = cls.circuito + '/wt-1'
        cls.otro = cls.circuito + '/wt-2'
        for d in (cls.principal + '/storage/framework/sessions', cls.principal + '/bootstrap/cache',
                  cls.principal + '/vendor', cls.wt + '/storage/logs', cls.wt + '/.git', cls.otro):
            os.makedirs(d)
        os.symlink(cls.principal + '/storage', cls.wt + '/enlace-storage')
        os.symlink(cls.principal + '/vendor', cls.wt + '/vendor')
        os.symlink(cls.wt + '/storage', cls.wt + '/enlace-propio')
        cls.log = cls.dir + '/guardia.log'

    @classmethod
    def tearDownClass(cls):
        shutil.rmtree(cls.dir)

    def correr(self, orden, modo='bloquear', cwd=None, entorno=None, herramienta='Bash', crudo=None):
        env = {k: v for k, v in os.environ.items() if not k.startswith(('CIRCUITO_', 'CLAUDE_'))}
        env.update(GUARDIA_PRINCIPAL=self.principal, GUARDIA_RAIZ_CIRCUITO=self.circuito + '/', GUARDIA_LOG=self.log,
                   CIRCUITO_SID='wt-1', CIRCUITO_WT=self.wt, CLAUDE_PROJECT_DIR=self.wt)
        for k, v in (entorno or {}).items():
            if v is None:
                env.pop(k, None)
            else:
                env[k] = v
        entrada = crudo if crudo is not None else json.dumps(
            {'tool_name': herramienta, 'tool_input': {'command': orden}, 'cwd': cwd or self.wt})
        return subprocess.run([sys.executable, '-I', GUARDIA, 'hook', '--modo=' + modo], input=entrada, env=env,
                              capture_output=True, text=True, timeout=20)

    def bloquea(self, *ordenes, **kw):
        for o in ordenes:
            with self.subTest(orden=o):
                r = self.correr(o, **kw)
                self.assertEqual(r.returncode, 2, o + '\n' + r.stderr)
                self.assertIn('GUARDIA DE PERMISOS', r.stderr)

    def pasa(self, *ordenes, **kw):
        for o in ordenes:
            with self.subTest(orden=o):
                r = self.correr(o, **kw)
                self.assertEqual(r.returncode, 0, o + '\n' + r.stderr)


class VariableVacia(Base):
    def test_bloquea(self):
        self.bloquea('chmod 660 $VACIA', 'chmod 660 "$VACIA"', 'chmod 660 "$f" && echo ok', 'f=""; chmod 660 "$f"',
                     'f=; chmod 660 "$f"', 'chmod 660 ""', "chmod 660 ''", 'chmod "$modo" storage', 'chown "$u" storage',
                     'chmod 660 "storage/$f"', 'chmod 660 "${f}"', 'chmod 660 "${f:-}"', 'chmod 660 $(ls storage)',
                     'chmod 660 "`pwd`/x"', 'rm -rf "$d"', 'rm -rf "$d/cache"', 'rm -r $1',
                     'for f in a b; do chmod 660 "$f"; done', 'find . -name x | xargs chmod 660',
                     'ls | xargs -I{} rm -rf {}')

    def test_pasa_con_garantia_o_valor_conocido(self):
        self.pasa('chmod 660 "${f:?}"', 'rm -rf "${d:?}/cache"', 'f=storage/logs/x.log; chmod 660 "$f"',
                  'chmod 660 "$PWD/storage"', 'rm -rf "$CIRCUITO_WT/storage/logs"', 'd=/tmp/abc; rm -rf "$d"',
                  'rm -f "$archivo"', 'rm "$archivo"')

    def test_asignacion_peligrosa_se_resuelve(self):
        self.bloquea('d=%s/storage; chmod 775 "${d:?}"' % self.principal,
                     'export D=%s/storage && rm -rf "$D"' % self.principal)


class RutaRelativa(Base):
    def test_dentro(self):
        self.pasa('chmod +x deploy/x.sh', 'chmod -x deploy/x.sh', 'chmod -R u+rwX storage', 'rm -rf storage/logs/viejo',
                  'rm -rf ./node_modules/.cache', 'cd storage && chmod 660 logs/x.log', 'rm -rf storage/logs/*')

    def test_fuera(self):
        self.bloquea('chmod 660 ../wt-2/x', 'rm -rf ..', 'rm -rf storage/../../wt-2', 'chmod -R 775 ../*',
                     'cd .. && rm -rf wt-2', 'cd %s && chmod 660 storage/framework/sessions' % self.principal,
                     '(cd %s; rm -rf storage)' % self.principal, 'cd "$destino" && chmod 660 x', 'cd - && rm -rf x')

    def test_el_cd_de_un_subshell_no_se_arrastra(self):
        self.pasa('(cd /etc && ls); chmod 660 storage/logs/x', 'x=$(cd /etc && pwd); rm -rf storage/logs/x')

    def test_cwd_ya_movido_al_principal(self):
        self.bloquea('chmod 660 storage/framework/sessions', cwd=self.principal)


class Symlinks(Base):
    def test_enlace_que_sale(self):
        self.bloquea('chmod 660 enlace-storage/framework/sessions', 'chmod -R 775 enlace-storage',
                     'rm -rf enlace-storage/', 'rm -rf enlace-storage/framework', 'rm -rf vendor/composer',
                     'chmod -R 755 vendor')

    def test_borrar_el_enlace_mismo_o_enlace_interno(self):
        self.pasa('rm -rf enlace-storage', 'chmod 660 enlace-propio/logs/x.log', 'rm -rf enlace-propio/logs/x')


class DentroYFuera(Base):
    def test_principal(self):
        p = self.principal
        self.bloquea('chmod 660 %s/storage/framework/sessions' % p, 'chmod -R 775 %s/bootstrap/cache' % p,
                     'rm -rf %s/storage/logs' % p, 'chown meganet:www-data %s/storage/app' % p,
                     'chgrp www-data %s/storage' % p, 'sudo chmod 2775 %s/storage/framework/sessions' % p,
                     'timeout 5 chmod 660 %s/storage/x' % p, '/bin/chmod 660 %s/storage/x' % p,
                     'bash -c "chmod 660 %s/storage/x"' % p, "sh -c 'rm -rf %s/storage'" % p,
                     'bash <<EOF\nrm -rf %s/storage\nEOF' % p, 'echo "$(rm -rf %s/storage)"' % p,
                     'true && rm --recursive --force %s/storage/logs' % p, 'rm -fR %s/vendor' % p,
                     'find %s/storage -type f -exec chmod 660 {} \\;' % p,
                     'if true; then chmod 660 %s/storage/x; fi' % p, 'chmod --reference=x %s/storage/x' % p)

    def test_otras_rutas(self):
        self.bloquea('chmod 755 /etc/nginx', 'chown -R www-data /var/www/otro', 'rm -rf /', 'rm -rf /tmp',
                     'rm -rf %s' % self.otro, 'rm -rf ~/x', 'cd && rm -rf proyectos')

    def test_dentro_y_tmp(self):
        self.pasa('chmod 660 %s/storage/logs/x.log' % self.wt, 'rm -rf %s/node_modules/.cache' % self.wt,
                  'rm -rf /tmp/algo', 'rm -rf /tmp/algo-*', 'chmod 600 /tmp/x', 'rm %s/storage/x.log' % self.principal,
                  'rm -f /etc/x')


class NoEstorba(Base):
    def test_lecturas_y_git(self):
        p = self.principal
        self.pasa('ls -la %s/storage' % p, 'stat %s/storage/framework/sessions' % p, 'grep -rn "chmod 660 $f" docs',
                  "grep -E 'ls|chmod 660 $f' docs/x.md", 'cat %s/storage/logs/x.log | grep chown' % p,
                  'git status', 'git rm -r --cached storage', 'git commit -m "no usar; rm -rf %s/storage"' % p,
                  'git commit -m "$(cat <<\'EOF\'\nchmod 660 $f\nrm -rf %s/storage\nEOF\n)"' % p,
                  "cat > doc.md <<'EOF'\nchmod 660 \"$f\"\nEOF\necho listo", '# chmod 660 $f\nls',
                  'echo chmod 660 $f', 'php artisan tinker --execute=\'echo "rm -rf /";\'',
                  'git log --grep=chmod 2>/dev/null | head', 'find %s/storage -name "*.log" -exec grep -l rm {} +' % p)

    def test_redireccion_no_es_ruta(self):
        self.pasa('chmod 600 /tmp/x > /dev/null 2>&1', 'rm -rf storage/logs/x 2>/dev/null || true')

    def test_otra_herramienta(self):
        self.pasa('chmod 660 $f', herramienta='Read')

    def test_sesion_fuera_del_circuito(self):
        fuera = {'CIRCUITO_SID': None, 'CIRCUITO_WT': None, 'CLAUDE_PROJECT_DIR': self.principal}
        self.pasa('chmod 2775 %s/storage/framework/sessions' % self.principal, cwd=self.principal, entorno=fuera)

    def test_slot_sin_variables_del_circuito(self):
        solo = {'CIRCUITO_SID': None, 'CIRCUITO_WT': None}
        self.bloquea('chmod 660 %s/storage' % self.principal, entorno=solo)
        self.pasa('chmod 660 storage/logs/x', entorno=solo)

    def test_falla_abierto(self):
        self.assertEqual(self.correr('', crudo='no es json').returncode, 0)
        self.assertEqual(self.correr('chmod 660 "sin cerrar').returncode, 0)


class Modos(Base):
    def test_avisar_deja_pasar_y_anota(self):
        r = self.correr('chmod 660 "$f"', modo='avisar')
        self.assertEqual(r.returncode, 0)
        self.assertEqual(r.stderr, '')
        with open(self.log, encoding='utf-8') as f:
            self.assertIn('HABRIA-BLOQUEADO [wt-1', f.read())

    def test_bloquear_anota(self):
        self.correr('rm -rf /etc/x')
        with open(self.log, encoding='utf-8') as f:
            self.assertRegex(f.read(), r'BLOQUEO \[wt-1')

    def test_sin_modo_es_avisar(self):
        self.assertEqual(self.correr('rm -rf /etc/x', modo='').returncode, 0)


class Cableado(unittest.TestCase):
    def test_las_vueltas_cargan_el_hook(self):
        with open(os.path.join(AQUI, 'hooks-circuito.json'), encoding='utf-8') as f:
            hook = json.load(f)['hooks']['PreToolUse'][0]
        self.assertEqual(hook['matcher'], 'Bash')
        orden = hook['hooks'][0]['command']
        self.assertIn('deploy/circuito/guardia-permisos.py hook --modo=bloquear', orden)
        self.assertTrue(orden.startswith('[ ! -f '), 'sin el guion en disco la vuelta no debe fallar')
        with open(os.path.join(AQUI, 'vuelta.sh'), encoding='utf-8') as f:
            vuelta = f.read()
        self.assertIn('--settings "$PROJ/deploy/circuito/hooks-circuito.json"', vuelta)
        self.assertIn('"${HOOKS_ARGS[@]}"', vuelta)


if __name__ == '__main__':
    unittest.main(verbosity=1)
