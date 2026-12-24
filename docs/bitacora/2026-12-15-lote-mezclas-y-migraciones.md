## 2026-12-15 12:32 — Lote de mezclas a dev (ramas del 14-dic) y migraciones de potencia antes/después y conector dual

Órdenes de Irving vía Cowork, solo dev: mezclar a dev las 18 ramas terminadas del 14-dic (15-dic, mañana) y aplicar las
migraciones pendientes (15-dic 12:17). Producción no se tocó. Nada se marcó como completado: los items quedan en
listo-para-ver; los paraguas conservan su estado y solo se registra su merge_commit.

### Entraron a main de dev (una por una, cada una con sus pruebas)

| Item | Merge | Qué es |
|---|---|---|
| #3035 | 06f253a7c | al apagar una ruta encendida ya no se pintan todas las troncales |
| #3036 | 5e32cfe86 | estados de cliente: fuente única de colores, pines y filtros |
| #3038 | e8ebe9c4c | diagnóstico de la banderita naranja de las tarjetas de OLT (bitácora) |
| #3039 | 4f47b9fba | vista Atrás: bandeja de llegada con cable completo y buffers |
| #3040 | 395e608a6 | vista Atrás: conexiones del cable a la bandeja de llegada |
| #3042 | 4214894d7 | puertos: encender y apagar con doble clic (sin puntito) |
| #3044 | 40efbf3ed | uniones sin dato: diagnóstico del PON (bitácora) |
| #3046 | e2ab9f03a | plan de paso a producción, solo documento (nada se ejecuta) |
| #3047 | e76b8117c | tabla «Potencia de la caja» con teórico, técnicos y real |
| #3048 | c75640c1a | color de gota por hilo en cajas de servicio |
| #3051 | 8211808fa | drops caja→cliente con hormigas |
| #3054 | dc303aa9f | letrero del puerto 0 en las tarjetas de OLT |
| #3056 | 011622061 | alta de equipos con forma + pulido de conector |
| #3057 | f164e643b | puerto dual: latiguillo por lado A y B (backend) |
| #3059 | 976709d21 | halo de potencia por caja (endpoint en lote) |
| #3024 + #3025 | 751b2dcaa | tablas de capturas, 2 permisos y botones «Guardar antes / Guardar después» |
| #3062 | 4544e9a3f | conectores dual y colores de la vista Atrás iguales a la placa frontal |

### Arreglos de prueba (el código de las ramas no se cambió)

- #3042: `tests/js/puertosDelegados.test.mjs` no podía cargar el helper nuevo `dobleClicPuerto`, porque la importación
  no lleva extensión y la resuelve webpack. La prueba ahora lo inyecta como `data:`.
- #3057: `PermisosEscrituraTest` contaba 129 rutas de escritura con candado. La ruta nueva `dual/lado` lleva el mismo
  candado, así que ahora son 130.
- #3062: `MapaRedAcercamientoJsTest` esperaba los colores anteriores. Los nuevos son los de la placa frontal
  (`COLOR_CONECTOR`, #639922 / #1E88E5).
- Se apartaron `EnviarFacturaCorreoTest`, `TicketCajaTest` y `PantallasMarketingTest`: las tres fallan igual en main sin
  estas ramas (verificado aparte). Quedan como deuda ajena a este lote.

### No entró

- **#3058** (hilo/buffer de alimentación por caja): reprueba la compuerta de rendimiento del Mapa de red. Con la caché
  fría, `GET /mapa-red/api/layers` pasa de 1 a 5 consultas (meta 1, tolerancia 1.5). La mezcla se deshizo sola.
  - Para que entre: entregar `ruta_fibra` fuera de `layers` (como el halo de #3059) o que Irving acepte subir la meta.
- **#3026**: su rama no tiene commits. No había nada que mezclar.
- **#3037** (aviso de cuota): no se tocó.

### Compuerta de rendimiento (RendimientoApiTest, después de la última mezcla)

- `layers`: 1 consulta, igual a la meta.
- `ruta_encendida 2 cajas`: 33–34 consultas. La variación entre 33 y 34 es ruido ya conocido.
- `ruta_encendida 12 cajas`: 63 consultas.
- `conexion_dual`: 14 consultas con ODF de 4 y de 48 puertos.
- Sin empeoramientos frente a la línea base.

### Migraciones aplicadas en dev

Antes de aplicarlas se respaldaron las tablas `mapared_devices_ports`, `mapared_equipo_puerto_plantillas`, `permissions`,
`role_has_permissions` y `migrations`, en `/home/meganet/respaldos/migraciones-3024-3062-20261215-1219/tablas.sql.gz`.

Cada migración se aplicó, se revirtió y se volvió a aplicar.

1. **`2026_12_14_210000_create_mapared_potencia_capturas_tables`** (#3024)
   - Crea `mapared_potencia_capturas` y `mapared_potencia_captura_lecturas`. Es aditiva.
   - Revertir: `php artisan migrate:rollback --force --path=app/Modules/Addons/MapaRed/migrations/2026_12_14_210000_create_mapared_potencia_capturas_tables.php`.
     Borra las dos tablas y las capturas guardadas.
2. **`2026_12_14_210100_crea_permisos_potencia_caja_mapared`** (#3024)
   - Crea `mapa_red.caja.potencia.actualizar` y `mapa_red.caja.potencia.capturar`, con `firstOrCreate` y
     `givePermissionTo`, solo para super-administrator y DESARROLLADOR (4 ligas). Ningún otro rol cambió.
   - En `route_permission` las rutas siguen pasando también con `mapa_red_view`, porque la regla es «basta una»: nadie
     pierde acceso.
   - Revertir: `php artisan migrate:rollback --force --path=app/Modules/Addons/MapaRed/migrations/2026_12_14_210100_crea_permisos_potencia_caja_mapared.php`
     y luego `php artisan permission:cache-reset`.
3. **`2026_12_14_230000_amplia_conector_tipo_dual_mapared`** (#3062)
   - Ensancha `conector_tipo` y `conector_defecto` de VARCHAR(10) a VARCHAR(16).
   - Su `down()` está vacío a propósito, para no truncar valores «_dual».
   - Revertir: `migrate:rollback --path=…230000…` (solo quita el registro). Después, si no hay valores de más de 10 letras:
     `ALTER TABLE mapared_devices_ports MODIFY conector_tipo VARCHAR(10) NULL` y
     `ALTER TABLE mapared_equipo_puerto_plantillas MODIFY conector_defecto VARCHAR(10) NOT NULL DEFAULT 'sc_apc'`.
     Esta reversa manual se probó en dev y después se volvió a aplicar la migración.

Para revertir el código, hacer `git revert -m 1` del merge correspondiente:
- `751b2dcaa` para #3024/#3025, antes de borrar sus tablas;
- `4544e9a3f` para #3062.

### Revisión en el navegador (80 compilado a las 12:20 sobre 976709d21)

- Halo de potencia: `GET /mapa-red/api/service-box/potencia-halo?ids=…` responde 200 con el estado de la caja.
- La ficha de potencia de la caja muestra las columnas «Teórico · Técnicos · Real».
- En la vista Atrás del ODF, con la llave de la bandeja encendida solo en ese navegador, aparecen «Cable completo» y los
  8 buffers palomeados.
- Los puertos ya no tienen puntito: 790 puertos y 0 `data-punto`.
- 0 errores de consola y ninguna respuesta HTTP 400 o mayor.

### Pregunta de Irving: la banderita con dBm

- En el mapa general los pines de cliente muestran el estado del cliente (naranja, verde o rojo, #3036), no la potencia.
- La potencia por cliente en dBm se ve dentro de la caja de servicio. Pasos: clic en la caja → su ventana → pestaña
  «Charola-1» (vista Banderas, encendida en dev).
- También aparece en la pestaña «Información», en la ficha «Potencia de la caja».
- Hoy no existe ningún item que pinte los dBm sobre el pin del cliente en el mapa. Si se quiere, es un item nuevo.
