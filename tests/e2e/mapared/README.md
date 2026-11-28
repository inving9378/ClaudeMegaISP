# Pruebas de navegador del Mapa de red (#1669)

`disposiciones.e2e.mjs` abre la configuración de un site de dev, inyecta **en memoria** equipos genéricos con cada
disposición (1 fila izq/der, 2 filas impares/pares/por filas, switch con SFP, ODF 12×8 con buffer y encabezado de
colores) y mide con `getBoundingClientRect` a 100, 75 y 50 % de zoom: puerto 1 donde dice la regla, sin puertos
encimados ni fuera del equipo, y encabezado de fibras alineado con sus columnas.

**Es de solo lectura.** Los equipos solo existen en la respuesta de `POST /mapa-red/api/layers/configuration/{id}`
(una lectura); toda otra petición que no sea GET a `/mapa-red/api/**` se aborta y se lista al final. Crea un usuario
temporal (`e2e_mapared_*`) al inicio y lo borra al terminar; nunca toca contraseñas reales.

## Correr (solo dev)

```bash
# desde la raíz del repo; el puerto 8081 es la vista previa, el 80 también sirve
BASE=http://127.0.0.1:8081 node tests/e2e/mapared/disposiciones.e2e.mjs
# opcional: SITE_ID=<id de site> y SALIDA=/tmp/resultados.json
# cargar el site tarda ~2 min; si tarda, en segundo plano:
nohup env BASE=http://127.0.0.1:8081 node tests/e2e/mapared/disposiciones.e2e.mjs > /tmp/e2e-mapared.txt 2>&1 &
```

Sale con 0 si todo está ok, 1 si algo falla (con la medida en px) y 2 si el script mismo falló.

## Qué es falla y qué es por diseño (#1689)

- **Equipo recortado:** si un equipo no cabe con el puerto mínimo, la app no lo encoge: recorta y pone el icono ámbar
  `.mr-placa-equipo__avisoU` en la cabecera. La prueba lo acepta (y lo anota) con aviso; solo falla el recorte **sin** aviso.
- **Marca «1º»:** solo router/switch con disposición (y panel con el puerto 1 a la derecha). El ODF en modo buffer no la
  lleva: la prueba exige su ausencia y ubica el puerto 1 como el primero del equipo.
- **Encabezado de fibras:** se compara el centro de cada `.mr-fibra` con el de los puertos de la primera fila visual
  (antes se agrupaban por `Math.round(x)`, lo que partía columnas y daba un desfase falso).
- **Líneas:** un puerto recortado (fuera del cuerpo del equipo, con aviso) se anota y no falla; un puerto sin caja (cara del ODF que no se dibuja) se anota como «cara no dibujada» y no cuenta como
  defecto de anclaje; un puerto dibujado cuyo extremo queda a más de 2 px sí falla.

## Caja de servicio (#1704)

`caja-servicio.e2e.mjs`: abre una caja con la fixture ficticia `tests/Unit/js/cajaServicio.fixture.json` puesta en memoria
(estado del componente del mapa), verifica el orden de pestañas (Diagrama predeterminada), título, chip de potencia y un plano SVG
por charola, a 1400 y 390 px. Solo lectura (aborta todo lo que no sea GET) y con usuario temporal.
`BASE=http://127.0.0.1:8081 node tests/e2e/mapared/caja-servicio.e2e.mjs`
