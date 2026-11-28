<?php

// N2.1 Talento: el menú lateral muestra la entrada única «Mi espacio» (module.json de Talento, con
// "config_flag") que lleva a la ficha propia del colaborador. Apagado = el menú queda como hoy.
return ['mi_espacio_menu_n21' => (bool) env('UNIFICACION_MI_ESPACIO_MENU_N21', false)];
