## 2026-11-13 — VoIP: «Instalar dependencias» deja la central de prod configurada completa

Pedido de Irving: «hazme el script para dejar todo en prod configurado» y «ponlo como dependencia
del módulo». En vez de un script suelto, el instalador del add-on (Admin → Módulos → VoIP →
Dependencias del servidor → **Instalar dependencias**) hace ahora todo lo que en test se hizo a mano
el 12-nov (ver `2026-11-12-voip-sincronizacion.md`). Es idempotente: volver a correrlo es la forma de
aplicarle a una central que ya funciona lo nuevo de una versión.

### Pasos nuevos de `system/provision/install.sh`
- **15 — teléfonos fuera de la oficina** (`lib/15-transporte-externo.sh`, antes del 20). Si el
  servidor sale a internet por una IP privada con NAT y tiene UNA IP pública en la interfaz (el caso
  de test), escribe `ASTERISK_BIND_EXTERNO=<pública>:5080` en el `.env` (con respaldo) para que el
  paso 20 genere `[transport-externo]`. Si ya está, lo respeta; si el servidor sale con su propia
  pública, solo tiene privada o tiene varias públicas, no adivina: lo dice y sigue. Nunca detiene la
  instalación. A mano: `VOIP_BIND_EXTERNO=IP:puerto` o `=no`.
- **60 — sincronizar** (`lib/60-sincronizar.sh`, al final). Respalda la base realtime y
  `voip_extensiones`/`voip_troncales` de MegaISP (credenciales por archivo 600) y corre
  `voip:sincronizar --aplicar` como el usuario web: lo mismo que el botón. Si algún cambio falla, los
  demás quedan; la instalación termina con error después de la revisión final.
- **Revisión final** (solo avisa): transport-externo arriba, cada troncal registrada o no, salida a
  la calle y por qué troncal, colas, y María con `voip:bot-voz-probar --revisar`.
- **Preflight:** el paso 20 reinicia Asterisk, así que si hay llamadas en curso se detiene sin tocar
  nada (`VOIP_REINICIAR_CON_LLAMADAS=1` para forzar a mano).

### Otros cambios
- `voip:bot-voz-probar --revisar`: dice si cada función de IA de María (conversación, voz, oído)
  tiene clave legible, si el servicio escucha y cómo está configurada. No llama a OpenAI ni imprime
  claves. En test hoy: las tres «no se puede leer (se guardó con otra APP_KEY)», servicio arriba,
  apagada con piloto en 0 %.
- `ProvisionadorAsterisk::sembrar`: las 30 extensiones de arranque solo se siembran en una central
  sin ninguna. Antes, reinstalar revivía las sembradas que alguien había borrado (el sembrador solo
  salta los números que existen y el borrado es definitivo).
- `common.sh`: `ASTERISK_BIN` se puede cambiar (solo para las pruebas).
- `module.json`: la descripción de las dependencias dice todo lo que instala y que reinicia Asterisk.

### Pruebas (simuladas, sin root)
`test-15-transporte-externo.sh` 17, `test-60-sincronizar.sh` 25, `test-flujo-completo.sh` 46 (orden
de pasos, sincronización con falla, llamadas en curso), y las que ya había: test-10 38, test-40 40,
test-50 22. Todas OK. La detección del paso 15 contra la red real de test da `38.123.192.199:5080`,
lo mismo que se configuró a mano.

### Para dejar prod configurado
1. Que llegue a prod en una versión (todo lo de VoIP posterior a V1.84).
2. En prod, sin llamadas en curso: Admin → Módulos → VoIP → **Instalar dependencias**.
3. Leer la «Revisión final» en «ver salida»: lo que diga ✘ o «no registrada» es lo único a mano.
