# Frontera dura — mensajes llanos para Irving (18-nov, noche)

Una sola pregunta por item, con la acción exacta que le toca a Irving. Sin jerga; sin secretos.

- **#82** — Verificar supuestos del protocolo Ruptela con GPS físico real (⚠️ VERI
  - Hay que conectar un GPS Ruptela real al servidor de dev una sola vez, para confirmar 4 cosas del protocolo que se programaron sin documentación oficial. Te toca: configurar un GPS Ruptela para que reporte a dev, al puerto de Flotas que dice el item, y avisar cuando mande su primera posición. ¿Cuándo puedes conectarlo?
- **#522** — [FAC-13b] Activar CLABE virtual en la proforma (tras certificación Ope
  - ¿OpenPay ya certificó la cuenta? Cuando sí: pon las llaves de producción de OpenPay en el .env de producción y escribe «encender CLABE». El código y el interruptor ya están listos y apagados.
- **#1059** — Facturación · Tanda 1: ejecutar en producción la cancelación de colas 
  - Es en producción: cancelar la cola vieja de envíos y luego un piloto con pocos envíos. Te toca: seguir el runbook del item con respaldo y una entrada de bitácora antes, o darnos una hora para hacerlo juntos. ¿Cuál prefieres?
- **#1061** — Facturación · Tanda 2: insumos para activar documentos por WhatsApp (#
  - Faltan los datos de WhatsApp y de la CLABE. Te toca: capturarlos en la pantalla de configuración, nunca por chat ni en código, y avisar cuando estén. ¿Ya los tienes a la mano?
- **#1133** — Firebase MegaFamilia: Irving crea proyecto y entrega service account +
  - Las notificaciones de MegaFamilia necesitan un proyecto de Firebase. Te toca: crear el proyecto en Firebase y subir el «service account» y el «google-services.json» en la pantalla de integraciones. ¿Lo puedes crear esta semana?
- **#67** — Desplegar y validar CobranzaBlaster en produccion (Servnet + llamada r
  - CobranzaBlaster está listo en código, pero hay que instalarlo en producción (necesita root) y hacer una llamada real de prueba. ¿Agendamos 30 minutos contigo en el servidor?
- **#1279** — #1200: importar en producción las plantillas validadas (paso manual de
  - Después del release: en producción, importa cada plantilla exportada de dev desde la pantalla de plantillas (entra inactiva) y actívala al revisarla. Antes, corre el seeder de «Habilitar caja» que dice docs/bitacora/2026-11-09-item-1200-seeder-prod.md. ¿Lo hacemos en el próximo release?
- **#1180** — Seguridad F2-b: rotar APP_KEY en DEV con --apply (ventana supervisada 
  - Cambiar la clave del sistema de dev cierra todas las sesiones y obliga a volver a cifrar los secretos. Lo preparo yo (primero se cifran las contraseñas PPPoE y se ensaya el re-cifrado), y el cambio lo hacemos juntos en una ventana. ¿Qué día y hora te queda?
- **#1593** — M9 DECISION (nivel C): retiro gradual del modulo Mapas viejo (requiere
  - Ya decidiste mantener los dos módulos de mapas por ahora. ¿Lo dejo marcado como «diferido» hasta terminar caja de servicio y entradas al site? (sí / no)
- **#1762** — Seguimiento: pregunta sin resolver de #1743
  - Era una duda sobre cambiar un comentario «TODO» en Usuarios, y ese cambio ya entró a dev con tu visto bueno del 18-nov. ¿Lo cierro? (sí / no)
