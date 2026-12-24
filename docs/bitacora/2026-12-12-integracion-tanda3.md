## 2026-12-12 12:32 — Integración a main de dev tras el reinicio de ttyd de las 12:08 (tercera tanda + fases de #2861)

**Orden:** Irving vía Cowork (12-dic 10:25, reafirmada al retomar): mezclar a dev una rama a la vez, compilar el 80
tras cada tanda, soltar las fases del Historial de potencia (#2873→#2876) una tras otra, terminales solo en Mapa de
red. Nada de producción ni GitHub.

**Qué se encontró al retomar:** la sesión de integración murió a las 12:08 con el reinicio de ttyd. El vigía había
mezclado #2781 (raquetas, `245668405`) a las 12:05, pero sus pruebas se cortaron a medias, y el 80 seguía con el
paquete de las 12:05, que no traía raquetas.

**Qué se hizo:**
- #2781: se repitió la verificación sobre la mezcla ya hecha. Pasaron 350 pruebas PHP de lo tocado, incluido
  RendimientoApiTest, y 267 de node, con salud del 80 en 200/302 y route:list y lint limpios. La prueba MergeRunner
  se corrió aparte, fuera del candado: 3 de 3.
- Tanda 3b (`mezclar2.sh`, una rama a la vez, todas en verde): #2794 (`8d74a2be9`), #2740 (`c9e779e32`),
  #2869 (`018f71d13`), #2870 (`e43f45149`) y #2873 F1 de potencia (`b579d2f12`). El 80 se compiló con
  respaldo del paquete en `/home/meganet/respaldos/80-tanda3b-*`.
- Fases de #2861: Irving había soltado F2, F3 y F4 juntas a las 12:04. F3 (#2875) y F4 (#2876) se retuvieron
  (`excluir_pool_automatico=1`, con nota en su log) para que corran en orden. F2 (#2874) quedó suelta. Un vigía
  nuevo mezcla cada fase al cerrarla, compila el 80 y suelta la siguiente.
- #2877 (terminal de Henry en el 8082): solo diagnóstico y scripts revisables. Ver
  `2026-12-12-item-2877-kit-henry.md` en la rama `docs/item-2877-terminal-henry-kit`.

**Causa de la caída de las 12:08:** a las 12:08:20 se corrió con sudo `deploy/ttyd/aplicar-ttyd-seguro.sh`.
Ese script reinicia ttyd, y sin `KillMode=process` el reinicio mata también los servidores tmux.

## 2026-12-12 14:21 — Por qué las terminales estaban paradas y qué se soltó

A las 14:09 había cero items en progreso. Lo que esperaba en Mapa de red e Inventario:

- **51 en verificación:** solo 18 tenían commits propios. Los otros 33 son paraguas cuya rama no trae nada; esperan
  a sus hijos.
- **Paraguas:** casi todos esperan a hijos en `listo-para-ver`, que para el paraguas cuentan como abiertos hasta que
  Irving los revisa en el 80 (`subItemsAbiertos` solo excluye completado, cancelado y rechazado). No se sueltan:
  soltarlos re-trabajaría encima de sus hijos.
- **Fases de #2861:** F2 (#2874) esperaba a que F1 (#2873) pasara a «completado». El candado `depende_de` de
  `DependenciaGate` solo libera con completado, y F1 está en listo-para-ver. Se quitó `depende_de` de #2874, #2875
  y #2876 (queda en su log); el orden lo lleva la vigía de integración.
- **#2874:** se escaló por «spec contradictorio» (circuito:cabida dice NO CABE y el prompt dice «no descompongas»).
  Se contestó con la opción recomendada: por bloques, con un commit por bloque.
- **#2865:** volvió a Irving por cortes de 1200 s con el tope de 2 reanudaciones gastado. Se re-soltó con el contador en cero.
- **#2685 y #2867:** se aprobaron y quedan retenidos hasta que cierre #2865, porque tocan la misma zona
  (RutaEncendidaService). Soltarlos ahora provocaba colisiones o vueltas vacías.
- **Ramas que chocaban:**
  - #2845 y #2850 van a terminal para rebasarse.
  - #2851 no tenía nada pendiente: su commit ya estaba en main por sus hijos #2853 y #2854.
- **15 ramas limpias:** se mezclan en dos tandas (`mapa-a` y `mapa-b`), una a la vez, con compilación del 80 al
  cierre de cada tanda.
- **Apartados:** los «override_manual» y «fuera_del_pool» de Mapa e Inventario son casi todos verificaciones en el 80,
  [RESPUESTA] o decisiones (incluida la publicación en producción #2000). Se dejan para Irving.

Diagnóstico de solo lectura de la caja de servicio Z1C5 («Lo conectado» no cuadra con la Charola 1):
- «Puertos» suma todos los puertos de la caja (17 + 10 + 10 = 37) y «ocupados» usa la columna vieja `connected`.
- «Empalmes» cuenta también las 9 uniones salida→cliente.
- El cliente 10 (activo) está en la caja y en la salida drop sin salida de splitter.
- Se registró como #2880 para una terminal.
