// #3432: una sola copia de Quasar y de Vue en la página.
// Antes el layout cargaba sueltos vue.global 3.2 y quasar.umd (con su propio Vue) además de app.js, que trae
// Vue 3.5 y el mismo quasar.umd. `app.use(Quasar)` y `window.Quasar.Notify` usaban la copia suelta, así que los
// avisos, diálogos y la pantalla de carga corrían sobre el Vue viejo. Ahora `window.Quasar` es la copia de
// app.js. Va como el primer import de app.js: los módulos se evalúan en el orden de sus import, y así ya
// existe cuando corre cualquier otro.
import Quasar from "../../public/plugins/quasar/js/quasar.umd.prod";

window.Quasar = Quasar;

export default Quasar;
