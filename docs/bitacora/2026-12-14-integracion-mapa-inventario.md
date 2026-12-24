# Integración a main de dev — Mapa de red e Inventario (14-dic)

## 2026-12-14 11:44 — Tanda de lo listo con pruebas pasadas

Orden de Irving vía Claude Cowork (OK en el chat a las 11:08): mezclar de uno en uno lo listo de Mapa de red e Inventario, sin migraciones sin rollback, y compilar el 80. Solo dev.

**#2778 (F1a de la Bandeja de llegada):** ya estaba en main desde el 9-dic (d1d906542) y en listo-para-ver. Su rama no trae nada nuevo. BandejaLlegadaF1aTest pasa en main.

**Mezclados (pruebas por nombre de lo tocado + salud del 80 en cada uno):**

| Item | Commit en main | Qué |
|---|---|---|
| #2911 | 16bf1ccbf | Bitácora del diagnóstico de lentitud de las pruebas |
| #2927 | 8c81a8fc1 | Bitácora de la corrida de Compras |
| #2957 | 57e0bc8d3 | Por reabastecer sin consultas por fila; PorReabastecerConsultasTest 4/4 |
| #2972 | c596a368d | ElementSidePanel sin overflow-x |
| #2970 | 7faa1ad4e | Ancho uniforme del rack |
| #2991 | e3e4a303e | Rack paso 1 (hijo de #2984, que Irving aprobó en el admin) |
| #2971 | 289b40f26 | Reacomodo en cascada en el rack (backend) |
| #2973 | bcd8ba70f | Botones para subir o bajar un equipo una U |

En cada mezcla de Vue pasaron 213 pruebas PHP del Mapa de red y 293 de JS.

**#2971 entró por otra vía.** La mezcla corrió 14 fallas y se deshizo. Pero la rama de otra sesión (feat/aviso-pin-jefe-planta-externa, mezclada en f8a56b416) se creó desde main mientras la mezcla estaba en curso, y la trajo.
- Se verificó en main: las 14 fallas ya estaban sin la rama, y MoverEquipoRackTest, CascadaRackTest y RendimientoApiTest pasan.
- Por eso se deja. Las fallas viejas quedan registradas en #2995.

**#2973 se rehízo sobre main.** El dibujo de todas las U ya lo trajo #2979. En el choque se conserva el bloque de #2979 y de la rama solo entran los botones ▲/▼ con `moverUnaU`.

**Prueba corregida:** `DerivacionCajaTest` esperaba los campos del cliente de antes de #2320/#2641, que agregaron `plan` a propósito. Ahora lo espera (f967b6061).

**#2880:** su arreglo entró con la mezcla de #2910 (19484c843). La corrida aparte de RendimientoApiTest pasó 13/13 y ResumenCajaConectadoTest también pasa.

**#2951 y #2952:** su contenido ya estaba igual en main por #2947 (4b7023dbf).

**No se mezclan:**
- #2935: otra versión del arreglo de Costos que ya entró con #2958; choca.
- #2949: pruebas que ya entraron con #2947; choca.
- Hijos de #2975 (#2978, #2980, #2982, #2983): #2975 lo aprobó el autopilot, no Irving. Esperan su decisión.
- #2781 y #2529 (nivel C): esperan el OK de Irving.

**Pruebas que ya fallaban en main (no se tocaron, #2995, nivel C):**
- EnviarFacturaCorreoTest y TicketCajaTest (Facturación).
- PantallasMarketingTest (Marketing).

Parece que a la base de pruebas le faltan la empresa y las empresas de Marketing.

**80:** compilado a las 11:44 sobre dc09e4bd1 (rc=0, 0 imports faltantes, 0 errores). login 200, mapa-red 302, sin errores nuevos en el log. Respaldo en `/home/meganet/respaldos/80-14dic-20261214-1133`.

**Choque en el checkout compartido (11:32):** el `git add` de otra sesión escribió el índice durante la mezcla de #2973 y dejó preparada la versión vieja de SiteConfiguration.vue. Se regresó ese archivo del índice a HEAD (`git restore --staged`). El siguiente commit de esa sesión solo llevó su bitácora y main quedó bien.
