# CONTEXTO MEGAISP — §6. PERSONAS

> Sección del mapa técnico que antes vivía en `CONTEXTO-MEGAISP.md` (dividido el 2026-11-12, #1372, sin cambiar el
> texto). Si algo aquí contradice el código, el código gana: corregirlo aquí. Índice: `CONTEXTO-MEGAISP.md`.

## 6. PERSONAS

- **Irving:** dueño/arquitecto. Decide en el chat, CC ejecuta. Valida por screenshot.
  No programador; muy visual. Prefiere tablas y realismo honesto.
- **Diana:** mostrador/recepción. Tiene `payments_capture_manage`, NO `conciliacion.manage`.
- **Tere:** contadora. Maneja la cola de conciliación (referida como "revisión humana").
- **Isaac:** técnico de campo (usa Scheduling a diario).
- **Carlos, Yasmani:** devs part-time. Carlos tiene SSH a prod y ha parchado prod sin
  commitear (origen del #126). Irving maneja la comunicación con el equipo él mismo.
- **Distinción clave:** MegaISP/Medussa base = el co-owner/programador conoce. Módulos
  addon nuevos (MegaFamilia, Cobranza, OLT, Flotas, Talento, conciliación) = trabajo de
  Irving + Claude; NO asumir que el co-owner los conoce cuando surge un bug.
