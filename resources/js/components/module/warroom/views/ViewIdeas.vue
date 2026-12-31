<template>
    <div class="wr-ideas">
        <div class="wr-ideas-head">
            <h5>Ideas</h5>
            <p>Buscador de primeros clientes</p>
        </div>

        <section class="wr-ideas-card">
            <h6>Qué es</h6>
            <p>
                Skill de Claude (Claude Code, claude.ai y Cowork) que, a partir de la URL de un negocio o startup,
                busca posibles primeros clientes con evidencia verificable en señales públicas. Entrega una lista corta
                con puntuación de 0 a 100, canales sugeridos, borradores de mensaje y un informe HTML.
                Solo investiga y redacta: nunca envía mensajes.
            </p>
        </section>

        <section class="wr-ideas-card">
            <h6>Cómo funciona</h6>
            <ol type="a">
                <li>Define el perfil de cliente ideal, principal y adyacente, con criterios de descarte.</li>
                <li>Busca señales públicas de dolor, demanda, workarounds, cambio de proveedor y momento de compra, en paralelo con subagentes.</li>
                <li>Abre cada fuente original para verificarla.</li>
                <li>Puntúa y redacta aperturas basadas solo en la fuente citada.</li>
            </ol>
            <p>Modo estándar: unos 10 a 15 minutos en Claude Code, más en Cowork.</p>
        </section>

        <section class="wr-ideas-card">
            <h6>Cómo se instala</h6>
            <p>Cualquiera de estas opciones:</p>
            <ul>
                <li v-for="c in COMANDOS" :key="c.texto">
                    {{ c.etiqueta }}
                    <div class="wr-ideas-cmd">
                        <code>{{ c.texto }}</code>
                        <button type="button" :aria-label="`Copiar comando: ${c.etiqueta}`" @click="copiar(c.texto)">
                            <i class="ti" :class="copiado === c.texto ? 'ti-check' : 'ti-copy'"></i>
                            {{ copiado === c.texto ? 'Copiado' : 'Copiar' }}
                        </button>
                    </div>
                </li>
                <li>Marketplace de plugins de Claude Code.</li>
                <li>Subir el ZIP de Releases en la app de escritorio o en Cowork.</li>
                <li>Clonar el repositorio y ejecutar <code>scripts/install.js</code>.</li>
            </ul>
            <p v-if="errorCopia" role="alert">No se pudo copiar: selecciona el comando y cópialo a mano.</p>
        </section>

        <section class="wr-ideas-card">
            <h6>Fuente</h6>
            <p><a :href="REPO" target="_blank" rel="noopener noreferrer">{{ REPO }}</a></p>
            <p>
                Licencia MIT. Proyecto muy nuevo (pocas estrellas, un solo commit): revisarlo antes de instalarlo.
                Origen: reel de Armelix Dev visto el 18-dic-2026.
            </p>
        </section>

        <section class="wr-ideas-card">
            <h6>Dónde sirve y dónde no</h6>
            <p>Evaluación de Irving y Claude.</p>
            <ul>
                <li><strong>Internet residencial: no sirve.</strong> No deja señales públicas por hogar, el skill evita datos personales y el problema real es cobertura casa por casa.</li>
                <li><strong>Internet dedicado: sirve a medias.</strong> Las empresas sí dejan señales públicas (sucursal nueva, vacantes de TI, quejas de su proveedor), pero la geografía manda y el skill no conoce la cobertura de fibra; conviene cruzar con el mapa de red y las banderas de cliente.</li>
                <li><strong>Medussa (venderle la plataforma a otros ISP): el mejor caso de uso</strong>, porque el cliente ideal (ISP pequeños con dolor de gestión) sí deja señales públicas.</li>
            </ul>
        </section>

        <section class="wr-ideas-card">
            <h6>Siguiente paso sugerido</h6>
            <p>Probarlo con la URL de Medussa y revisar la lista que devuelva antes de usar cualquier mensaje.</p>
        </section>

        <section class="wr-ideas-card">
            <h6>Seguimiento</h6>
            <p>Estado: Pendiente de revisar</p>
            <p>Fecha de captura: 18-dic-2026</p>
        </section>
    </div>
</template>

<script setup>
import { ref } from 'vue';

// Ficha informativa de solo lectura (item #3244): contenido fijo, sin llamadas al servidor.
const REPO = 'https://github.com/carolinacherry/claude-first-customer-finder-skill';
const COMANDOS = [
    { etiqueta: 'Comando skills', texto: 'npx skills add carolinacherry/claude-first-customer-finder-skill' },
    { etiqueta: 'Instalador npm', texto: 'npx --yes claude-first-customer-finder-skill' },
];

const copiado = ref('');
const errorCopia = ref(false);

// En la LAN por http no existe navigator.clipboard: se copia con un textarea temporal.
function copiarConTextarea(texto) {
    const area = document.createElement('textarea');
    area.value = texto;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    const ok = document.execCommand('copy');
    area.remove();
    return ok;
}

async function copiar(texto) {
    let ok = false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(texto);
            ok = true;
        } else {
            ok = copiarConTextarea(texto);
        }
    } catch (e) {
        ok = copiarConTextarea(texto);
    }
    errorCopia.value = !ok;
    copiado.value = ok ? texto : '';
}
</script>

<style scoped>
.wr-ideas { display: flex; flex-direction: column; gap: 10px; max-width: 860px; }
.wr-ideas-head h5 { margin: 0; font-size: 16px; font-weight: 600; color: var(--wr-text); }
.wr-ideas-head p { margin: 0; color: var(--wr-text-muted); }
.wr-ideas-card {
    background: var(--wr-surface);
    border: 1px solid var(--wr-border);
    border-left: 3px solid var(--mn-principal);
    border-radius: 8px;
    padding: 12px 14px;
    font-size: 13px;
    line-height: 1.55;
    overflow-wrap: anywhere;
}
.wr-ideas-card h6 { margin: 0 0 6px; font-size: 14px; font-weight: 600; color: var(--wr-text); }
.wr-ideas-card p { margin: 0 0 6px; }
.wr-ideas-card p:last-child, .wr-ideas-card ul:last-child, .wr-ideas-card ol:last-child { margin-bottom: 0; }
.wr-ideas-card ol, .wr-ideas-card ul { padding-left: 20px; margin: 0 0 6px; }
.wr-ideas-card a { color: var(--mn-300); text-decoration: underline; }
.wr-ideas-card code { color: var(--mn-100); }
.wr-ideas-cmd {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    background: rgba(0,0,0,0.35);
    border: 1px solid var(--wr-border);
    border-radius: 6px;
    padding: 8px 10px;
    margin: 4px 0 6px;
}
.wr-ideas-cmd code { flex: 1 1 200px; min-width: 0; }
.wr-ideas-cmd button {
    background: transparent;
    border: 1px solid var(--mn-principal);
    border-radius: 5px;
    color: var(--mn-100);
    padding: 6px 12px;
    cursor: pointer;
    white-space: nowrap;
}
</style>
