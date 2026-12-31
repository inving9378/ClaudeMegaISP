# Seguridad del repositorio y de dev (V1.64, 2026-10-22)

El repositorio de GitHub es público. Esta guía cubre tres piezas: el candado que impide subir
datos o credenciales, la contraseña de nginx para dev y el orden para volver privado el repo.

## 1. Candado pre-commit (ya activo en dev)

`.githooks/pre-commit` bloquea un commit que agregue volcados (`*.sql`), exportaciones (`*.csv`,
`*.xlsx`), respaldos (`*.bak`, `*.dump`), llaves privadas, `.env` o líneas con forma de
credencial. Las excepciones legítimas van en `.githooks/permitidos.txt`.

El repo apunta sus hooks a `/var/www/megaisp/.git/hooks` (compartido por todos los worktrees).
Ahí hay un envoltorio que corre la copia de main del candado. Ojo: este repo tiene
`core.filemode=false`, así que el envoltorio lo corre con `bash` en vez de depender del permiso
de ejecución (la primera versión lo saltaba en silencio):

```bash
cat > /var/www/megaisp/.git/hooks/pre-commit <<'SH'
#!/usr/bin/env bash
# Envoltorio (no versionado): corre el candado versionado de la copia de main con bash, tenga o
# no permiso de ejecución. Si no encuentra el candado, BLOQUEA: nunca falla en silencio.
for h in /var/www/megaisp/.githooks/pre-commit "$(git rev-parse --show-toplevel)/.githooks/pre-commit"; do
    [ -f "$h" ] && exec bash "$h" "$@"
done
echo "✋ No encuentro el candado .githooks/pre-commit; commit bloqueado. Ver deploy/README-seguridad-repo.md." >&2
exit 1
SH
chmod +x /var/www/megaisp/.git/hooks/pre-commit
```

Lo que salió del repo en V1.64 está en `storage/app/cuarentena/` del servidor de dev (no se
versiona, permisos 700). En prod esos archivos se borran solos al aplicar la versión.

## 2. Contraseña de nginx para dev (requiere root)

Desde la red de la oficina (192.168.104.0/22: de 192.168.104.0 a 192.168.107.255, más 192.168.100.x),
las IPs públicas de la empresa (38.123.192.x), el propio servidor y sus contenedores se entra
igual que hoy. Desde fuera, nginx pide usuario y contraseña. Quedan sin contraseña de nginx las
rutas que usan máquinas de fuera y ya se autentican solas: `/mcp` y `/api/roadmap-externo`
(Torre/Cowork), webhooks (WhatsApp, Evolution, SPEI, OpenPay), `/talento/api` (app de campo; ahí
van también el PDF y la foto de «Mi credencial», con enlace firmado), `/downloads/` (APK), las
plantillas del gafete (`/credencial/` y dos imágenes fijas; agregado 2026-10-29) y el reto de
Let's Encrypt.

```bash
# 1) Usuario y contraseña (se pide la contraseña; no se escribe en el comando)
sudo htpasswd -B -c /etc/nginx/megaisp-dev.htpasswd equipo      # paquete apache2-utils
sudo chown root:www-data /etc/nginx/megaisp-dev.htpasswd && sudo chmod 640 /etc/nginx/megaisp-dev.htpasswd

# 2) Archivos de configuración
sudo cp deploy/nginx/dev-acceso/http-red-interna.conf   /etc/nginx/conf.d/megaisp-dev-red-interna.conf
sudo cp deploy/nginx/dev-acceso/server-auth.conf        /etc/nginx/snippets/megaisp-dev-auth.conf
sudo cp deploy/nginx/dev-acceso/server-excepciones.conf /etc/nginx/snippets/megaisp-dev-excepciones.conf

# 3) En CADA server{} de dev (megaisp-dev-tls.conf y megaisp.conf, el de default_server),
#    agregar ANTES de «location /»:
#        include /etc/nginx/snippets/megaisp-dev-auth.conf;
#        include /etc/nginx/snippets/megaisp-dev-excepciones.conf;

# 4) Probar y recargar
sudo cp /etc/nginx/sites-available/megaisp-dev-tls.conf /root/megaisp-dev-tls.conf.antes-v164
sudo cp /etc/nginx/sites-available/megaisp.conf         /root/megaisp.conf.antes-v164
sudo nginx -t && sudo systemctl reload nginx
```

**Verificar** desde fuera de la oficina (datos móviles):
- `https://dev.meganett.com.mx/` pide usuario y contraseña;
- `https://dev.meganett.com.mx/csv/…` también;
- `https://dev.meganett.com.mx/talento/api/health` responde sin pedirla.

Desde la oficina, todo igual que antes.

**Deshacer:** quitar los dos `include`, restaurar las copias de `/root` y `sudo nginx -t &&
sudo systemctl reload nginx`.

**Corrección 2026-10-23 — la red de la oficina es /22, no /24.** La primera versión dejaba
fuera a 192.168.104.x, 192.168.106.x y 192.168.107.x: a esas computadoras de la oficina nginx
les pedía la contraseña como si vinieran de internet. El rango sale de la tarjeta del servidor
(`ip route` → `192.168.104.0/22 dev ens18`). Para aplicarlo en un servidor que ya tiene el candado:

```bash
sudo cp deploy/nginx/dev-acceso/http-red-interna.conf /etc/nginx/conf.d/megaisp-dev-red-interna.conf
sudo nginx -t && sudo systemctl reload nginx
```

**Corrección 2026-10-23 (tarde) — también 192.168.100.x y 38.123.192.x.** Desde 192.168.100.x
(otro segmento de la oficina, llega al servidor por la puerta de enlace 192.168.104.1) seguía
saliendo la ventana del candado; además se exentan las IPs públicas de la empresa
(38.123.192.0/24, decisión del equipo). Se aplica con el mismo `cp` + `nginx -t && reload` de arriba.
⚠️ Si alguna dirección de 38.123.192.x se llega a asignar a clientes del ISP, esos clientes entrarían
a dev sin contraseña: en ese caso reducir la línea al bloque de los servidores (38.123.192.192/27).

## 3. Volver privado el repositorio, en este orden

1. **Prod aplica la V1.64** (o una posterior) mientras el repo sigue público.
2. **Se crea un token** fine-grained de GitHub: solo este repositorio, permiso *Contents: Read*.
3. **Se carga el token en prod:** Integraciones → «GitHub (actualizaciones)». Validar.
4. **Se hace privado el repo en GitHub.**
5. **En prod, «Buscar actualizaciones» debe responder** «Estás al día». Si dice que el
   repositorio es privado y falta el token, el paso 3 no quedó.

Al revés, prod deja de ver las versiones. Lo que ya se publicó sigue en las copias que existan;
por eso las credenciales que estuvieron en el código se cambian de todos modos.

## Términos de clientes reales (#1051)

El hook también bloquea líneas agregadas que contengan un término de `~/.config/megaisp/terminos-reales.txt`
(o la ruta de `MEGAISP_TERMINOS_REALES`): una expresión por línea, `#` comenta. La lista NO se versiona.
Sin el archivo, el paso se omite. El hook solo dice el archivo, nunca el término.
