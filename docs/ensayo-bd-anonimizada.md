# Base de ensayo con datos personales sustituidos (#1998)

Base aparte en el MySQL de **dev** para ensayar migraciones y datos del mapa de red. Se llena desde
la base de dev, **nunca desde producción**.

## Piezas

| Pieza | Qué hace |
|---|---|
| Conexión `ensayo` (`config/database.php`) | Base `megaisp_ensayo`; se cambia con `DB_ENSAYO_*` en `.env` |
| `config/ensayo.php` | Lista de campos, método, tablas que se vacían y lo que se conserva |
| `php artisan ensayo:anonimizar` | `--lista`, `--dry-run` o, con la lista aprobada, la sustitución |
| `deploy/ensayo/poblar-bd-ensayo.sh` | Copia dev → ensayo (sin `--ejecutar` solo revisa) |

## Candados

- El comando y el script abortan si la base destino no termina en `_ensayo`. El comando comprueba
  además `SELECT DATABASE()`.
- El comando usa solo la conexión `ensayo`; no tiene opción para elegir otra.
- Para escribir: `huella_aprobada` en `config/ensayo.php` igual a la huella de `--lista`, **y**
  `--confirmar=<huella>`. Cambiar la lista cambia la huella y anula la aprobación.
- El script solo acepta hosts locales y un destino vacío; no borra bases ni tablas.

## 1. Crear la base (una vez, con el root de MySQL de dev)

El usuario de la app tiene permisos por base y no puede crear esta:

```sql
CREATE DATABASE IF NOT EXISTS `megaisp_ensayo` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `megaisp\_ensayo`.* TO 'megaisp_user'@'localhost';
FLUSH PRIVILEGES;
```

## 2. Poblarla

```bash
df -h /var/lib/mysql                                   # la copia ocupa del orden de 1.5 GB
bash deploy/ensayo/poblar-bd-ensayo.sh                 # revisa
nohup bash deploy/ensayo/poblar-bd-ensayo.sh --ejecutar > ~/poblar-ensayo.log 2>&1 &
```

La copia puede tardar decenas de minutos: lanzarla desde una terminal que no se cierre al terminar
una vuelta del circuito. **Desde que termina hasta que se anonimiza, la base tiene datos reales:**
no servir la aplicación contra ella.

## 3. Revisar y aprobar

```bash
php artisan ensayo:anonimizar --lista      # lista, método y huella
php artisan ensayo:anonimizar --dry-run    # conteos y columnas fuera de la lista (nunca valores)
```

## 4. Anonimizar (solo con la lista aprobada)

1. Poner la huella en `config/ensayo.php` → `huella_aprobada` y commitear.
2. `php artisan ensayo:anonimizar --confirmar=<huella>`
3. Leer el reporte final de columnas fuera de la lista.

Sin colas, schedule ni envíos contra esta base. Para entrar a la aplicación servida contra ella,
crear en la copia un usuario temporal: las contraseñas copiadas quedan inutilizadas.

## Método

- Cada falso sale de un SHA-256 del valor original (sin mayúsculas ni espacios extremos) con una sal
  derivada de `APP_KEY`: el mismo original da el mismo falso en todas las tablas.
- Correos `…@ejemplo.invalid`; teléfonos `55` + 8 dígitos; RFC y CURP genéricos; contraseñas de
  usuarios inutilizadas; texto libre → `[anonimizado]`; JSON → `{}`.
- Es seudonimización para uso interno: quien tenga a la vez la base de dev puede volver a ligar
  registros por su ID. La base de ensayo no se comparte fuera.
- No toca archivos en disco (documentos, fotos, comprobantes): solo la base.
- La revisión de columnas fuera de la lista mira una muestra y detecta correos, teléfonos y nombres
  de columna; **no detecta nombres de persona dentro de texto libre**.

## Tirar la base

`DROP DATABASE megaisp_ensayo;` — nada de la aplicación depende de ella.
