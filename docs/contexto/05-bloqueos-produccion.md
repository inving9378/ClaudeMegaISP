# CONTEXTO MEGAISP — §5. BLOQUEOS ABIERTOS DE PRODUCCIÓN (críticos)

> Sección del mapa técnico que antes vivía en `CONTEXTO-MEGAISP.md` (dividido el 2026-11-12, #1372, sin cambiar el
> texto). Si algo aquí contradice el código, el código gana: corregirlo aquí. Índice: `CONTEXTO-MEGAISP.md`.

## 5. BLOQUEOS ABIERTOS DE PRODUCCIÓN (críticos)

- **#126 — Divergencia dev/prod sin commitear (portero del deploy):** Carlos parchó
  prod directo, NO en git:
  - `.env` prod: `QUEUE_CONNECTION=sync` (para que `PaymentClientJob` corra inmediato).
  - Usuario MySQL prod: privilegio `TRIGGER` (triggers de pago corren por detrás).
  - **RIESGO:** si se reinstala `.env` o se recrea el usuario MySQL, revive el bug de
    cobros — y el fix de conciliación DEPENDE de `QUEUE_CONNECTION=sync`. Item #176
    trackea documentar esto. **Antes de cualquier deploy: verificar que sigue vivo.**
- **Backup cron no corre en prod** (estuvo 12+ días sin correr al descubrirse).
- Al desplegar: correr `FinanceDatatableModulesSeeder`, setear `CLAUDE_MODEL` + API key
  en `.env` de prod, y `crm:purge-orphan-documents` (con `--dry-run` primero).
