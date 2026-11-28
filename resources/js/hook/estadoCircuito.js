// #1467 — una sola petición a /api/roadmap/circuito/estado para todos los componentes de la Torre.
// Las llamadas simultáneas comparten la misma promesa y lo recién pedido (<2 s) se reutiliza.
import axios from "axios";

let enVuelo = null;
let ultimo = null;
const MEMO_MS = 2000;

export function pedirEstadoCircuito() {
    if (enVuelo) return enVuelo;
    if (ultimo && Date.now() - ultimo.t < MEMO_MS) return Promise.resolve(ultimo.res);
    enVuelo = axios.get("/api/roadmap/circuito/estado")
        .then((res) => { ultimo = { t: Date.now(), res }; return res; })
        .finally(() => { enVuelo = null; });
    return enVuelo;
}
