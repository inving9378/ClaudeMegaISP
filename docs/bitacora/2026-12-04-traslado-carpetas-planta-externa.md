## 2026-12-04 10:56 — Pasar las carpetas del jefe de planta externa de dev a producción

**Pedido:** David: «verifica que los técnicos puedan ver los pines y órdenes que hace el jefe de planta externa y les
notifique», y luego «haz el import para que vaya en la V1.117».

**Lo que se encontró (dev, solo lectura):**
- La lógica funciona. Los técnicos del área ven en el mapa todas las órdenes de planta externa (desde el 2-dic). La
  app les avisa «Tienes N órdenes nuevas» por las que tienen asignadas: revisa `/talento/api/avisos` cada ~15 min y
  muestra el aviso con Notifee.
- El aviso instantáneo por Firebase nunca se configuró: `sendPushToUser` es un esqueleto con la API vieja
  `fcm/send`, sin `google-services.json` ni llave. No se usa.
- **El problema:** el teléfono del jefe apunta a dev desde el 23-nov y los técnicos trabajan en producción. Sus
  carpetas, pines y órdenes solo existen en dev, y ningún técnico abrió nunca la app contra dev.
- En dev hay 4 carpetas vivas. Una se llama «OT DE PRUEBA» (pruebas suyas) y queda fuera. Las otras 3 tienen:
  - 49 pines y 3 rutas;
  - 78 puntos de camino grabado;
  - 48 órdenes, la mayoría pendientes, asignadas a dos técnicos del área y al propio jefe.

**Qué se hizo** (rama `feat/traslado-carpetas-planta-externa`):
- `TrasladoCarpetasService` y dos comandos.
- `php artisan talento:carpetas-exportar <login> [--carpeta=N ...] [--salida=]`:
  - solo lee y arma un .zip en `storage/app/traslados`;
  - el .zip lleva carpetas, pines con fotos, rutas, camino grabado y las órdenes que salieron de ellas, con sus
    asignados, participantes, avisos web, lista de material, datos de plantilla, evidencias con sus fotos, tiempos,
    alertas y eventos;
  - lleva fotos y nombres de usuario: **nunca al repositorio ni a una página pública**.
- `php artisan talento:carpetas-importar <zip> [--aplicar] [--ensayo]`:
  - por defecto **solo simula**: hace todo en una transacción, la deshace y dice qué crearía y quién recibe el aviso;
  - las personas se buscan por `login_user` y los catálogos por nombre (tipo de orden, categoría del pin,
    evidencia, plantilla, proyecto, material);
  - se detiene sin escribir si falta una persona o un catálogo obligatorio, o si las carpetas ya están;
  - lo opcional que falte (material, proyecto) queda vacío con aviso;
  - las fotos van a la ruta con los ids nuevos (`talento/recorridos/{carpeta}/fotos`, `talento/media/t_{orden}`);
  - `--ensayo` simula sin revisar si ya están, para ensayar en dev con los datos reales.
- Candado: toda columna con forma de id (`_id`, `_by`, `_por`, `_to`) tiene que estar declarada. Una sin
  declarar, o una «no traducible» con valor (caja, cliente, ticket…), detiene la exportación.
- Pruebas: `TrasladoCarpetasTest` (3):
  - exporta, borra e importa: todo vuelve con ids nuevos y enlazado, y no se repite;
  - si falta una persona o una categoría, no escribe nada; el material faltante solo avisa;
  - un id no traducible detiene la exportación.

---

### PREVIA de la escritura en producción (regla permanente: se llena ANTES de correr)

- **Qué:** `talento:carpetas-importar` con el .zip del jefe de planta externa: 3 carpetas, 49 pines, 48 órdenes y
  lo que cuelga de ellas (conteo del ensayo de abajo). Solo agrega filas nuevas; no cambia ni borra nada que ya exista.
- **Contra qué base:** `meganet_prod_claude` (producción, `/var/www/ClaudeMegaISP`, .108). Requiere la V1.118
  aplicada (la V1.117 trae los comandos; la V1.118, los dos tipos de orden que faltaban).
- **Orden:**
  1. El jefe deja de trabajar en dev.
  2. Exportar en dev, como www-data (las fotos son suyas):
     `sudo -u www-data php /var/www/megaisp/artisan talento:carpetas-exportar <login del jefe> --carpeta=11 --carpeta=12 --carpeta=13`
  3. Copiar el .zip a producción, a `/var/www/ClaudeMegaISP/storage/app/traslados/` (dueño www-data). Es privado:
     nunca a `public/`.
  4. Simular en producción, como www-data: `php artisan talento:carpetas-importar <zip>`.
  5. Revisar la tabla «Quién las ve».
  6. Respaldo: `php artisan backup_db:process` (queda en `/var/backups/mysql`).
  7. Con el OK de Irving: `… talento:carpetas-importar <zip> --aplicar`.
  8. El jefe toca la barra roja de la app 1.56 y cambia a producción.
- **Respaldo tomado antes:** _(llenar: archivo de `/var/backups/mysql` y hora)_
- **Quién lo corre y OK de Irving:** _(llenar antes de --aplicar)_
- **Cómo deshacerlo:** las filas nuevas salen en la salida del comando (ids de las carpetas). Si hiciera falta, se
  restaura el respaldo o se borran esas carpetas y sus órdenes.

---

## 2026-12-04 13:53 — Ensayo con los datos reales de dev

- Exportación como www-data en `/var/www/megaisp` (carpetas 11, 12 y 13): .zip de 2 MB, 8 fotos de evidencia.
- `talento:carpetas-importar <zip> --ensayo` en dev, que deshace todo al final. Crearía:

  | Qué | Filas |
  |---|---|
  | Carpetas | 3 |
  | Puntos de camino grabado | 78 |
  | Órdenes (`tasks`) | 48 |
  | Asignados, participantes y avisos web | 73 cada uno |
  | Pines | 49 |
  | Fotos de pin | 0 |
  | Enlaces pin → orden | 47 |
  | Rutas dibujadas | 3 |
  | Lista de material y datos de plantilla | 48 cada uno |
  | Evidencias (con su foto) | 8 |
  | Tiempos | 5 |
  | Alertas de evidencia y sus eventos | 6 cada uno |

- **Pines sin foto:** los 49 se hicieron antes de que la foto fuera obligatoria. En dev no tienen foto, así que
  llegan sin foto; no es una falla de la exportación.
- Un aviso: hay dos materiales con el mismo nombre (una abrazadera de tensión). En esa lista el renglón queda sin
  material ligado y conserva su cantidad. En producción el aviso puede salir distinto: ahí se resuelve contra su
  propio catálogo.
- «Quién las ve» en dev: los dos técnicos asignados y el jefe están activos y en el área, y tienen la app con
  órdenes y mapa. En producción la tabla se calcula con las cuentas de producción.

---

## 2026-12-05 13:37 — En producción faltaban dos tipos de orden

- La simulación en producción se detuvo sin escribir nada. No existen los tipos de orden «Habilitar caja» y
  «Montaje de fibra óptica». No se tomó respaldo ni se corrió `--aplicar`.
- En dev esos tipos se dieron de alta a mano el 10-nov (#1200) y nunca llegaron a producción. El tercer tipo que
  usan las carpetas, «Mantenimiento preventivo y correctivo», llegó por migración y sí existe allá. Del zip, 5
  órdenes son «Habilitar caja», 1 es «Montaje de fibra óptica» y 42 son de mantenimiento.
- Decisión de David: crearlos con una migración en la V1.118, no a mano en producción.
  `2026_12_05_090000_crea_tipos_habilitar_caja_y_montaje_de_fibra`:
  - copia de dev el tipo, la plantilla (13 y 14 campos, 7 y 13 renglones de material) y las fotos obligatorias
    («Foto antes» y «Foto después»);
  - resuelve por nombre el área, el proyecto (sin importar espacios), las evidencias y el material. Un material
    repetido queda sin artículo: es la abrazadera de tensión, que está dos veces con el mismo nombre;
  - solo crea lo que falta, y si el tipo ya existe no lo toca. En dev no hace nada. `down()` no borra.
  - Se comparó contra dev campo por campo: idéntico.
  - `TiposPlantaExternaAProdTest` (2): crea los dos como en dev, no repite, y no toca un tipo que ya existe.
- **El zip que se copió a producción es el del ensayo (13:21 del 4-dic) y quedó viejo.** Después de esa hora el
  jefe agregó en dev 1 pin y cerró una orden con 7 evidencias. Antes de simular otra vez hay que exportar de nuevo
  como www-data y reemplazar el de producción.

