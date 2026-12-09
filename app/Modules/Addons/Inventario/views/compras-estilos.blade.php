{{-- #2612: estilos compartidos de la lista y el detalle de Compras. Diseño plano; azul cielo, verde, ámbar y gris (sin morado). Claro y oscuro con la paleta de #2583. --}}
<style>
    .inv-cmp { --azul: #1E88E5; --verde: #1D9E75; --ambar: #EF9F27; --rojo: #E53935; --gris: #607D8B; --borde: #E3E8EE; --fondo: #fff; --texto: #263238; }
    .inv-cmp .ic-cab { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .inv-cmp .ic-cab h4 { margin: 0; font-weight: 600; color: var(--texto); }
    .inv-cmp .ic-sub { color: var(--gris); font-size: 13px; }
    .inv-cmp .ic-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; text-decoration: none; cursor: pointer; font-size: 13px; display: inline-flex; gap: 6px; align-items: center; }
    .inv-cmp .ic-btn:hover { filter: brightness(.95); color: #fff; }
    .inv-cmp .ic-btn.sec { background: var(--fondo); color: var(--azul); border: 1px solid var(--azul); }
    .inv-cmp .ic-btn.peligro { background: var(--fondo); color: var(--rojo); border: 1px solid var(--rojo); }
    .inv-cmp .ic-btn.mini { padding: 3px 9px; font-size: 12px; }
    .inv-cmp .ic-btn[disabled] { opacity: .45; cursor: not-allowed; }
    .inv-cmp .ic-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--borde); margin-bottom: 14px; }
    .inv-cmp .ic-tab { background: none; border: 0; border-bottom: 2px solid transparent; padding: 8px 14px; color: var(--gris); cursor: pointer; font-size: 14px; }
    .inv-cmp .ic-tab.activa { color: var(--azul); border-bottom-color: var(--azul); font-weight: 500; }
    .inv-cmp .ic-filtros { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 12px; font-size: 13px; }
    .inv-cmp .ic-filtros input[type=search] { border: 1px solid var(--borde); border-radius: 6px; padding: 6px 10px; min-width: 240px; background: var(--fondo); color: var(--texto); }
    .inv-cmp .ic-filtros label { display: inline-flex; gap: 6px; align-items: center; color: var(--texto); margin: 0; cursor: pointer; }
    .inv-cmp table { width: 100%; background: var(--fondo); border: 1px solid var(--borde); border-radius: 8px; border-collapse: separate; border-spacing: 0; }
    .inv-cmp th, .inv-cmp td { padding: 8px 12px; border-bottom: 1px solid var(--borde); font-size: 13px; color: var(--texto); vertical-align: middle; }
    .inv-cmp th { color: var(--gris); font-weight: 500; text-align: left; }
    .inv-cmp tr:last-child td { border-bottom: 0; }
    .inv-cmp tr.total td { font-weight: 600; }
    .inv-cmp tr.cancelado td { color: var(--gris); text-decoration: line-through; }
    .inv-cmp tr.cancelado td.motivo { text-decoration: none; }
    .inv-cmp .num { text-align: right; white-space: nowrap; }
    .inv-cmp .ic-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; white-space: nowrap; }
    .inv-cmp .ic-chip.verde { background: #E1F5EE; color: #12735A; }
    .inv-cmp .ic-chip.ambar { background: #FDF1DC; color: #9A5B07; }
    .inv-cmp .ic-chip.gris { background: #ECEFF1; color: var(--gris); }
    .inv-cmp .ic-chip.rojo { background: #FDECEA; color: var(--rojo); }
    .inv-cmp .ic-ver { color: var(--azul); font-size: 16px; }
    .inv-cmp .ic-vacio { color: var(--gris); padding: 14px 0; }
    .inv-cmp .ic-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .inv-cmp .ic-tarjeta { background: var(--fondo); border: 1px solid var(--borde); border-left: 4px solid var(--c, var(--azul)); border-radius: 8px; padding: 12px 16px; }
    .inv-cmp .ic-tarjeta .v { font-size: 22px; font-weight: 600; color: var(--c, var(--azul)); line-height: 1.2; }
    .inv-cmp .ic-tarjeta .e { color: var(--gris); font-size: 13px; }
    .inv-cmp .ic-seccion { display: flex; justify-content: space-between; align-items: center; margin: 20px 0 8px; }
    .inv-cmp .ic-seccion h5 { margin: 0; font-weight: 600; color: var(--texto); }
    .inv-cmp .ic-pag { display: flex; gap: 8px; align-items: center; justify-content: flex-end; margin-top: 10px; font-size: 13px; color: var(--gris); }
    .inv-cmp .ic-aviso { background: #E3F2FD; color: #0D5FA8; border-radius: 8px; padding: 8px 12px; font-size: 13px; margin-bottom: 12px; }
    .inv-cmp .ic-dialogo { position: fixed; inset: 0; background: rgba(38,50,56,.4); display: flex; align-items: center; justify-content: center; z-index: 2000; }
    .inv-cmp .ic-dialogo > div { background: var(--fondo); border-radius: 8px; padding: 16px 18px; width: 640px; max-width: 94vw; max-height: 90vh; overflow: auto; }
    .inv-cmp .ic-dialogo h5 { margin: 0 0 10px; color: var(--texto); }
    .inv-cmp .ic-dialogo label { display: block; font-size: 13px; color: var(--gris); margin: 8px 0 3px; }
    .inv-cmp .ic-dialogo input, .inv-cmp .ic-dialogo select, .inv-cmp .ic-dialogo textarea { width: 100%; border: 1px solid var(--borde); border-radius: 6px; padding: 6px 8px; background: var(--fondo); color: var(--texto); }
    .inv-cmp .ic-dialogo td input { width: 110px; text-align: right; }
    .inv-cmp .ic-dialogo .pie { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
    .inv-cmp .ic-error { color: var(--rojo); font-size: 13px; margin-top: 8px; }
    .inv-cmp .ic-mapa { height: 320px; border: 1px solid var(--borde); border-radius: 8px; }
    [data-layout-mode=dark] .inv-cmp { --borde: #3a3d50; --gris: #8c95a3; --fondo: #2a2d3e; --texto: #ced4da; }
    [data-layout-mode=dark] .inv-cmp .ic-cab h4, [data-layout-mode=dark] .inv-cmp .ic-seccion h5 { color: #e9ecef; }
    [data-layout-mode=dark] .inv-cmp th { color: #adb5bd; }
    [data-layout-mode=dark] .inv-cmp .ic-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
    [data-layout-mode=dark] .inv-cmp .ic-btn.peligro { background: transparent; color: #ef9a9a; border-color: #e53935; }
    [data-layout-mode=dark] .inv-cmp .ic-tab.activa, [data-layout-mode=dark] .inv-cmp .ic-ver { color: #90caf9; border-bottom-color: #90caf9; }
    [data-layout-mode=dark] .inv-cmp .ic-chip.verde { background: rgba(29, 158, 117, .2); color: #7fd8b9; }
    [data-layout-mode=dark] .inv-cmp .ic-chip.ambar { background: rgba(239, 159, 39, .2); color: #f6c67a; }
    [data-layout-mode=dark] .inv-cmp .ic-chip.gris { background: rgba(144, 164, 174, .18); color: #b0bec5; }
    [data-layout-mode=dark] .inv-cmp .ic-chip.rojo { background: rgba(229, 57, 53, .18); color: #ef9a9a; }
    [data-layout-mode=dark] .inv-cmp .ic-aviso { background: rgba(30, 136, 229, .18); color: #90caf9; }
    [data-layout-mode=dark] .inv-cmp .ic-dialogo input, [data-layout-mode=dark] .inv-cmp .ic-dialogo select, [data-layout-mode=dark] .inv-cmp .ic-dialogo textarea,
    [data-layout-mode=dark] .inv-cmp .ic-filtros input[type=search] { background: #232637; }
</style>
<script>
window.invCmp = window.invCmp || {
    csrf: function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; },
    enviar: function (url, datos) {
        return fetch(url, {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': invCmp.csrf()}, body: JSON.stringify(datos)})
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) { throw new Error(j.errors ? Object.values(j.errors)[0][0] : (j.message || (r.status === 403 ? 'No tienes permiso para esta acción.' : 'No se pudo guardar.'))); }
                return j; }); });
    },
    leer: function (url) { return fetch(url, {headers: {'Accept': 'application/json'}}).then(function (r) { if (!r.ok) { throw new Error('No se pudo cargar.'); } return r.json(); }); },
    esc: function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[x]; }); },
    num: function (n) { return Number(n || 0).toLocaleString('es-MX', {maximumFractionDigits: 2}); },
    dinero: function (n) { return n == null ? '—' : Number(n).toLocaleString('es-MX', {style: 'currency', currency: 'MXN'}); },
    fecha: function (f) { if (!f) { return '—'; } var d = new Date(String(f).substring(0, 10) + 'T12:00:00'); return isNaN(d) ? invCmp.esc(f) : d.toLocaleDateString('es-MX', {day: '2-digit', month: 'short', year: 'numeric'}); },
    hoy: function () { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
    chip: function (color, texto) { return '<span class="ic-chip ' + color + '">' + invCmp.esc(texto) + '</span>'; },
    saldo: function (s) {
        if (s.tipo === 'debes') { return {color: '#E53935', texto: 'Le debes ' + invCmp.dinero(s.monto)}; }
        if (s.tipo === 'favor') { return {color: '#1D9E75', texto: 'A tu favor ' + invCmp.dinero(s.monto)}; }
        return {color: '#607D8B', texto: 'Sin saldo'};
    }
};
</script>
