// #2085 — caja de empalme, NAP, OLT y puerto PON por la lupa (árbol plegado) contra el 80. Solo lectura.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const OUT='/home/meganet/circuito/capturas-buscador-unico';
const casos=[['caja-empalme','CAJA DE EMPALME SAMSUNG','Mufa'],['nap','CAJA BLANCA Z351N','Caja'],['olt','olt','OLT'],['puerto-pon','olt','Puerto PON']];
(async () => {
 const b=await chromium.launch(); const c=await b.newContext({storageState:'/home/meganet/circuito/sesion-80/prueba_admin.json',viewport:{width:1366,height:800}});
 const p=await c.newPage(); const res=[];
 await p.route('**/mapa-red/api/**', rt => rt.request().method()==='GET' || /\/layers\/configuration\/\d+$|preferencias|\/zona/.test(rt.request().url()) ? rt.continue() : rt.abort());
 await p.goto('http://192.168.105.11/mapa-red',{waitUntil:'domcontentloaded',timeout:150000});
 await p.waitForSelector('.leaflet-container',{timeout:150000}); await p.waitForTimeout(15000);
 const s=await p.locator('#fullscreen-map .q-splitter__separator').first().boundingBox();
 const pa=await p.locator('#fullscreen-map .q-splitter__before').first().boundingBox();
 await p.mouse.move(s.x+s.width/2,s.y+300); await p.mouse.down(); await p.mouse.move(pa.x,s.y+300,{steps:8}); await p.mouse.up(); await p.waitForTimeout(2000);
 const centro=()=>p.evaluate(()=>document.querySelector('.leaflet-map-pane')?.style.transform+'|'+[...document.querySelectorAll('.leaflet-tile')].slice(0,3).map(t=>t.getAttribute('src')).join());
 for (const [tag,q,etq] of casos) { const r={tag,q,etq};
  try { r.lupaTapada=await p.evaluate(()=>{const e=document.querySelector('.mapared-lupa-btn'),q=e.getBoundingClientRect(),h=document.elementFromPoint(q.x+q.width/2,q.y+q.height/2);const tapada=!e.contains(h);e.click();return tapada});
   const campo=p.locator('.mapared-lupa-panel input').first(); await campo.fill(q);
   const fila=p.locator('.mapared-lupa-panel .buscador-mapa-red__item').filter({has:p.locator('.buscador-mapa-red__tipo',{hasText:new RegExp('^\\s*'+etq+'\\s*$')})}).first();
   await fila.waitFor({timeout:30000}); r.fila=(await fila.innerText()).replace(/\n/g,' | ');
   await p.screenshot({path:`${OUT}/despues-1366-light-lupa-${tag}-1-resultados.png`});
   const antes=await centro(); await fila.click(); await p.waitForTimeout(10000);
   r.centrado=(await centro())!==antes; r.globos=await p.locator('.leaflet-popup').count(); r.nodosArbol=await p.locator('[id^=node-]').count(); r.lupaCerrada=(await p.locator('.mapared-lupa-panel').count())===0;
   await p.screenshot({path:`${OUT}/despues-1366-light-lupa-${tag}-2-elegido.png`});
  } catch(e){ r.error=e.message.split('\n')[0]; await p.screenshot({path:`${OUT}/despues-1366-light-lupa-${tag}-error.png`}).catch(()=>{}); await p.keyboard.press('Escape'); }
  console.log(JSON.stringify(r)); res.push(r); }
 require('fs').writeFileSync(`${OUT}/resultado-lupa-cuatro.json`,JSON.stringify(res,null,1)); await b.close();
})();
