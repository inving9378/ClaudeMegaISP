# Blaster: elegir si la línea sale por la IP privada o la pública

## 2026-12-17 — «Salir por» en Config. VoIP de Blaster

**Pedido (Irving, 17-dic):** «agrégame una opción para poder elegir si sacar el tráfico por la IP privada
o la pública en la config de VoIP», con la regla de siempre: autentica con la troncal y sale por el proxy.

**Contexto.** Por el proxy `sip-proxy-02` de Servnet todas las llamadas reciben «500 Service Unavailable»
de su kamailio, con la cuenta en el From y sin ella (ver `2026-12-15-blaster-proxy-salida.md`). La línea
sale hoy por la IP privada de la central (192.168.105.11 en dev) y el MikroTik la convierte en la IP que
Servnet autorizó; en `Contact` y en el SDP va la IP privada. La central ya tiene un transporte amarrado a
su IP pública (`transport-externo`, puerto 5080, del paso 15 del instalador de VoIP, para teléfonos de
fuera) que las extensiones externas usan con el audio desde la misma IP.

**Qué se hizo.**
- `voip_configuracion.sip_salida` (`privada` | `publica`, migración aditiva con `hasColumn`).
- Config. VoIP de Blaster: selector «Salir por» con la IP pública de la central; si no tiene, la opción
  sale desactivada y el servidor rechaza guardarla (422). Una pantalla que no manda el campo conserva lo
  guardado.
- `VoiceGateway::configureTrunk`: con «IP pública», la línea usa `transport-externo` y
  `media_address` / `bind_rtp_to_media_address` con esa IP; con «IP privada», `transport-udp` y esos
  campos en null. Un valor no válido sale por la privada y lo avisa. Cuenta, proxy y destino no cambian.
- «Probar conexión»: le pregunta primero a Asterisk por la línea para saber por qué IP sale, y los OPTIONS
  al proveedor y al proxy salen desde esa IP (`pingSip` con `bindto`, como `CanalUdp`); revisa que
  Asterisk tenga el transporte elegido; si el proveedor no contesta, dice por qué IP sale.

**Pruebas.** LineaPorIpTest 13, LineaCampanasEncenderTest 43, PruebaLineaCampanasTest 52 (una por UDP de
verdad: el OPTIONS sale de 127.0.0.2 cuando se le pide), TroncalSinDnsTest 2, InyeccionAsteriskTest 14,
IntentoLlamadaTest 29, LineaPorIpVueTest 1. 26 mutaciones sobre el código nuevo, todas atrapadas (una
sobrevivió al principio: sin línea guardada no se probaba que llegara la IP pública; se agregó la prueba).

**Para usarlo con Servnet por la IP pública:** Servnet tiene que autorizar esa IP (en dev 38.123.192.199,
en prod la de prod) en su proxy y en su plataforma; hoy solo tiene autorizada la IP del NAT de la oficina y otra.

## 2026-12-17 — Revisión independiente: dos casos corregidos

- Con «IP pública», si Asterisk no tiene levantado el transporte de esa IP (pasa con un transporte nuevo
  hasta reiniciar Asterisk; el instalador solo lo avisa), la prueba daba «Conexión correcta» porque el
  proveedor contestaba por la ruta privada, y Asterisk rechazaría cada llamada. Ahora el paso de Asterisk
  falla: «Asterisk no tiene levantada la IP pública», y aconseja la privada mientras tanto.
- Si la central perdió su IP pública después de elegirla, la prueba pedía «Guardar y aplicar», que con
  la pública da error. Ahora dice que elija «IP privada».
- Pruebas: PruebaLineaCampanasTest 54, LineaCampanasEncenderTest 43; 4 mutaciones más, atrapadas.

## 2026-12-17 — Publicado en la V1.140-17.12.2026

- Versión parcial sobre la V1.139: 24 archivos de main, iguales a main; ninguno lo tocaron la V1.137,
  la V1.138 ni la V1.139. Lleva «Probar conexión» real (14-dic), el 5xx que ya no da por lista la línea,
  la contraseña validada con REGISTER Expires 0, el proxy de salida (15-dic) y «Salir por» con su
  revisión (17-dic).
- 2 migraciones aditivas (sip_outbound_proxy, sip_salida). Sin retenidos ni datos reales; copia limpia
  compilada completa; pruebas de los 7 archivos en la copia.
- Commit dfef073a9, fila `releases` #260, GitHub Release creado; main registra la versión con merge ours.
- En prod: aplicar con «Buscar actualizaciones», F5, y en Config. VoIP de Blaster servidor
  sip.serv.net.mx con la cuenta de la troncal, proxy sip-proxy-02.serv.net.mx, «Salir por» IP privada;
  «Guardar y aplicar», «Probar conexión» y una llamada de prueba en el Sandbox. No hace falta
  «Instalar dependencias».
