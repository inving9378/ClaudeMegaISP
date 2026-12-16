# Ruta de luz: segmentos de un hilo (#2051)

Un hilo (`mapared_fibers`) no es un solo nodo: se parte en **segmentos** en cada caja donde está cortado
(`mapared_fibers_cut`). Código: `Support/SegmentosHilo.php`, usado por `RutaLuzService`.

```
 inicio del trazo                                                    fin del trazo
    o───── segmento 0 ─────┤├───── segmento 1 ─────┤├──── segmento 2 ────o
                     corte A: E1 | E2          corte B: E1 | E2

 PON ─ ODF ═ hilo A, seg. 0 ═┤corte├─ empalme ─ hilo B, seg. 0 ═ splitter ─┬─ cliente
                              E2 ═ hilo A, seg. 1 (otra luz)               └─ cliente
```

## Reglas
1. En una caja con corte, la entrada de número menor es el lado hacia el inicio del trazo; la mayor, hacia el fin.
2. La luz entra a un segmento por una unión y solo sale por las uniones del **otro extremo** de ese segmento:
   no regresa por donde entró y no cruza el corte. El mapa dibuja el segmento, no el cable entero.
3. Sin corte, el hilo pasa de largo: no se derrama a las uniones de una caja intermedia.
4. Un splitter sí ramifica.
5. Con datos incompletos no se adivina: el nodo queda `sin_dato` con `motivo`, la rama se corta y la ruta
   encendida lo devuelve en `avisos`. Motivos: unión sin corte registrado (el cable tiene dos o más entradas en la
   caja), entrada desconocida, orden de cortes sin dato y unión a medio segmento en una caja sin corte.
6. Un cable sin ninguna entrada registrada y sin cortes se trata como un solo segmento (no hay con qué partirlo).

La misma regla aplica al subir (`ponsDesdePuerto`, `ponsDesdeHilos`, `haciaCaja`).

## Diagnóstico de uniones sin dato (#2056)
`php artisan mapared:uniones-sin-dato [--csv=ruta] [--caja=id]` (solo lectura): causa y regla de completado por caja.
Las reglas R1–R3 solo se simulan en memoria; cifras y propuesta en `docs/bitacora/2026-11-26-item-2056.md`.

`php artisan mapared:completar-cortes-r3` (#2089) simula la regla R3; con `--aplicar --ids=` la escribe (solo dev) y con
`--revertir=` borra exactamente esos ids. R2 espera la validación en campo (#2098).
