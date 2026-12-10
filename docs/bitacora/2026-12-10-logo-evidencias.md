## 2026-12-10 06:48 — Fotos de evidencia sin logo: el servidor se lo pone siempre

**Qué se veía:** en producción salían fotos de evidencia sin el logo de Meganet arriba a la izquierda.

**Por qué:** el logo lo pone la app, en cámara y galería, desde la 1.50 (30-nov). El servidor solo se lo ponía a las fotos
del portal web y a las de inspección de cajas; a las de la app no, porque daba por hecho que ya lo traían. La
actualización de la app no es obligatoria: la 1.57 está registrada como opcional y la app no lee ese dato. Un teléfono
con una versión anterior a la 1.50 sube fotos sin logo. El servidor no guarda con qué versión se subió cada foto, así que
desde dev no se puede saber qué teléfonos son.

**Qué se cambió:** `OrdenTrabajoUnifiedService::subirEvidencia` llama a `FotoComunService::procesar` con `logo: true`
siempre. En las fotos de la app 1.50+ el logo del servidor cae exacto sobre el de la app (mismo archivo
`logo-marca.png`, 16 % del lado corto, a un 3 % de la orilla): probado con una foto de prueba, solo se marca un poco más
el borde de las letras. Las fotos que ya están subidas no cambian.

**Comprobado:**
- `FotosSoloCamaraTest` 4/4 (la prueba de la app ahora exige el logo del servidor).
- Galería: en dev, con la regla de la V1.125, un técnico de campo (rol TECNICO) recibe 403 `GALERIA_SIN_PERMISO` al
  subir una foto de galería; con cámara la regla lo deja pasar. Se probó contra una orden inexistente: no se escribió
  nada. En dev la galería solo la tiene el supervisor de Planta externa.

**Falta:** sale a producción con la siguiente versión del sistema; la app no cambia.
