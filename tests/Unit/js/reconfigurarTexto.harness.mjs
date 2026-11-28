// Arnés de Node de #1692: imprime en JSON las frases del helper para casos fijos (lo lee MapaRedReconfigurarTextoJsTest.php).
import path from 'node:path';
import { pathToFileURL } from 'node:url';
const raiz = process.argv[2];
const { frasesDeCambios, textoDisposicion } = await import(pathToFileURL(path.join(raiz, 'resources/js/components/module/mapared/helper/reconfigurarTexto.js')).href);
const d = (k, despues, antes = null) => ({ [k]: { antes, despues } });
console.log(JSON.stringify({
    odf: frasesDeCambios({ ...d('cuadricula', true), ...d('columns', 12), ...d('rows', 8), ...d('buffer12', true), ...d('colores_hilo', 'tia598_12'), ...d('fibras_abajo', true) }),
    odf_solo_filas: frasesDeCambios(d('rows', 4)),
    switch_2f: frasesDeCambios(d('disposicion', { filas: 2, origen: 'izq', orden: 'impares_arriba' })),
    switch_der: textoDisposicion({ filas: 1, origen: 'der' }),
    olt_cero: frasesDeCambios({ ...d('primera_tarjeta', 0), ...d('primera_tarjeta_supuesta', true) }),
    desconocida: frasesDeCambios(d('otra_clave', 1)),
    vacio: frasesDeCambios(null),
}));
