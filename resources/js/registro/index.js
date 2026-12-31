/**
 * Registro de componentes por módulo. app.js solo trae el núcleo (barra superior y piezas base);
 * cada módulo vive en su archivo de esta carpeta y se descarga solo en las páginas que lo usan.
 */
import * as administracion from "./administracion";
import * as agenda from "./agenda";
import * as clientes from "./clientes";
import * as centroProyecto from "./centro-proyecto";
import * as cobranza from "./cobranza";
import * as compartidos from "./compartidos";
import * as configuracion from "./configuracion";
import * as crm from "./crm";
import * as dashboard from "./dashboard";
import * as devtools from "./devtools";
import * as documentacionCorporativa from "./documentacion-corporativa";
import * as domiciliacion from "./domiciliacion";
import * as embajadores from "./embajadores";
import * as finanzas from "./finanzas";
import * as flotas from "./flotas";
import * as ia from "./ia";
import * as integraciones from "./integraciones";
import * as inventario from "./inventario";
import * as manual from "./manual";
import * as mapared from "./mapared";
import * as mapas from "./mapas";
import * as marketing from "./marketing";
import * as megafamilia from "./megafamilia";
import * as mensajes from "./mensajes";
import * as olts from "./olts";
import * as pagos from "./pagos";
import * as perfil from "./perfil";
import * as planes from "./planes";
import * as portalCliente from "./portal-cliente";
import * as red from "./red";
import * as supervision from "./supervision";
import * as talento from "./talento";
import * as tickets from "./tickets";
import * as torre from "./torre";
import * as vendedores from "./vendedores";
import * as voip from "./voip";
import * as warroom from "./warroom";
import * as whatsapp from "./whatsapp";

const MODULOS = [administracion, agenda, centroProyecto, clientes, cobranza, compartidos, configuracion, crm, dashboard, devtools, documentacionCorporativa, domiciliacion, embajadores, finanzas, flotas, ia, integraciones, inventario, manual, mapared, mapas, marketing, megafamilia, mensajes, olts, pagos, perfil, planes, portalCliente, red, supervision, talento, tickets, torre, vendedores, voip, warroom, whatsapp];

/** Componentes de la app principal (etiquetas que se usan en las páginas Blade). */
export const componentesRaiz = Object.assign({}, ...MODULOS.map((m) => m.raiz || {}));

/** Componentes globales: los usa otro componente por dentro (pestañas de fichas, etc.). */
export function registrarGlobales(app) {
    MODULOS.forEach((m) => Object.entries(m.globales || {}).forEach(([nombre, c]) => app.component(nombre, c)));
}
