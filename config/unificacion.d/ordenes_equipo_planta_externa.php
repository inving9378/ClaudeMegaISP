<?php

// 8-dic-2026 (decisión de David): «Varias personas» en las órdenes de PLANTA EXTERNA, aunque las órdenes en equipo
// generales (ordenes_equipo + participantes_d8) sigan apagadas. El encargado manda a una persona, a dos o a una
// cuadrilla con su líder. No cambia el pago: esas órdenes valen 0 puntos y no se cobran (LiquidationService no las
// cuenta). Cuenta para las mediciones de cada integrante (tiempos, eficiencia y calidad). Apagado = una sola persona
// por orden de planta externa, como antes.
return ['ordenes_equipo_planta_externa' => (bool) env('UNIFICACION_ORDENES_EQUIPO_PLANTA_EXTERNA', true)];
