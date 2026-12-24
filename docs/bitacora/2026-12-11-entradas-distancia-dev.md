## 2026-12-11 12:21 — Distancia «Calculada» de entradas a caja: aplicado en DEV con tolerancia de 15 m

**Pedido:** Irving, 11-dic, por chat: «aplica en dev, y solo en dev, mapared:entradas-distancia-recalcular con tolerancia
de 15 metros; respaldo antes; solo las 8 entradas de la vista previa». Lo corrió la sesión de integración (persona irving)
en dev (192.168.105.11, base `megaisp`). Producción no se tocó: va en la siguiente versión y empieza en vista previa.

### Vista previa (sin escribir)
De 2,322 entradas, 52 tenían la Calculada en 0.

| Tolerancia | Se llenarían | Ya correctas (en 0 por regla) | No calculables |
|---|---|---|---|
| 0 m (como el botón) | 0 | 1 | 51 (la caja no cae sobre un punto del trazo) |
| 15 m (también 30 y 100 m) | 8 | 41 (la caja está donde empieza el trazo) | 3 (caja a más de 100 m de su cable: dato a revisar, no se corrigió) |

### Aplicado (12:21)
- Respaldo previo de la tabla: `/home/meganet/respaldos/entradas-distancia-dev-20261211-1220/mapared_layers_routes.sql.gz`
  (`gzip -t` ok). Respaldo del comando: `storage/app/mapared/respaldos/distancia-entradas-20261211-122108.json` (copia en la misma carpeta).
- `php artisan mapared:entradas-distancia-recalcular --tolerancia=15 --aplicar` escribió 8 entradas, solo `calculate_distance`
  (546, 549, 569, 572, 679, 680, 763 y 764). Fueron de 0 a entre 79.73 m y 2,729.14 m; `real_distance` no cambió.
- Verificación: con Calculada mayor que 0 pasaron de 2,270 a 2,278. La huella MD5 del resto de las filas es idéntica antes y
  después. Una nueva vista previa da 0 por llenar.

### Deshacer
`php artisan mapared:entradas-distancia-recalcular --deshacer=/var/www/megaisp/storage/app/mapared/respaldos/distancia-entradas-20261211-122108.json`
(o restaurar la tabla del `.sql.gz`).
