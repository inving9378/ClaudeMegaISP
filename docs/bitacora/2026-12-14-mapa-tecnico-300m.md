## 2026-12-14 15:30 — Mapa de la app: el técnico ve la red a 300 m de sus órdenes abiertas

**Pedido (David, regla de la dirección):** el permiso del mapa se queda al rol TECNICO (no se quita en prod), pero
el técnico solo ve 300 m a la redonda desde donde está su tarea. Opción elegida: dentro de los 300 m, toda la red
(cajas, postes, empalmes y la fibra que pasa, recortada al círculo); fuera, nada de la red; la cobertura (el halo
verde, sin detalle) se queda como la del vendedor.

**Servidor (`MapaCampoService::redPara`, `GET /talento/api/mapa/red`):**
- Para quien no tiene la red completa y sí el mapa de trabajo: de cada orden abierta suya con ubicación, los puntos de
  la red (todos los tipos) a menos de `tarea_radio_m` (300 m) y las rutas recortadas a la unión de los círculos (un
  solo tramo si dos órdenes cercanas comparten la fibra). La zona donde cae la orden sigue llegando.
- Antes: las 3 cajas más cercanas a menos de 1.5 km y ninguna línea.
- Sin cambio: el jefe de Planta externa, quien revisa pines y los administradores ven la red completa; el vendedor
  solo el halo; al cerrar la orden deja de verse.
- Config: `talento.mapa_campo.tarea_radio_m` (env `TALENTO_MAPA_TAREA_RADIO_M`, 300) reemplaza a
  `cajas_por_orden` y `cajas_radio_m`.
- Medido con la red de dev (3,146 rutas, ~3,600 puntos) para los técnicos de la copia de prod: 40–130 ms por técnico
  (el primero ~0.5 s, con la caché fría) y 27–67 KB de respuesta; el técnico con más órdenes abiertas viejas recibe
  ~260 puntos y ~160 tramos.

**App:** las apps desde la 1.60 ya dibujan lo que llegue. En la 1.62 (misma versión, recompilada: 56,933,170 bytes, MD5
5d262fb566ff7e43097aa713b06fefcd, responde 200 por dev.meganett.com.mx) solo cambia la
leyenda: «Cobertura de la red. A 300 m de tus órdenes abiertas ves la red: cajas, postes y fibra». TalentoEquipo
3aedd16, merge 82b0eb1. La migración de alta de la 1.62 lleva el tamaño nuevo y una novedad más («En el mapa ves la red
(cajas, postes y fibra) a 300 m de tus órdenes abiertas»); en dev se actualizó su fila a mano (ya estaba migrada).

**Pruebas:** `MapaCarpetasAppTest` 12/12 (la de los frenos ahora revisa: caja y poste a 300 m sí, caja a ~500 m no,
la fibra arranca dentro y se corta en el borde de los 300 m, dos órdenes cercanas = un solo tramo, al cerrar ya no).

**Prod:** viaja en la V1.136 junto con el aviso de pines y la app 1.62. No se toca el rol TECNICO.
