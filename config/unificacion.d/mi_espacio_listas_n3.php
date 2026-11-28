<?php

// UNI-T N3 (#930/#2190): listas propias «Mis tareas» y «Mis tickets» de Mi espacio. Apagado: los endpoints responden 404.
return ['mi_espacio_listas_n3' => (bool) env('UNIFICACION_MI_ESPACIO_LISTAS_N3', false)];
