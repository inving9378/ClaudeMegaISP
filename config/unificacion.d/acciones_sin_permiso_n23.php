<?php

// UNI-T N2.3 Talento: ocultar acciones que la persona no puede ejecutar («Calcular» liquidación sin
// talento.liquidation.manage; sección «Penalizaciones» del portal sin talento.penalties.manage ni equipo).
// Solo UI: las rutas ya validan el permiso. Apagado = se muestran como antes.
return ['acciones_sin_permiso_n23' => (bool) env('UNIFICACION_ACCIONES_SIN_PERMISO_N23', false)];
