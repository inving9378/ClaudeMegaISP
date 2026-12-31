# Contrato — Portal de Pago (`addon-portal-pago`)

Item de roadmap #3912. Fija lo que el módulo `App\Modules\Addons\PortalPago`
expone y consume, para que un refactor en otro módulo no lo rompa sin darse cuenta.
Código en `app/Modules/Addons/PortalPago/`; declaración en su `module.json`.

## Qué es (y qué NO es)

Cobro por transferencia SPEI: el cliente recibe una liga única, transfiere a una CLABE
de Meganet, reporta la clave de rastreo y el sistema valida el CEP en Banxico y concilia
la factura. Lo que no cuadra cae en la bandeja de revisión manual.

**No es** `App\Modules\Addons\PortalCliente\Controllers\PortalPagoController`: ese
controlador pertenece al módulo **PortalCliente** y cobra con **OpenPay** (tarjeta), con su
propio webhook (`OpenpayWebhookController`). Comparten solo la palabra «pago»; no
comparten rutas, modelos ni servicios. Cualquier cambio en uno no debe tocar el otro.

## Qué expone

### Rutas públicas por token (sin login) — `routes.php`

Prefijo `/f`, middleware `web` + `throttle:10,1` (10 por minuto por IP):

| Método | Ruta | Para qué |
|---|---|---|
| GET | `/f/{token}` | Página de pago (factura + CLABE) |
| POST | `/f/{token}/reportar` | El cliente reporta la clave de rastreo |
| GET | `/f/{token}/estado` | Estado del reporte de pago |

Controlador: `Controllers/PublicPagoController`. No hay `auth`: el token de la liga es la
única credencial, así que debe seguir siendo no adivinable y de vida limitada.

### Rutas de administración (web + auth)

Pantallas `/pagos`, `/pagos/conciliacion`, `/pagos/cuentas`, `/pagos/links`,
`/pagos/comprobante/{report}` y API JSON bajo `/api/pagos/*`, cada una tras su permiso
(`pagos.view`, `pagos.conciliar`, `pagos.cuentas.manage`, `pagos.links.manage`).
La lista completa está en `module.json → api_endpoints`.

### Evento que dispara

`App\Events\InvoicePaid` (UN solo argumento: la `ClientInvoice` pagada), lanzado por
`Services/ConciliacionService::conciliar()` al conciliar. Lo escucha
`Listeners\Referrals\HandleInvoicePaid` (comisiones de Embajadores) y
`AccumulateClientThreshold`. `Payments\Services\PaymentApplicationService` lo dispara
también por su cuenta (conciliación WhatsApp): el evento es compartido, no exclusivo.

### Comando

`pagos:enviar-recurrentes` (`Commands/EnviarRecurrentesCommand`), gateado por
`PAGOS_RECURRENTES_CRON_ENABLED`; solo genera ligas, no cobra.

## Qué consume

- `App\Models\ClientInvoice` — la factura que se cobra y que `conciliar()` marca como
  pagada (`estado`, `payment_date` en formato legacy `DD/MM/YYYY`, CSV `payment`).
- `App\Models\Payment` — se crea en `conciliar()`, polimórfico a `Client` (no a la factura);
  eso dispara la cadena de observers de reactivación.
- `App\Models\User::systemBot()` (usuario MEGAISP) — `add_by` del `Payment`; si no existe,
  cae a `0` (sin FK).
- `App\Services\Finance\Invoice\InvoiceMirrorService::mirrorPaid()` — espejo best-effort
  (dual-write #721); no debe afectar el cobro.
- **Banxico (CEP)** — `Services/Cep/BanxicoCepDriver`, vía `CepValidatorService`; modo
  según `config('pagos.cep_mode')` (default `hybrid`). Una caída o respuesta vacía es
  «inconcluso» y va a revisión humana, nunca se concilia sola.
- `config('pagos.payment_method_id')` — método de pago con el que se registra el `Payment`.

## Reglas que no se rompen

1. `InvoicePaid` lleva un solo argumento.
2. Conciliar es una transacción: `Payment` + factura + evento + espejo + cierre de la liga.
3. Sin CEP encontrado y liquidado no hay conciliación automática.
