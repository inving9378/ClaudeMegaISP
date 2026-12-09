## 2026-12-05 17:19 — Cierre con evidencia de lo que estaba en main sin cerrar (Mapa de red e Inventario)

Orden de Irving vía Claude (Cowork): verificar en el 80 y cerrar con evidencia 2302, 2328, 2379, 2382, 2390, 2407, 2415, 2424 y 2449.
Un padre con hijos abiertos no se completa: el mecanismo de paraguas lo regresa a espera. Por eso se cerraron primero los hijos ya
verificados (2406, 2451 y 2399). #2326 se cerró solo al cerrar su hijo #2328.

| Item | Estado | merge_commit | Evidencia |
|---|---|---|---|
| 2302 | completado | 7536b4a8d (+8a13f1c34) | Información de la caja como formulario: 18 campos más Guardar, en el 80 |
| 2328 | completado | sin merge | `CajaEmpalmesApiTest --filter=derivacion`: 2 verdes |
| 2390 | completado | 1e6c95b71 | Simulación: 138 elegibles, «Nada escrito»; 7 pruebas verdes |
| 2399 (hijo de 2390) | completado | 291855f95 | `--poner-en-caja` en simulación; mismas 7 pruebas |
| 2407 | completado | c4075d0fd | Causa raíz del blanco hallada y corregida; ver `2026-12-05-item-2407.md` |
| 2415 | completado | 8654a7d1a | Prueba de nodo en main; Invertir y Deshacer sin blanco en el 80 |
| 2406 (hijo de 2368) | completado | 474acddb1 | Editar splitter y Guardar sin blanco en el 80 |
| 2368 | completado | c4075d0fd | El fallo original de Irving, corregido |
| 2449 | completado | d5d39f574 | Merma por técnico en el 80: 10 columnas, 1,744 filas |
| 2451 (hijo de 2449) | completado | 091c9c6bd | Filtros por nombre (verificado a las 12:58) |
| 2379 | **listo-para-ver** | — | Ver abajo |
| 2382 | **abierto** | — | Ver abajo |
| 2424 | **abierto** | bddcce323 | Ver abajo |

- **2379.** El código está en main desde el 4-dic (#2312, 44d4998e0), compilado en el 80 y con su prueba JS verde (9/9). El clic automático no
  encendió una ruta, así que falta que Irving lo vea en pantalla.
- **2382.** Las 6 ramas (2324, 2318, 2331, 2337, 2333, 2338) ya están completas en main. Su hijo #2395 («poner la vista previa en el 8081»)
  tiene freno y no se toca, y el 8081 ya no se usa. Recomendación para Irving: cancelar #2395; así 2382 cierra solo.
- **2424.** El diagnóstico está en main. Su [RESPUESTA] #2425 (alcance del drop y consumo de fibra) espera la decisión de Irving; 2424 cierra
  cuando esa se resuelva.
- **2460** se cerró aparte (94eb18780); ver `2026-12-05-item-2460.md`.
