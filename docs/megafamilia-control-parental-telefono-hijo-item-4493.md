# Item #4493 — Control parental en el teléfono del hijo: app propia vs solución existente

**Entregable:** documento de decisión. No se publica nada en tiendas ni se toca código.
Nota: el item cita `docs/diagnostico-servicios-adicionales-portal-4425.md`; ese archivo no existe en el
repo (el diagnóstico de #4425 no se versionó). Este documento se apoya en lo ya verificado en
`docs/megafamilia-item-31-desinstalacion-decision-tecnica.md` y en el checklist de MegaFamilia.

## 1. Situación hoy
- El control actual es **por IP/red** (bloqueo en el router del cliente). **Se mantiene** hasta que exista un reemplazo.
- No cubre al hijo con datos móviles ni con WiFi ajeno, ni distingue apps ni tiempo de pantalla.
- La app de MegaFamilia (`/var/www/megafamilia-rn`, repo aparte) es multiplataforma (`parental_devices.os` = android|ios) y hoy no tiene control del dispositivo.

## 2. Opciones comparadas

| | A. App propia (Device Admin / VPN local / MDM) | B. Solución existente (Family Link, Screen Time, Qustodio…) | C. Solo red (DNS/perfiles por dispositivo) |
|---|---|---|---|
| Cobertura en el teléfono | Alta en Android; en iOS muy limitada (Apple no permite control profundo a apps de terceros salvo Screen Time API con entitlement) | Completa (es nativa del sistema) | Solo dentro de la red Meganet |
| Costo inicial | Alto (desarrollo Android + iOS, QA por fabricante) | Bajo (guía en Mi Meganet) o medio si es reseller | Bajo (infra ISP existente) |
| Mantenimiento | Continuo (cada versión de Android rompe permisos) | Ninguno propio | Bajo |
| Políticas de Google Play | Riesgo alto: apps de control parental deben declararse como tal, usar permisos sensibles (BIND_DEVICE_ADMIN, accesibilidad, VPNService, QUERY_ALL_PACKAGES) con formulario de declaración y revisión; rechazos frecuentes | No aplica | No aplica |
| Privacidad de menores | Máxima responsabilidad propia (datos del menor, aviso de privacidad, LFPDPPP) | La asume el tercero | Mínima: no se guarda historial |
| Integración con facturación/portal | Total | Poca (enlace/guía; reseller requiere convenio) | Total |
| Reversibilidad | Difícil | Fácil | Fácil |

## 3. Recomendación
**Escalonada, de menor a mayor compromiso (todo reversible hasta la fase 3):**
1. **Fase 1 — Red (C):** mantener y mejorar el bloqueo por red; pasar de IP a filtrado por perfil/dispositivo cuando sea viable. Sin historial de navegación del menor.
2. **Fase 2 — Guía a solución existente (B):** en Mi Meganet, tutorial para activar Family Link (Android) / Screen Time (iOS) vinculado al plan MegaFamilia; sin convenio comercial al inicio. Piloto gratis y decidir precio con datos de uso.
3. **Fase 3 — App propia (A):** solo si el piloto muestra demanda y hay presupuesto; limitada a Android, y solo después de revisar la política de Google Play para control parental. No se recomienda iniciarla ahora.

Alineado con las decisiones por omisión ya registradas en el item: q1 = solo red (recomendada), q2 = piloto gratis, q3 = reglas y horarios sin registrar historial de navegación del menor.

## 4. Pregunta para Irving
¿Confirmas el camino escalonado (red → guía a Family Link/Screen Time → app propia solo si hay demanda), y que **no** se desarrolle app propia en esta etapa? El bloqueo por IP sigue activo hasta que la Fase 1 o 2 lo reemplace.

## 5. Fuera de alcance
Publicar en tiendas, escribir código en `megafamilia-rn`, tocar precios/facturación (Medussa) o retirar el bloqueo por IP.
