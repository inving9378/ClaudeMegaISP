// #2301 — «Configurar site» abre en la última pestaña de cada usuario. Solo DEV: crea dos usuarios temporales con
// permisos distintos (nunca toca cuentas reales) y los borra al final; toda escritura a /mapa-red/api se aborta.
// Necesita la rama servida (php artisan serve) con el build de DESARROLLO.
// Uso: BASE=http://127.0.0.1:8199 node deploy/circuito/medicion/pestana-site-2301.cjs <site>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8199';
const OUT = process.env.OUT || '/home/meganet/circuito/capturas-pestana-site';
const site = Number(process.argv[2]);
if (!site) { console.error('Uso: BASE=<url> … <site>'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const php = (c) => execFileSync('php', ['artisan', 'tinker', `--execute=${c}`], { encoding: 'utf8' }).trim().split('\n').pop();
const CLAVE = `E2e-${Math.random().toString(36).slice(2)}-Aa1`;
const PREFIJO = 'e2e_pestana_';
const USUARIOS = [
  { alias: 'A', rol: 'super-administrator', elige: 'Dispositivos y conexiones' },
  { alias: 'B', rol: 'Administrador', elige: 'Material' },
].map((u) => ({ ...u, login: `${PREFIJO}${u.alias.toLowerCase()}_${Date.now()}` }));
const borrar = () => php(`foreach(\\App\\Models\\User::where("login_user","like","${PREFIJO}%")->get() as $u){ \\DB::table("preferencias_vista_usuario")->where("user_id",$u->id)->delete(); $u->syncRoles([]); $u->delete(); } echo "ok";`);
const crear = (u) => php(`$u=new \\App\\Models\\User(); $u->name="E2E Pestana ${u.alias}"; $u->login_user="${u.login}"; $u->email="${u.login}@example.invalid"; $u->password=app(\\App\\Services\\Security\\PasswordService::class)->make("${CLAVE}"); $u->estado="activo"; $u->save(); $u->assignRole("${u.rol}"); echo "ok";`);
const guardada = (u) => php(`echo json_encode(\\DB::table("preferencias_vista_usuario")->where("vista","mapared_site")->where("user_id",\\App\\Models\\User::where("login_user","${u.login}")->value("id"))->value("valor"));`);

let fallas = 0;
const punto = (n, ok, det = '') => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n}${det ? ' — ' + det : ''}`); };

(async () => {
  borrar();
  const browser = await chromium.launch();
  try {
    const capa = php(`echo json_encode(\\App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer::find(${site})->toArray());`);
    for (const u of USUARIOS.filter((x) => !process.env.SOLO || x.alias === process.env.SOLO)) {
      crear(u);
      const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 } });
      const page = await ctx.newPage();
      page.setDefaultTimeout(180000);
      const errores = [], lienzo = [], guardados = [], abortadas = [];
      page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
      page.on('request', (q) => {
        if (/\/layers\/configuration\/\d+/.test(q.url())) lienzo.push(q.url());
        if (q.method() === 'PUT' && /preferencias-vista\/mapared_site/.test(q.url())) guardados.push(JSON.parse(q.postData()).valor);
      });
      await page.route('**/mapa-red/api/**', (rt) => {
        const q = rt.request();
        if (q.method() === 'GET' || /\/layers\/configuration\/\d+(\?|$)/.test(q.url())) return rt.continue();
        abortadas.push(`${q.method()} ${new URL(q.url()).pathname}`);
        return rt.abort();
      });
      // El formulario se llena con la página ya cargada (antes, el montaje puede vaciarlo) y se reintenta una vez.
      for (let intento = 1; ; intento++) {
        await page.goto(`${BASE}/login`, { waitUntil: 'load' });
        await page.waitForTimeout(1500);
        await page.fill('input[name="email"]', u.login);
        await page.fill('input[name="password"]', CLAVE);
        const entro = await Promise.all([page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 60000, waitUntil: 'domcontentloaded' }), page.keyboard.press('Enter')]).then(() => true, () => false);
        if (entro) break;
        if (intento === 2) throw new Error(`no entró ${u.alias}: ${page.url()} ${(await page.locator('body').innerText()).slice(0, 200)}`);
      }

      const entrar = async (query = '') => {
        await page.goto(`${BASE}/mapa-red${query}`, { waitUntil: 'domcontentloaded' });
        await page.waitForFunction(() => document.querySelector('.leaflet-container'), null, { timeout: 90000 }).catch(async (e) => {
          await page.screenshot({ path: `${OUT}/diagnostico.png` });
          console.log('DIAG', page.url(), errores.join(' | '), (await page.locator('body').innerText()).slice(0, 200));
          throw e;
        });
        await page.waitForTimeout(4000);
      };
      /** Como el doble clic sobre el marcador (son canvas): fija el estado del componente del mapa. */
      const abrir = async () => {
        await page.waitForFunction((json) => {
          const buscar = (vn, prof = 0) => {
            if (!vn || prof > 60) return null;
            const st = vn.component?.setupState;
            if (st?.dialogs && 'site_config' in st.dialogs && 'currentObject' in st) return vn.component;
            for (const h of [vn.component?.subTree, ...(Array.isArray(vn.children) ? vn.children : []), ...(vn.dynamicChildren ?? [])]) {
              if (h && typeof h === 'object') { const r = buscar(h, prof + 1); if (r) return r; }
            }
            return null;
          };
          const inst = buscar(document.querySelector('#init-vue')?.__vue_app__?._instance?.vnode);
          if (!inst) return false;
          inst.setupState.currentObject = JSON.parse(json);
          inst.setupState.dialogs.site_config = true;
          return true;
        }, capa);
        await page.locator('.mr-pestanas .q-tab--active').waitFor();
        await page.waitForTimeout(3000);
      };
      const activa = () => page.locator('.mr-pestanas .q-tab--active .q-tab__label').innerText();
      const elegir = async (nombre) => { await page.locator('.mr-pestanas .q-tab', { hasText: nombre }).click(); await page.waitForTimeout(2500); };
      const cerrar = async () => {
        await page.locator('.mr-cabecera__titulo button').last().click();
        await page.locator('.mr-pestanas').waitFor({ state: 'detached' });
        await page.waitForTimeout(800);
      };
      const placas = () => page.locator('.mr-placa-equipo').count();
      /** Encuadre: dónde queda cada rack en pantalla. */
      const encuadre = () => page.evaluate(() => [...document.querySelectorAll('[data-mr-caja]')].map((e) => { const r = e.getBoundingClientRect(); return [e.dataset.mrCaja, Math.round(r.x), Math.round(r.y), Math.round(r.width)].join(':'); }).join(' '));
      const foto = async (n) => {
        // Sin nombres del mapa de dev en la evidencia.
        await page.evaluate(() => { const t = document.querySelector('.mr-cabecera__titulo .q-toolbar__title'); if (t) t.textContent = 'Configurar site · Site de prueba'; });
        await page.screenshot({ path: `${OUT}/${u.alias}-${n}.png` });
      };
      const P = (n) => `[${u.alias} · ${u.rol}] ${n}`;

      await entrar();
      await abrir();
      punto(P('usuario nuevo inicia en Información'), (await activa()) === 'Información', await activa());
      punto(P('abrir no guarda ni pide el lienzo'), !guardados.length && !lienzo.length, `PUT=${guardados.length} lienzo=${lienzo.length}`);
      await elegir(u.elige);
      const placasAMano = await placas();
      const encuadreAMano = await encuadre();
      if (placasAMano) await foto('a-mano');
      const pedidosAMano = lienzo.length;
      await cerrar();
      await abrir();
      punto(P(`reabre en «${u.elige}»`), (await activa()) === u.elige, await activa());
      const encuadreReabierto = await encuadre();
      lienzo.length = 0;
      await entrar();
      await abrir();
      const encuadreRecargado = await encuadre();
      punto(P('el encuadre al restaurar es el de elegirla a mano'), encuadreReabierto === encuadreAMano && encuadreRecargado === encuadreAMano, `a mano «${encuadreAMano}» · reabrir «${encuadreReabierto}» · recargar «${encuadreRecargado}»`);
      punto(P(`tras recargar la página abre en «${u.elige}»`), (await activa()) === u.elige, await activa());
      punto(P('restaurar pide lo mismo que abrir a mano'), lienzo.length === pedidosAMano && (await placas()) === placasAMano, `lienzo ${lienzo.length}/${pedidosAMano}, placas ${await placas()}/${placasAMano}`);
      punto(P('restaurar no vuelve a guardar'), guardados.length === 1, JSON.stringify(guardados));
      await foto('recordada');
      await cerrar();

      if (u.alias === 'B') {
        await entrar(`?nodo=${JSON.parse(capa).classification}:${site}&abrir=configuracion&pestana=conexiones`);
        await page.locator('.mr-pestanas .q-tab--active').waitFor({ timeout: 60000 }).catch(async (e) => {
          await page.screenshot({ path: `${OUT}/diagnostico.png` });
          console.log('DIAG', page.url(), errores.join(' | '), 'abortadas:', abortadas.join(', '));
          throw e;
        });
        await page.waitForTimeout(3000);
        punto(P('el enlace directo manda sobre la preferencia'), (await activa()) === 'Dispositivos y conexiones', await activa());
        await cerrar();
        await abrir();
        punto(P('después del enlace, abrir a mano vuelve a la guardada'), (await activa()) === u.elige && guardados.length === 1, `${await activa()} PUT=${guardados.length}`);
        await elegir('Información');
        await cerrar();
        await abrir();
        punto(P('volver a Información también se recuerda'), (await activa()) === 'Información', await activa());
        await cerrar();
      }
      punto(P('sin errores de JavaScript'), !errores.length, errores.join(' | '));
      console.log(P(`guardada en servidor: ${guardada(u)}; escrituras abortadas: ${abortadas.join(', ') || 'ninguna'}`));
      await ctx.close();
    }
  } finally {
    await browser.close();
    borrar();
  }
  console.log(fallas ? `${fallas} falla(s)` : 'TODO PASA');
  process.exit(fallas ? 1 : 0);
})().catch((e) => { console.error(e); try { borrar(); } catch (_) {} process.exit(1); });
