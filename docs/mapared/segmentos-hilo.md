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
