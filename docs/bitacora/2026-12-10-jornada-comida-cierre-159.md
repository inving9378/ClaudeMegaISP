## 2026-12-10 09:23 — Jornada en un iconito, comida, aviso de fin y «Corregir» al cerrar (app 1.59)

**Pedido (plática de la dirección, pegada por David):** desde el 1 de enero se pedirá registrar los horarios del
personal. La tarjeta de «Iniciar mi día» con las horas ocupa media pantalla de «Hoy». Que, ya iniciado el día, quede
un iconito en la barra azul con la hora de entrada; al tocarlo, salir y regresar de comer y terminar la jornada. A las
9 horas de haber entrado (8 de trabajo + 1 de comida) que les suene un aviso para terminar su jornada; pueden
terminar antes. Y que, si una orden no se deja cerrar por la potencia, ahí mismo se pueda corregir.

**Decisiones de David (10-dic):** comida libre (marcan salida y regreso, sin límite); aviso a las 9 h de la entrada y
otra vez a los 10 min; botón «Corregir» en el cierre. Los frenos del mapa quedan para después (la plática viene
cortada y la cobertura la lleva Mapa de red).

**Servidor:**
- Migración aditiva `2026_12_10_130000_add_comida_to_talento_attendances`: `comida_inicio_at`, `comida_fin_at`.
- `POST /talento/api/asistencia/comida/inicio` y `/comida/fin` (con la hora real si se marcó sin señal). Piden el
  día abierto; una comida por día. Si termina el día en comida, la comida cierra a esa hora.
- `/asistencia/hoy` y `/avisos` (asistencia.abierta) traen `aviso_fin` = entrada + `talento.jornada.aviso_fin_horas`
  (9) y `aviso_fin_repetir_min` (10). Configurables por .env, sin tocar código.

**App 1.59 (TalentoEquipo, rama feat/1.59-jornada-compacta):**
- «Hoy»: la tarjeta solo sale mientras el día no ha empezado («Iniciar mi día»). Ya iniciado, `JornadaIcono` en la
  barra azul (hora de entrada; «Comida» mientras come; «Fin» al terminar) con menú: salir/regresar de comer, terminar
  mi día, la hora del aviso y las horas de hoy en órdenes y traslados.
- Aviso «Termina tu jornada» programado en el teléfono (`planAsistencia`): suena aunque la app esté cerrada y se
  quita al terminar el día.
- Cierre: con la lectura de potencia que bloquea, «Corregir la lectura» (quita esa foto y abre la cámara); en los
  avisos de cierre, «Corregir» (lectura bloqueada o foto con alerta roja), «Tomar lectura» (falta) y «Volver a
  medir» (potencia leída de la ONU).

**Pruebas:** JornadaComidaAppTest (2, nueva), TrayectosPlantaExternaTest, ContratoApiTalentoMobileTest: verdes. El
plan de avisos se probó aparte con el reloj en 12:00, 18:15, 18:30 y 18:45, y el paquete de la app compila.

## 2026-12-10 09:42 — App 1.59 compilada y dada de alta en dev

- Compilada por David en master de TalentoEquipo (aee76e8), versionCode 159. APK en `public/downloads/meganetV159.apk`
  (56,924,354 bytes), responde 200 por la LAN y por dev.meganett.com.mx.
- Registrada en `talento_app_releases` con `2026_12_10_140000_registra_app_talento_159_para_descarga` (activa, no
  obligatoria; la 1.58 queda inactiva).
- Producción: falta una versión con el servidor de la jornada (la V1.129 no lo trae) y esta alta.
