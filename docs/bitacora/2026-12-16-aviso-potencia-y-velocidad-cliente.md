# 2026-12-16 — Aviso de potencia siempre a un supervisor, velocidad por cliente y revisión de lo pedido

## 2026-12-16 20:15 — Revisión de lo pedido por la dirección y el jefe de planta externa (solo lectura)

- Todo el código de Talento de main de dev está en las versiones publicadas (V1.137/V1.138). Lo único distinto es un
  cambio de Inventario de otra sesión (#2447).
- Producción ofrece la app 1.62 a quien tiene la 1.61 (GET de solo lectura): la V1.137 está aplicada.
- El teléfono del jefe de planta externa ya trabaja contra producción: su sesión de la app no se usa en dev desde el 10-dic.
- Plantillas de tendido de cable y de caja/empalme con todos los campos que se pidieron (migraciones
  `2026_11_20_150000` y `2026_12_05_090000`).
- App de clientes «Mi Meganet»: el servidor ya está en producción (200 en `/portal/app/promociones` y
  `/legal/privacidad-clientes`, también por el dominio público). Anotado en #2197.

Decisiones de David:
- El aviso de potencia contra la caja le llega siempre al supervisor y a la dirección.
- Alta de colaboradores desde la app: no por ahora. Si se hace, solo la tendría el jefe de planta externa.
- Avisos al instante: revisar si hay credenciales de Firebase.
- Agregar la velocidad por cliente.
- «Varias personas» se queda solo en planta externa.

## 2026-12-16 20:15 — El aviso de potencia contra la caja siempre le llega a un supervisor

Antes, a los técnicos de planta interna (sin jefe directo ni área en Talento) el aviso no le llegaba a ningún supervisor.
Tampoco le llegaba a los de «Planta externa» que tienen ese departamento en su ficha pero no un área asignada.

Decisión de David: el supervisor de planta interna es el rol de supervisor de Mostrador (crea y asigna las órdenes de
instalación). A la dirección se le elige en «Avisar siempre a», en la pantalla.

- `AvisoPotenciaCaja::destinatarios`:
  - jefe directo;
  - supervisor del área, asignada o por departamento (`AreaColaborador::de`);
  - si no hay área con supervisor, los usuarios activos con el rol `SUPERVISOR_MOSTRADOR`;
  - más la lista fija.
- Pantalla de Configuración de evidencias: el texto lo explica.
- En dev (copia de prod del 10-dic): un técnico de planta interna le avisa a la supervisora de Mostrador y a la
  dirección; uno de planta externa, al jefe de planta externa y a la dirección. Se eligió a la dirección en «Avisar
  siempre a» de dev.
- Pruebas (base `_test` aparte):
  - PotenciaContraCajaTest 9/9 (2 nuevas);
  - PotenciaOnuCierreTest 11/11;
  - EvidenciaIaTest 10/10.
- Commit 20d08595d, merge 67c91f4c7.
- **Producción:** sale con la siguiente versión. Allá hay que elegir a la dirección en Talento → Configuración de
  evidencias → «Avisar siempre a» (es un clic en la pantalla).

## 2026-12-16 20:15 — Firebase: no hay credenciales (avisos al instante)

- La app trae `@react-native-firebase/app` y `messaging` 20.3, pero no tiene `google-services.json`.
- El servidor no tiene llave ni cuenta de servicio. Tampoco hay nada en el Hub ni en el `.env`, ni ningún archivo de
  Firebase en `/home/meganet`, `/var/www` o `/etc`.
- En las tablas de tokens de teléfonos de la copia de prod hay 0 filas.
- El servidor manda por `fcm/send`, la API vieja que Google ya apagó.
- Registrado en #3114 (`requiere_irving`): la dirección crea el proyecto en Firebase y entrega los dos archivos.
  Mientras tanto, la app avisa al consultar `/talento/api/avisos` y el aviso de potencia sale por WhatsApp.

## 2026-12-16 20:15 — Velocidad por cliente en la OLT y en el Mapa de Red

Antes, ninguna pantalla mostraba Mbps por cliente: la OLT daba el nombre del perfil y el Mapa de Red el nombre del plan.
Decisión de David: mostrar el plan más un botón de medir en vivo.

- `App\Support\Red\VelocidadCliente`:
  - la línea del cliente: servicio con router, el activo primero;
  - el plan en Mbps (el plan guarda kbps);
  - «Medir ahora»: lee el PPPoE en su MikroTik, 4 s de bajada y 4 s de subida. Solo consultas, no genera tráfico.
  - La orden de Talento usa la misma búsqueda de la línea.
- OLT, detalle de la ONU: renglón «Velocidad del cliente» con `GET /olts/onus/velocidad/{id}` y `POST …/medir` (`olt_view`).
- Mapa de Red, cliente en la caja:
  - la bandera dice «estado · plan · 102.4/10.2 Mbps»;
  - el botón de velocímetro abre el plan y «Medir ahora»;
  - rutas `/mapa-red/api/clientes/{clientId}/velocidad[/medir]` (`mapa_red_view`).
- Pantalla común: `resources/js/components/base/shared/VelocidadCliente.vue`.
- Medido en dev contra un MikroTik real (solo lectura):
  - plan 102.4/10.2;
  - ahora 2 Mbps de bajada (pico 7.8) y 0.3 de subida (pico 0.6);
  - la lectura tardó 6.3 s.
- Carga de una caja de servicio real con 32 clientes: 25 consultas antes y después (misma consulta, dos columnas más);
  90–109 ms.
- Pruebas:
  - VelocidadClienteRedTest 4/4 (nueva);
  - AvisosSupervisorYVelocidadTest 5/5;
  - RendimientoApiTest y RendimientoCajaServicioTest: **14/14 OK** (14 min, base `megaisp_test`).
    - Configuración del site: 17 consultas.
    - Caja de servicio con clientes (`/layers/configuration`): 17 y 16 consultas.
    - Todo dentro de las metas.
    - Un primer intento en `megaisp_wt3_test` falló al sembrar los datos iniciales («Duplicate entry '38' for key
      networks.PRIMARY»), antes de llegar al código del Mapa de Red. Esa base es la de la terminal 3 del circuito y otra
      corrida la llenó a la vez. Las sesiones fuera de los slots deben usar `megaisp_test`.
