# Nomenclatura automática — checklist de publicación

Lo ejecuta Irving en producción (#2000), cuando decida crear la versión. Sustituye al de la bitácora de #1937.
Base: ensayo del 27-nov-2026 sobre una copia anonimizada de dev (`docs/bitacora/2026-11-27-item-2185.md`).
**Los conteos de abajo son de dev.** El ensayo sobre un respaldo fresco de producción sigue pendiente.

## Antes
- [ ] Decidido el ensayo con respaldo fresco de producción (recomendado antes de publicar).
- [ ] Capturas de Mapa de red y ficha de cliente en claro y oscuro (esperan #2188).
- [ ] Bitácora en `docs/bitacora/` **antes** de cada escritura manual: comando, base, respaldo y quién la corre.
- [ ] Respaldo de la base con `mysqldump` y `gzip -t`; anotar la ruta.
- [ ] `php artisan migrate:status` en producción: anotar las pendientes.

## Publicar
- [ ] Publicar por el flujo normal (`remote:deploy`). Migraciones de nomenclatura, aditivas y con `down()`:
      `2026_11_20_180000_add_mapared_layer_id_to_nomenclatures`,
      `2026_11_20_190000_add_indice_caja_cliente_to_nomenclatures`,
      `2026_11_20_190000_crea_permiso_confirmar_paso_red_mapared`.
      La versión puede traer otras (en el ensayo, además, tres `2026_11_27_*` de Mapa de red).
- [ ] `php artisan permission:cache-reset`, `view:clear`, `config:clear`, `route:clear`, `queue:restart`.

## Datos (en este orden)
1. [ ] `php artisan mapared:conciliar-nomenclatura` (solo lectura); guardar el «antes».
2. [ ] `php artisan mapared:reclasificar-proyectos-a-red` (simulación). Revisar pendientes y ambiguas.
3. [ ] `… --aplicar`. Anotar la tabla `mapared_layers_respaldo_<fecha_hora>`.
       No repetir `--aplicar` dentro del mismo minuto: la tabla de respaldo ya existe y no escribe.
4. [ ] Repetir la simulación: debe mover 0. Repetir la conciliación.
5. [ ] `php artisan mapared:ligar-nomenclatura-cajas` y con `--distrito-por-carpeta` (simulaciones).
       **Siempre después de reclasificar** (antes, casi ninguna fila es ligable).
6. [ ] Decidir la opción de distrito. Salvedad (#2075): para el distrito 2 no hay dato independiente de la carpeta.
7. [ ] `… [--distrito-por-carpeta] --aplicar`. Anotar la tabla `nomenclatures_respaldo_ligas_<fecha_hora>`.

Referencia en dev: pasan a Red 1754 cajas; 199 quedan por pendiente; 156 ambiguas por clave repetida; con distrito por
carpeta se ligan 10896 filas en 681 cajas (sin él, 768 en 48). Tiempos de segundos.

## Verificar
- [ ] Mapa de red, buscador de nomenclatura al crear servicio y enlace a la caja en la ficha.

## Reversa (orden inverso)
1. `php artisan mapared:ligar-nomenclatura-cajas --revertir=<tabla de respaldo de la liga>`
2. `php artisan mapared:reclasificar-proyectos-a-red --revertir=<tabla de respaldo de cajas>`
3. Código: volver al tag anterior. Esquema: `down()` de las migraciones nuevas (el de la columna borra las ligas).
4. Último recurso: restaurar el respaldo del inicio.
