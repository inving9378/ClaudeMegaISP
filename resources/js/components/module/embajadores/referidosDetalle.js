// Textos de «Referidos directos» del detalle del embajador.
export const ESTADOS_REFERIDO = {
    pending_threshold: 'En espera de umbral',
    active: 'Activo',
    completed: 'Completado',
    cancelled: 'Cancelado',
};

export function referidoEstado(s) {
    return ESTADOS_REFERIDO[s] || s || '—';
}

export function referidoNombre(r) {
    const info = r?.referred_client?.client_main_information;
    const n = info ? `${info.name || ''} ${info.father_last_name || ''}`.trim() : '';
    return n || `#${r?.referred_client_id ?? r?.referred_client?.id ?? ''}`;
}
