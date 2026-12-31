// El Dashboard y el panel de la ONU todavía piden filtros con los nombres de la pantalla anterior.
// Aquí se traducen a los de MegaISP; se retira cuando esas dos piezas pasen a la capa propia.

const CLAVES = {
    olt_id: "olt",
    board: "tarjeta",
    port: "puerto",
    zone_id: "zona",
    odb_name: "caja",
    onu_type_id: "tipo",
    pon_type: "tipo_pon",
    custom_template_name: "perfil",
    mgmt_ip_mode: "ip_gestion",
    tr069: "tr069",
    voip_service: "voz",
    vlan: "vlan",
    upload_speed: "subida",
    download_speed: "bajada",
    status: "estado",
    signal: "senal",
    mode: "modo",
};

const VALORES = {
    estado: {
        Online: "en_linea",
        LOS: "corte",
        "Power fail": "sin_energia",
        Offline: "fuera_de_linea",
        Disabled: "deshabilitada",
    },
    senal: { "Very good": "buena", Warning: "advertencia", Critical: "critica" },
    modo: { Routing: "enrutador", Bridging: "puente" },
};

export function traducirFiltros(heredados) {
    const filtros = {};
    Object.entries(heredados || {}).forEach(([clave, valor]) => {
        const propia = CLAVES[clave];
        if (!propia || valor === null || valor === undefined || valor === "") return;
        const lista = (Array.isArray(valor) ? valor : [valor]).map(
            (v) => VALORES[propia]?.[v] ?? v
        );
        if (lista.length) filtros[propia] = lista;
    });
    return filtros;
}
