## 2026-11-29 14:19 — Mezcla a main de dev de lo que Irving aprobó en el 8081 (mapa de red)

Orden de Irving vía Cowork (29-nov 14:00), con su visto bueno visual a lo montado en el 8081 (`preview/mapa-28nov`).
Solo dev. Una rama a la vez; cada una revisada contra main (sin conflicto, sin migraciones) y con sus pruebas por nombre.

| Item | Merge | Pruebas por archivo |
|---|---|---|
| #2305 pestaña Información de las cajas como formulario del site | 7536b4a8d | MapaRedCajaFormularioJsTest 3/3 |
| #2301 recordar la última pestaña de «Configurar site» | 62b8f8735 | SitePestanaPreferenciaTest 2/2 |
| #2311 rutas encendidas (1/2): insignia y «Apagar todas» | 4cb78c4e4 | MapaRedBarraSiteJsTest 5/5 |
| #2313 desplazar la vista al soltar el splitter | d649a8d88 | sin pruebas propias |
| #2290 icono SVG del splitter | 3b767f9e3 | sin pruebas propias |
| #2263 tipo de conector en la ruta encendida | e05cdb0d6 | MapaRedPlacaRackJsTest 21/21, MapaRedTrazoSiteJsTest 5/5 |
| #2320 clientes del splitter en Banderas | 9c7307f1e | DerivacionCajaTest 7/7, MapaRedBanderasCajaJsTest 10/10 |
| #2312 rutas encendidas (2/2): NAPs y Mufas | 1eec982ab | MapaRedCajasDeRutasJsTest 1/1 |

- El 80 se compiló una sola vez por deploy/circuito/npm-build.sh (modo producción), 14:04 a 14:16, rc 0: carga al arrancar
  3.22, steal 11 %, carga máxima 6.50. Sirve el icono nuevo, el formulario de las cajas y los dB por puerto.
- Compuerta de Mapa de Red, RendimientoApiTest 7/7 (2,428 aserciones), sin cambio contra la línea base: projects 3 consultas
  / 5,023.5 KB; configuracion_site 14 / 124.2 KB; ligero 14 / 124.4 KB; trazo varios saltos 27; estructura_site 11 / 8.4 KB.
- Sin mezclar (siguen en el 8081 para el visto bueno de Irving): #2324, #2318, #2331, #2332, #2333, #2334, #2338. #2337 no
  está en el 8081: choca con #2324 en connections-request.js; lo resuelve #2350 (aprobado, en pausa por la cuota semanal).
