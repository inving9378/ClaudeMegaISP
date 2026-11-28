## 2026-10-30 11:45 — Circuito: el tope de terminales vuelve de 3 a 6

**Síntoma.** El circuito trabajaba con 3 terminales en vez de 6.

**Causa.** `settings.circuito_paralelismo` valía `3` desde el **2026-10-27 16:08:14**. Ningún código
de la app escribe esa clave (`RoadmapCircuitoService::setParalelismo()` no tiene llamadores; la Torre
solo la lee), así que se escribió a mano. Lo hizo una sesión de Claude del 27-oct
(`21cf4f9d`) al cumplir una instrucción de «arrancar solo items de código nivel A o B, **máximo 3 en
paralelo**». El límite era para esa tanda, pero se aplicó al tope de todo el circuito y nadie lo
regresó. Solo constaba en el reporte de esa sesión («Paralelismo del circuito 6 → 3. Para volver:
`setParalelismo(6)`»), no en `docs/bitacora/`, y por eso no se encontraba.

**Acción (DEV, configuración en tiempo de ejecución, sin tocar producción).** A pedido en sesión:
`app(RoadmapCircuitoService::class)->setParalelismo(6)`. Registro: `settings.updated_at =
2026-10-30 11:45:18`. Para revertir: `setParalelismo(3)` (o el N que se quiera).

**Verificado.**
- `getParalelismo()`: antes `3`, después `6`.
- `php artisan circuito:scheduler --dry -v`: slots libres `1,3,4,5,6` (wt-2 ocupada); planea `#999`
  (Clientes) → `wt-1`.

**Contexto: subirlo a 6 no genera trabajo por sí solo.** Minutos antes del cambio, con 3 slots y solo
wt-2 trabajando, el despacho daba 0 vueltas: 58 candidatos, todos frenados por
`dependencia_sin_cerrar`×36, `no_despachable`×13 (`requiere_irving` / nivel C),
`bloqueado_por_dependencia`×7 y `tope_modulo`×2 (Clientes, `paralelo_mismo_modulo=2`). La mayoría es
la cadena UNI-T (#884–#936), que nace en items con `excluir_pool_automatico=1`: #865, #876, #880,
#883 y #892. También están frenados la épica CRM (#554) y #703. Las terminales extra se llenarán
conforme esas cadenas se destraben.

**Regla para la próxima vez.** Si una tarea pide «máximo N en paralelo», limitar esa tarea, no el
tope global. Y si se cambia `circuito_paralelismo` (desde la Torre o con `setParalelismo(N)`),
anotarlo aquí con el valor anterior y cómo regresarlo.
