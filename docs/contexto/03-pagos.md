# CONTEXTO MEGAISP — §3. SISTEMA DE PAGOS (mapa detallado — lo más re-investigado)

> Sección del mapa técnico que antes vivía en `CONTEXTO-MEGAISP.md` (dividido el 2026-11-12, #1372, sin cambiar el
> texto). Si algo aquí contradice el código, el código gana: corregirlo aquí. Índice: `CONTEXTO-MEGAISP.md`.

## 3. SISTEMA DE PAGOS (mapa detallado — lo más re-investigado)

### 3.1 Los dos motores de aplicación de pago

| Motor | Entry point | Qué hace | paymentable |
|---|---|---|---|
| **Mostrador clásico** | `ClientPaymentController::store` → `Client::clientCreatePayment()` (ClientTrait) | `$this->payments()->create()`; además llama `InvoiceService::updateProformaInvoicePendingDespuesDeUnPago()` en el controller | `Client` |
| **Motor unificado** | `PaymentApplicationService::applyPayment()` | Antes: `matchPendingInvoice()`. Ahora (fix #191): fuerza `Client` | `Client` |

### 3.2 La cadena contable correcta (la que SÍ deja rastro)

```
payments()->create(paymentable=Client)
  → PaymentObserver::created  (mapa PAYMENTTABLE_TYPE: SOLO App\Models\Client y
                               App\Modules\Core\Clientes\Models\Client → PaymentClientJob)
  → PaymentClientJob::created:
      · updateClientBalance (+crédito)
      · addTransaction (asiento en ledger `transactions`)
      · ClientBillingService::billing → actionBilling → RectifyBalanceAndCreateTransaction
        (cobra servicios activos desde el saldo, debita) + setNewFechaCorteForClient
        (avanza corte) + $client->activarCliente() (reactiva si suspendido)
```

- **CLAVE:** `paymentable=ClientInvoice` NO está en el mapa del observer → un pago así
  NO dispara el job → NO abona balance, NO deja transacción = **pago desregistrado.**
  (Ése fue el bug del caso 7500.)

### 3.3 "La cuenta jala el saldo y cubre la deuda" — mecanismo confirmado

- El saldado de deuda operativa NO lo hace el pago directamente. Lo hace el ciclo de
  billing (`ClientBillingService::billing`) disparado en CADA pago por `PaymentClientJob`,
  + el cron diario de billing (Kernel ~03:00).
- Opera sobre balance → cobro de servicios → avance de corte. NO voltea la fila de
  proforma (`invoices.status`) a "paid" — eso solo lo hace el path de mostrador
  (`updateProforma`, que matchea por `payment_period`).
- Por eso una proforma puede quedar en `draft` aunque el periodo esté pagado
  operativamente: es cosmética del **sistema dual de facturas** (deuda técnica #159:
  `invoices` proforma vs `client_invoices` legacy). NO es deuda viva.

### 3.4 BUG #191 (matchPendingInvoice) — ARREGLADO en DEV

- **Causa:** `matchPendingInvoice` matcheaba factura con estado `LIKE 'Pagar%'` Y
  `total == monto` exacto, tomando la más antigua del pool `'Pagar (del saldo de la
  cuenta)'` (~40k facturas ya cubiertas por saldo, estado TERMINAL, NO deuda viva).
  Al matchear escribía `paymentable=ClientInvoice` → pago desregistrado.
- **Fix (opción A):** `applyPayment` fuerza `paymentable=Client` SIEMPRE. Los 3 callers
  quedan alineados al path que abona balance. `matchPendingInvoice` se dejó INTACTO
  pero DESCONECTADO (0 llamadas), con comentario del bug.
- **Validado en DEV:** los 3 callers dejan transacción de crédito + abonan balance +
  visibles en pestaña Pagos. Daño en PROD = 0 (verificado ambas BD, ambas firmas del bug).
- **Estado:** #191 done en dev. NO desplegado a prod (bloqueado por #126, ver §5).

### 3.5 Los 3 callers de applyPayment

| Caller | Archivo | add_by | Vía / notas |
|---|---|---|---|
| Conciliación WhatsApp | `PaymentFromSessionService::apply` | MEGAISP (4844) | comment "Pago por WhatsApp (conciliación IA…)", método Transferencia |
| SPEI/OpenPay webhook | `SpeiWebhookController` | ⚠️ cae en Admin (1) vía `resolveSystemUserId` (busca rol SUPER_ADMIN inexistente) — **debe ser MEGAISP; fix de 1 línea pendiente** | comment "Pago openpay (tx:…)"; inactivo en prod |
| Captura-pago mostrador | `ManualPaymentController` (`/finanzas/captura-pago`) | `auth()->id()` (staff real: Diana 3, Ariana 4122) | comment "Pago capturado en mostrador"; pantalla nueva Fase Pagos 2b |

- La vía NO tiene columna propia (`provider`/`channel`): se codifica en `comment` +
  `add_by` + `payment_method_id`. Deuda de forma opcional: persistir la vía en columna
  para filtrar sin LIKE sobre texto.
- Historial de pagos: `ClientPaymentDatatableHelper`. MEGAISP se pinta color cian.
  Filtra por `paymentable_id = clientId` (por eso un pago `ClientInvoice` era invisible).

### 3.6 Conciliación de pagos por WhatsApp con IA

- Flujo: cliente manda comprobante por WhatsApp → IA lo lee → identifica (MEG / ID /
  nombre+calle) → cae a la cola como **propuesto** → humano confirma → se aplica.
- **Identidad:** MEG es la clave fuerte. NO teléfono (un cliente manda el comprobante
  del vecino). Terminología genérica ("revisión humana"), no nombres de personas.
- **Cola:** `/finanzas/conciliacion-cola`. Permiso `conciliacion.manage` (id 725), a
  super-administrator + DESARROLLADOR. Pestañas: Propuestos / Escalados / Verificación /
  Historial. Icono de pago (no campana), polling 45s.
- **Config:** `/finanzas/conciliacion-config`, solo super-administrator. Persiste en
  tabla `conciliation_settings`. 4 flags: `wa_conciliation` (master), `wa_autorespond`,
  `auto_apply_enabled` ("mueve dinero"), `id_cliente_auto_apply` ("mueve dinero").
  En DEV: master+autorespond ON, auto_apply+id_cliente **OFF** → todo cae a la cola.
- **Respeto del flag:** los checks de auto-apply están gateados por
  `$automatic = ($confirmedBy === null)`. Confirm manual pasa usuario → salta checks
  (decisión humana). NO hay path automático que aplique sin checar el flag. ✅
- **Propuesto NO toca balance.** El payment ni existe hasta que se confirma
  (`applyConfirmed` → `apply` → `applyPayment`). El saldado de deuda pasa al confirmar,
  no al proponer.
- Plan completo del proyecto: `plan-conciliacion-whatsapp-ia.md`.
