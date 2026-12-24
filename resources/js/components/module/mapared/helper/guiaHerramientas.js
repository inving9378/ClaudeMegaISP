// #2434 — Textos y mapa de la barra de herramientas nueva del Mapa de Red y de la «Guía de herramientas».
// UN SOLO LUGAR para corregir textos: cada entrada describe lo que el código REALMENTE hace (inventario
// hecho sobre LeafletMapRed.vue). `sel` es el selector del botón real de la barra actual: la barra nueva
// no reimplementa nada, solo le hace clic al botón de siempre (ninguna función se pierde ni se duplica).
// #2667: `activo` = selector que existe en el mapa mientras la herramienta está encendida (clase «<estado>-active»
// que Leaflet.EasyButton pone a su botón); la barra lo usa para marcarla como activa y que se vea cómo apagarla.
export const GRUPOS = [
    { clave: "moverme", nombre: "Moverme" }, // #3020: «Zonas de cobertura» tiene ícono propio junto al árbol, ya no está en «Más»
    { clave: "ver", nombre: "Ver" },
    { clave: "rutas", nombre: "Rutas" },
    { clave: "dibujar", nombre: "Dibujar" },
    { clave: "analizar", nombre: "Analizar" },
    { clave: "zonas", nombre: "Zonas" },
    { clave: "alta", nombre: "Agregar elemento" },
    { clave: "trazar", nombre: "Trazar red" },
    { clave: "ayuda", nombre: "Exportar y ayuda" },
    { clave: "zoom", nombre: "Zoom" },
];

export const HERRAMIENTAS = [
    // ── Ver
    { id: "capas", grupo: "ver", icono: "layers", nombre: "Capas del mapa", sel: ".capas-panel__header",
      texto: "Abre o recoge el panel de Capas: casillas para encender o apagar cajas de servicio, cajas de empalme, clientes y demás capas, el color de las cajas y la leyenda de colores." },
    { id: "descripciones", grupo: "ver", icono: "visibility", nombre: "Mostrar u ocultar descripciones", sel: ".fa-eye, .fa-eye-slash",
      texto: "Muestra u oculta las etiquetas con la descripción de los elementos dibujados y de los clientes en el mapa." },
    { id: "pantalla", grupo: "ver", icono: "fullscreen", nombre: "Pantalla completa", sel: ".fa-expand, .fa-compress",
      texto: "Pone el mapa en pantalla completa; al volver a usarlo sale de ella." },
    { id: "historial", grupo: "ver", icono: "history", nombre: "Historial (vistos recientemente)", sel: ".mapared-recientes-btn",
      texto: "Lista los últimos elementos que abriste para volver a ellos con un clic. Solo aparece si ya viste algún elemento." },
    // ── Rutas
    { id: "rutas", grupo: "rutas", icono: "alt_route", nombre: "Rutas encendidas", sel: null,
      texto: "Muestra cuántas rutas tienes encendidas desde el árbol. Se encienden y apagan con sus casillas en el árbol de la izquierda; esta pastilla solo informa." },
    // ── Zonas (#2497: botón de la barra, entre Datos y Agregar elemento)
    { id: "zonas", grupo: "zonas", icono: "account_tree", nombre: "Zonas", sel: null,
      texto: "Abre, debajo del botón, el panel para encender grupos de clientes por zona, colonia o segmento." },
    // ── Dibujar
    { id: "poligono", grupo: "dibujar", icono: "pentagon", nombre: "Polígono", sel: ".leaflet-draw-draw-polygon",
      texto: "Dibuja un polígono punto por punto; las líneas no pueden cruzarse. Termina haciendo clic en el primer punto." },
    { id: "rectangulo", grupo: "dibujar", icono: "crop_square", nombre: "Rectángulo", sel: ".leaflet-draw-draw-rectangle",
      texto: "Dibuja un rectángulo arrastrando de una esquina a la opuesta." },
    { id: "circulo", grupo: "dibujar", icono: "radio_button_unchecked", nombre: "Círculo", sel: ".leaflet-draw-draw-circle",
      texto: "Dibuja un círculo: clic en el centro y arrastra hasta el radio que quieras." },
    { id: "linea", grupo: "dibujar", icono: "show_chart", nombre: "Línea", sel: ".leaflet-draw-draw-polyline",
      texto: "Dibuja una línea con varios puntos; termina con doble clic o con «Terminar»." },
    // ── Analizar (y Exportar en «Exportar y ayuda»)
    { id: "filtrar", grupo: "analizar", icono: "filter_alt", nombre: "Filtrar cajas de servicio con puertos libres", sel: ".fa-filter", activo: ".solo-naps-libres-on-active",
      texto: "Muestra solo las cajas de servicio que tienen puertos libres. Vuelve a usarlo para mostrar todas." },
    { id: "salud", grupo: "analizar", icono: "monitor_heart", nombre: "Ocupación / salud de cajas de servicio", sel: ".fa-signal, .fa-heartbeat", activo: ".vista-salud-active",
      texto: "Cambia el color de las cajas de servicio entre ocupación de puertos y salud (señal) de la caja." },
    { id: "jerarquia", grupo: "analizar", icono: "account_tree", nombre: "Árbol derivado del nodo", sel: ".fa-sitemap", activo: ".arbol-derivado-visible-active",
      texto: "Muestra u oculta, sobre el mapa, la red que cuelga del nodo seleccionado." },
    { id: "exportar", grupo: "ayuda", icono: "download", nombre: "Exportar mapa", sel: ".fa-download",
      texto: "Abre las opciones para exportar el mapa: KML, KMZ, PDF o imagen." },
    { id: "cadena", grupo: "analizar", icono: "timeline", nombre: "Auditoría de la cadena de luz", sel: ".mapared-cadena-luz-btn",
      texto: "Abre la auditoría de la cadena de luz por puerto PON." },
    { id: "pendientes", grupo: "analizar", icono: "drive_file_rename_outline", nombre: "Pendientes de nombre de caja", sel: ".mapared-pendientes-btn",
      texto: "Lista las cajas que aún esperan su nombre definitivo." },
    { id: "revision", grupo: "analizar", icono: "fact_check", nombre: "Revisión de mediciones de potencia", sel: ".mapared-revision-mediciones-btn",
      texto: "Para supervisores: revisa las mediciones de potencia registradas. Solo aparece con el permiso." },
    // ── Agregar elemento (los 14 botones de alta de la barra actual; solo salen los que tu permiso deja ver)
    { id: "alta0", grupo: "alta", icono: "folder", nombre: "Carpeta", sel: '.leaflet-control-cascadeButtons button[title="Carpeta"]',
      texto: "Crea una carpeta de proyecto. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta1", grupo: "alta", icono: "hexagon", nombre: "Región", sel: '.leaflet-control-cascadeButtons button[title="Región"]',
      texto: "Dibuja una región (polígono) y le pide sus datos. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta2", grupo: "alta", icono: "timeline", nombre: "Ruta", sel: '.leaflet-control-cascadeButtons button[title="Ruta"]',
      texto: "Dibuja una ruta y le pide sus datos. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta3", grupo: "alta", icono: "warehouse", nombre: "Site", sel: '.leaflet-control-cascadeButtons button[title="Site"]',
      texto: "Agrega un site en el mapa. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta4", grupo: "alta", icono: "call_merge", nombre: "Caja de empalme", sel: '.leaflet-control-cascadeButtons button[title="Caja de empalme"]',
      texto: "Agrega una caja de empalme. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta5", grupo: "alta", icono: "inventory_2", nombre: "Caja de servicio", sel: '.leaflet-control-cascadeButtons button[title="Caja de servicio"]',
      texto: "Agrega una caja de servicio. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta6", grupo: "alta", icono: "inventory", nombre: "Pack", sel: '.leaflet-control-cascadeButtons button[title="Pack"]',
      texto: "Agrega un pack. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta7", grupo: "alta", icono: "door_sliding", nombre: "Armario", sel: '.leaflet-control-cascadeButtons button[title="Armario"]',
      texto: "Agrega un armario. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta8", grupo: "alta", icono: "bolt", nombre: "Fuente", sel: '.leaflet-control-cascadeButtons button[title="Fuente"]',
      texto: "Agrega una fuente. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta9", grupo: "alta", icono: "vertical_align_top", nombre: "Poste", sel: '.leaflet-control-cascadeButtons button[title="Poste"]',
      texto: "Agrega un poste. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta10", grupo: "alta", icono: "person_pin", nombre: "Cliente", sel: '.leaflet-control-cascadeButtons button[title="Cliente"]',
      texto: "Agrega un cliente. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta11", grupo: "alta", icono: "apartment", nombre: "Edificio", sel: '.leaflet-control-cascadeButtons button[title="Edificio"]',
      texto: "Agrega un edificio. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta12", grupo: "alta", icono: "sticky_note_2", nombre: "Nota", sel: '.leaflet-control-cascadeButtons button[title="Nota"]',
      texto: "Agrega una nota en el mapa. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    { id: "alta13", grupo: "alta", icono: "library_add", nombre: "Elementos en serie", sel: '.leaflet-control-cascadeButtons button[title="Elementos en serie"]',
      texto: "Agrega varios elementos seguidos, uno tras otro. Requiere haber elegido un proyecto (Meganet/Proyectos)." },
    // ── Trazar red / Exportar y ayuda (#2763: agrupación en seis grupos aprobada por Irving)
    { id: "marcar", grupo: "dibujar", icono: "place", nombre: "Marcar punto", sel: ".leaflet-draw-draw-marker",
      texto: "Pone un marcador en el punto del mapa donde hagas clic." },
    { id: "nap", grupo: "trazar", icono: "add_location_alt", nombre: "Modo: agregar caja de servicio", sel: ".fa-map-marker-alt",
      texto: "Enciende el modo para agregar una caja de servicio: haz clic en el mapa y se acomoda sobre el cable más cercano (hasta 15 m). Vuelve a usarlo para apagarlo." },
    { id: "tipocable", grupo: "trazar", icono: "cable", nombre: "Tipo a dibujar (cable, troncal o drop)", sel: ".fa-ethernet, .fa-network-wired, .fa-home",
      texto: "Cada clic cambia el tipo que se dibujará: cable, troncal o drop (acometida). No dibuja nada por sí mismo." },
    { id: "cable", grupo: "trazar", icono: "route", nombre: "Modo: agregar cable o troncal", sel: ".fa-route",
      texto: "Enciende el modo para trazar un cable o troncal punto por punto sobre el mapa. Esc cancela el trazo en curso." },
    { id: "ducto", grupo: "trazar", icono: "linear_scale", nombre: "Ducto y túnel", sel: ".fa-dungeon",
      texto: "Enciende el modo para dibujar un ducto o un túnel punto por punto (doble clic o Enter para terminar). Al terminar eliges si es ducto o túnel; se guarda como una línea en la capa «Ductos y túneles». Esc cancela el trazo." },
    // #2657: faltaba en el catálogo y por eso la barra nueva (que oculta los botones de siempre) nunca lo mostraba.
    { id: "borrar", grupo: "dibujar", icono: "delete_outline", nombre: "Borrar dibujo", sel: "#mapared-borrar-dibujo",
      texto: "Enciende el modo borrar: haz clic en un elemento dibujado, confirma y se borra. En ductos, túneles, notas y regiones tienes 10 segundos para «Deshacer». También puedes borrar con el clic derecho del elemento, con «Eliminar» de su globo o desde su fila del árbol." },
    { id: "trazar", grupo: "trazar", icono: "link", nombre: "Trazar enlace entre 2 nodos", sel: ".fa-link",
      texto: "Elige dos nodos en el mapa para trazar el enlace entre ellos. Solo aparece con el permiso de trazar." },
    { id: "flujo", grupo: "ayuda", icono: "pause_circle", nombre: "Pausar o reanudar flujo animado", sel: ".fa-pause, .fa-play",
      texto: "Pausa o reanuda la animación del flujo de luz en los cables. Solo aparece si el flujo animado está activo." },
    { id: "limpiar", grupo: "ayuda", icono: "cleaning_services", nombre: "Limpiar búsquedas", sel: ".fa-eraser",
      texto: "Quita del mapa los resultados de las búsquedas." },
    { id: "atajos", grupo: "ayuda", icono: "keyboard", nombre: "Atajos de teclado", sel: ".mapared-ayuda-btn",
      texto: "Muestra la lista de atajos de teclado del mapa (también con la tecla ?)." },
    // #2642: el botón de #2529 (solo existe con el permiso de administrar zonas de cobertura); en la barra sale solo si existe.
    { id: "cobertura", grupo: "moverme", icono: "mdi-map-marker-radius-outline", nombre: "Administrar zonas de cobertura", sel: ".mapared-zonas-cobertura-btn",
      soloSiExiste: true, texto: "Abre la administración de las zonas de cobertura declaradas (solo con el permiso correspondiente)." },
    // ── Zoom
    { id: "acercar", grupo: "zoom", icono: "add", nombre: "Acercar", sel: ".leaflet-control-zoom-in",
      texto: "Acerca el mapa un nivel." },
    { id: "alejar", grupo: "zoom", icono: "remove", nombre: "Alejar", sel: ".leaflet-control-zoom-out",
      texto: "Aleja el mapa un nivel." },
    { id: "ajustar", grupo: "zoom", icono: "my_location", nombre: "Ajustar vista a las capas", sel: ".fa-crosshairs",
      texto: "Centra y acerca el mapa para que se vean todas las capas actuales." },
];

export const MENUS = ["ver", "dibujar", "alta", "trazar", "analizar", "ayuda"];
export const porGrupo = (g) => HERRAMIENTAS.filter((h) => h.grupo === g);
