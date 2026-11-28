# Módulo Cobranza Blaster (estado al 2026-05-29)

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## MÓDULO COBRANZA BLASTER (`app/Modules/Addons/CobranzaBlaster/`)

### Estado al 2026-05-29
| Componente | Estado |
|------------|--------|
| Asterisk 20.19.0 | ✅ `/usr/sbin/asterisk`, servicio systemd activo |
| AMI puerto 5038 | ✅ `127.0.0.1:5038`, usuario `megaisp` |
| 4 tablas BD | ✅ `cobranza_campanas`, `cobranza_llamadas`, `cobranza_llamada_eventos`, `voip_configuracion` |
| AmiConnectionService | ✅ `Services/AmiConnectionService.php` |
| CobranzaTtsService | ✅ OpenAI TTS → WAV 8kHz mono para Asterisk |
| BlastCampanaJob | ✅ queue: `cobranza`, lotes de 50 llamadas |
| ProcessCallResultJob | ✅ procesa eventos AMI → actualiza estados |
| CobranzaCampanaService | ✅ carga morosos, activa/pausa campañas |
| Queue workers | ✅ supervisor: `megaisp-cobranza` x2 RUNNING |
| Cron | ✅ cada 5 min en `Kernel.php` — `cobranza:blast-activas` |
| UI campañas | ✅ `/cobranza/campanas` — KPIs + tabla + modal nueva campaña |
| UI VoIP config | ✅ `/cobranza/voip` — form SIP + test conexión |
| Sidebar | ✅ permisos `cobranza.view` (511), `cobranza.configure` (512), `cobranza.manage` (513) |

### Configs en servidor (fuera del repo)
- `/etc/asterisk/manager.conf` — AMI config real (secret: ver `.env` → `AMI_SECRET`)
- `/etc/asterisk/sip.conf` — troncal Servnet (completar desde `/cobranza/voip`)
- `/etc/asterisk/extensions.conf` — dialplan blaster
- `/etc/sudoers.d/asterisk-www-data` — permisos www-data para sip reload (pendiente configurar)

### Variables .env requeridas
```
AMI_HOST=127.0.0.1
AMI_PORT=5038
AMI_USERNAME=megaisp
AMI_SECRET=<ver .env del servidor>
AMI_CONTEXT=cobranza-blaster
BLASTER_HORA_INICIO=09:00
BLASTER_HORA_FIN=20:00
BLASTER_MAX_INTENTOS=3
BLASTER_MINUTOS_ENTRE_INTENTOS=180
```

### Pendientes CRÍTICOS para producción
1. **Credenciales Servnet** — ingresar en `/cobranza/voip` → "Guardar y aplicar" → verificar `sip show peers` = OK
2. **Webhook AMI (RESUELTO — via `cobranza:ami-listener`)** — Asterisk no hace HTTP POST por sí solo; el
   camino real es el daemon `php artisan cobranza:ami-listener` (`AmiEventListenerCommand`), que mantiene
   un socket abierto al AMI y despacha `ProcessCallResultJob`. El webhook HTTP `/webhooks/cobranza/ami-event`
   (`CobranzaWebhookController`) era código muerto duplicado — eliminado (item roadmap #275). Correr el
   listener bajo supervisor (`stubs/supervisor-ami-listener.conf`).
3. **sudoers www-data** — `asterisk -rx sip reload` y `sip show peers` para que VoipConfiguracionController funcione
4. **Prueba llamada real** — crear campaña con 1 cliente, verificar que Asterisk origina y audio llega

### Pendientes MEDIOS
5. **TTS fragmentos fijos cacheados** — pre-generar fragmentos estáticos + cachear slots variables por valor único
6. **Dashboard embajador** — vista pública `/mi-red` para que el cliente vea sus referidos y comisiones

### Item #37 — "Debug Issabel call blaster: CSV upload/download" (RESUELTO — premisa incorrecta)
Investigado: **"Issabel" (PBX de terceros, fork de Elastix) no tiene ninguna referencia en el repo**
(0 matches) y **`CobranzaBlaster` no usa CSV en absoluto** — `CobranzaCampanaService::activarCampana()`
carga los morosos directo de la BD (`clients`/`invoices`), sin paso de subir/descargar archivo, así
que el bug reportado ("download da No Data Found") no tiene superficie donde ocurrir aquí. La meta
del item (blaster SIP + transferencia a agente + voz IA) ya está resuelta por `CobranzaBlaster` con
un diseño distinto y sin ese punto de falla. El sistema Issabel original no tiene código en este
repositorio — fuera de alcance. Detalle en `docs/cobranza-blaster-issabel-item-37-verificacion.md`.

### Flujo completo cuando esté 100% operativo
```
Cron 5min → CobranzaCampanaService::cargarMorosos()
  → BlastCampanaJob → AmiConnectionService::originate()
  → Asterisk llama al cliente vía Servnet
  → Cliente contesta → escucha TTS OpenAI
  → Presiona 1 → transferencia a agente
  → cobranza:ami-listener (daemon, socket AMI) detecta el evento
  → ProcessCallResultJob actualiza estado
  → Si max_intentos sin pago → SuspendServiceJob (delay 24h)
```

### Módulos pendientes del sistema (próximas sesiones)
| Módulo | Estado | Próximo paso |
|--------|--------|--------------|
| MegaFamilia | ✅ completo servidor | Importar BD prod → hashear passwords → Hash::check() |
| Embajadores | ✅ completo | Verificar árbol visual en browser con datos demo |
| Marketing Fase 5 | ✅ commiteado | Configurar credenciales Meta OAuth en Integration Hub |
| CobranzaBlaster | ⚠️ falta webhook AMI + Servnet | Ver pendientes arriba |
| Marketing Fase 6 | ⏸️ pendiente | Blaster TTS híbrido (ver diseño arriba) |
| Marketing Fase 7 | ⏸️ pendiente | CRM Kanban + atribución + multi-tenant |
| Flotas (item #60/#61) | ✅ Fase 1 + Fase 2.1/2.2 (tracking GPS con MockDriver) | Validar visualmente tracking; Fase 2.3 = TCP listener + hardware real |

---
