<?php

// UNI-T N2.2 (#1912) Talento: quien entra a su ficha propia sin tener ficha de colaborador (cuentas
// Mostrador / vendedores sin colaborador) ve un mensaje claro en vez de un 403. NO crea la ficha.
// Las pestañas de la ficha propia ya salen de Actor::sections(). Apagado = el 403 de siempre.
return ['ficha_propia_sin_ficha_n22' => (bool) env('UNIFICACION_FICHA_PROPIA_SIN_FICHA_N22', false)];
