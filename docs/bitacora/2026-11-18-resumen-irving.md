# Resumen para Irving — 18-nov (tarde)

## 1. Bases de pruebas por terminal y tope por módulo

- **No puedo hacerlo yo:**
  - no hay sudo (pide contraseña);
  - el root de MariaDB rechaza;
  - el usuario de la app no tiene permiso para crear bases.
- Lo que sí puedo tocar es el `.env`: soy su dueño y estoy en el grupo www-data.
- Script para correr una vez como root: `/var/www/megaisp/deploy/circuito/bases-prueba-por-terminal.sh` (commit `1e10b56cf`).
  - `sudo bash … ` → dry-run: solo muestra el SQL.
  - `sudo bash … --apply` → respalda los permisos actuales en `/var/backups/mysql/`, crea `megaisp_wt1_test`…`megaisp_wt6_test` y `megaisp_wt1_fresh_test`…`megaisp_wt6_fresh_test`, y da permiso solo a esas.
  - `sudo bash … --revertir` → quita esos permisos y borra solo esas 12.
- No toca `megaisp`, `megaisp_test` ni producción.
- Después del `--apply`, la guardia:
  1. ajusta el guard de pruebas (cada wt-N usa su base y rechaza otra);
  2. corre una prueba por base;
  3. ya verificadas las bases, sube `CIRCUITO_PARALELO_MISMO_MODULO` de 3 a 5, respaldando el `.env` y conservando `meganet:www-data 640`.

## 2. Compresión de fotos de evidencia (medido en dev, solo lectura)

- **APK, evidencias de orden:** 46 fotos de prueba.
  - Promedio 643 KB, mediana 680 KB, máximo 1,53 MB.
  - 3060×4080 px, JPEG calidad 70, sin EXIF.
  - La reducción a 1280 px de la app no funciona: usa una opción que Android ya no aplica.
- **Portal web:** 0 fotos en dev, sin medición. El servidor les pone marca de agua a calidad 88 sin reducirlas.
- **Servidor:** las de la APK se guardan tal cual, sin recomprimir. El flujo de campo re-codifica a calidad 88 sin reducir. No hay limpieza programada.
- **Inspección de caja:** 0 en dev. Sube la foto cruda; la de referencia pesa 2,85 MB.
- **Recorridos #1311:** es el único canal bien hecho. Lee el EXIF y reduce a 1600 px con calidad 80: −83 %.
- **Espacio en dev:** unos 32 MB, solo de pruebas.
- **Crecimiento por mes:** no se puede medir desde dev. Fórmula: ≈ 2,8 MB por orden → ≈ 2,8 GB/mes por cada 1.000 órdenes.
- **Ahorro estimado:**
  - 1600 px, JPEG 80: 165 KB por foto (−74 %) → ≈ 0,73 GB/mes por cada 1.000 órdenes.
  - 1600 px, WebP 80: 79 KB por foto (−88 %).
  - Datos del técnico: −270 MB/mes con 6 órdenes al día.
- **Afecta a la IA de visión:** manda la foto completa. A 1600 px son ≈ 46 % menos tokens. La foto cruda de inspección puede pasar el límite de 5 MB y fallar.
- **Afecta a la revisión de ubicación (#1708):**
  - la app ya pierde el EXIF al capturar;
  - el GPS sí se guarda en campos;
  - la hora guardada es la de llegada al servidor, no la de la foto.
- **Items propuestos, sin crear:**
  1. App: reducir antes de la marca de agua.
  2. App: mandar la hora de captura.
  3. Inspección de caja: la misma reducción.
  4. Portal web: pedir más resolución y escalar a 1600 px.
  5. Servidor: un servicio común tomado de recorridos, solo para fotos nuevas.
  6. IA: mandar una copia de 1600 px.
  7. Retención: la decide Irving.
  8. Corregir R0 §1.1.
  9. Fotos de Mapa de red y de la app vieja: pasarlas a disco privado.

## 3. Items en verificación (28 revisados en solo lectura)

- **Mezclados por la guardia:** ninguno. Ninguno es nivel A, la regla de fase 1.
- **Arreglos de papeleo:**
  - #1449: ya estaba en main; se selló `merge_commit` y se cerró.
  - #1224: se sacó del pool, porque es una migración DROP.
- **Listos para que Irving mezcle (15):** #1198, #1345, #1416, #1424, #1492, #1605, #1606, #1611, #1619, #1658, #1681, #1682, #1683, #1684, #1685.
  - #1682 urge: evita borrar ONUs ante una respuesta parcial.
  - #1345 y #1424 chocan en `config/billing.php`.
  - #1606: antes hay que juntar su bitácora sin trackear.
  - Varios se verificaron solo con `php -l`.
- **Fallaron la verificación:** 0.
- **Con problema:**
  - #1609: conflicto con main y duplica `olt_id` de #1608.
  - #1157, #1224 y #1612: decisión de Irving.
  - #965 y #1156: entregas parciales.
  - #972: falta el recorrido por perfil.
  - #1594: descartado, se cancela en la Torre.
- **Ya en main:** #971 (duplicado de #1056), #988, #1413, #1449 y #1486.
- **No estaban terminados:** #1710 (R1) y #1703 (S8) siguen en la cola del pool.

## 4. Mezcla automática

- **B y C:** en pausa desde el 12-nov a las 21:14, por Irving en sesión (`circuito:automerge-bc pausar`, clave `circuito_automerge_bc_pausado`). Motivo: el incidente de la Fase E6, hasta #1390 y #1231.
- **Nivel A:** encendido (`CIRCUITO_JARVIS_AUTOMERGE=true`), pero sus filtros no excluyen migraciones aditivas, permisos ni seguridad.
- **La fase 1 aún no está construida.** La construye #1724 (en la cola del pool): candados, registro por mezcla visible en la Torre e interruptor en la Torre y por comando. La fase 2 queda construida pero apagada.
- Mientras tanto, la guardia aplica la regla a mano.
- **#1394:** son 22 mezclas del 9 al 12-nov sin aprobación registrada, cuando el auto-merge de B todavía estaba activo. Ocho las revisa Irving: permisos, dinero, datos reales y documentación de infraestructura. Desde #1724, cada mezcla registra quién la aprobó.
