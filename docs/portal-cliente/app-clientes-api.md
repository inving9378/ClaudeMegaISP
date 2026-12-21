# App de clientes «Mi Meganet» 2.0 — API

> 19-dic-2026. La app deja de abrir el portal dentro y tiene pantallas propias. Servidor:
> `app/Modules/Addons/PortalCliente` (`AppClienteController`, `AuthPortalApp`, `AppLlave`, `AudienciaCliente`,
> `CredencialesPortal`). Pruebas: `tests/Feature/Portal/AppClientesApiTest.php`.

**Sesión:** `POST /entrar` da una llave; el teléfono la manda como `Authorization: Bearer`. En la base solo queda su
huella (`portal_app_llaves`), vence a los 90 días, al salir o cuando el cliente cambia su contraseña. Es una tabla
propia y no la de Sanctum: las rutas de la app de campo aceptan cualquier llave de Sanctum, y la de un cliente no debe
abrir nunca una ruta del personal (lo prueba `test_la_llave_de_un_cliente_no_abre_las_rutas_de_la_app_de_campo`).
Entrar usa la misma regla que el portal (`CredencialesPortal`) y suma al mismo límite de intentos por cuenta.

**Promociones por audiencia:** cada promoción de Configuración → Portal Cliente → Promociones de la app puede ir a
ciertos segmentos (crm_segmentos; sin segmento en la ficha cuenta su `tipo_cliente`, y si no, Residencial), estados de
pago (al corriente / con adeudo = facturas Atrasadas / bloqueado = ficha Bloqueado) y tipos de servicio (internet,
telefonía, paquete, personalizado). Lista vacía = todos; con las tres vacías es general. Sin sesión (la app 1.0,
`GET /portal/app/promociones`, y el conmutador de Blaster) solo salen las generales.

Base: `${SERVIDOR}/portal/api/app` (prod: `https://v1megaisp.meganett.com.mx`, dev en la oficina: `http://192.168.105.11`).
Siempre `Accept: application/json`. Con sesión: `Authorization: Bearer <token>`.
Errores: `{message}`; 401 = sesión terminada o llave inválida (la app borra la llave y vuelve a «Entrar»);
422 = datos inválidos `{message, errors:{campo:[...]}}`; 429 = demasiados intentos `{message}`.

## POST /entrar  (sin llave)
Entrada: `{identificador, contrasena, dispositivo?}` — identificador = número de cliente, usuario web o correo
(lo mismo que el portal). Salida 200:
```json
{"token": "…", "cliente": {"numero": 4981, "nombre": "…"}}
```

## POST /salir
Revoca la llave. `{"ok": true}`

## GET /inicio
```json
{
  "cliente": {"numero": 4981, "nombre": "…", "segmento": {"codigo": "RES", "nombre": "Residencial"}},
  "cuenta": {
    "estado_pago": "al_corriente | con_adeudo | bloqueado",
    "texto": "Estás al corriente | Tienes 2 facturas vencidas | Tu servicio está suspendido",
    "saldo": 0.0,
    "vencidas": {"conteo": 0, "monto": 0.0},
    "fecha_pago": "5 de cada mes | null"
  },
  "plan": {"nombre": "…", "bajada": "100 Mbps", "subida": "50 Mbps", "estado": "Activo"} ,
  "promociones": [
    {"id": 1, "titulo": "…", "texto": "… | null", "imagen_url": "https://… | null",
     "enlace": "/servicios | https://… | null", "al_abrir": false, "general": true}
  ],
  "soporte": {"telefono": "5500000000 | null", "whatsapp": "525500000000 | null", "correo": "… | null"}
}
```
`plan` puede ser `null`. `promociones` ya viene filtrado para ESTE cliente (generales + las de su segmento,
estado de pago y servicios), en orden.

## GET /promociones
`{"promociones": [ …mismo formato… ]}`

## GET /plan
```json
{"servicios": [{"tipo": "internet | telefonia | paquete | personalizado", "nombre": "…",
  "detalle": "100 Mbps de bajada · 50 de subida | null", "precio": 399.0, "estado": "Activo"}],
 "fecha_pago": "… | null"}
```

## GET /facturas
```json
{"facturas": [{"id": 12, "numero": "…", "fecha": "01/12/2026", "vence": "05/12/2026 | null",
  "total": 399.0, "estado": "pagada | parcial | atrasada | pendiente | otro", "estado_texto": "Pagada", "pagable": false}]}
```

## GET /facturas/{id}
`{"factura": { …mismo formato…, "cfdi": true }}` — 404 si no es del cliente.

## POST /portal
Entrada `{destino}` con una ruta del portal (`/facturas/12`, `/facturas`, `/tickets`, `/servicios`, `/perfil`, …).
Salida `{"url": "https://…/portal/app/entrar/<codigo>"}`: abre el portal YA con sesión (un solo uso, 2 minutos).
Para «Pagar en línea», «Ver documento», «Soporte» y los enlaces `/ruta` de las promociones.
Enlaces `https://` de una promoción se abren directo, sin pasar por aquí.
