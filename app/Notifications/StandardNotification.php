<?php
namespace App\Notifications;

use App\Modules\Addons\Hub\Services\Correo;
use App\Mail\StandardMail;
use Illuminate\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class StandardNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $model;
    protected $via;
    protected $emailProps;

    public function __construct($model, $via = ['database'], $emailProps = null)
    {
        $this->model = $model;
        $this->via = $via;
        $this->emailProps = $emailProps;
    }

    public function via($notifiable)
    {
        return $this->afterCommit()->via;
    }

    public function toMail($notifiable)
    {
        // Con una cuenta asignada en Integraciones → Módulos de servicios se usa
        // esa; si no, la de Configuración → Correo, como siempre.
        $mailer = Correo::nombreMailer('facturacion.correos_sistema');
        if (!$mailer) {
            \App\Modules\Core\Configuracion\Services\EmailConfigService::setMailConfig();
            return (new StandardMail($this->emailProps))->build();
        }

        $mail = new StandardMail($this->emailProps);
        if ($remitente = Correo::remitente('facturacion.correos_sistema')) {
            $mail->from($remitente['address'], $remitente['name']);
        }
        return $mail->build()->mailer($mailer);
    }

    /**
     * La cola agotó los intentos del correo (#2358): la evidencia del PDF (FAC-05) queda «fallido» en vez
     * de quedarse para siempre en «encolado», y si era una factura queda en la bitácora de la ficha que NO
     * salió (al encolar ya se había marcado enviada).
     */
    public function failed(\Throwable $e): void
    {
        if (! in_array('mail', (array) $this->via, true)) {
            return;
        }
        $error = mb_substr($e->getMessage(), 0, 300);
        $ids = (array) ($this->emailProps['evidencias'] ?? []);
        if ($ids) {
            app(\App\Services\Finance\Billing\EvidenciaDocumentoService::class)->marcarFallido($ids, $e->getMessage());
        }
        \Illuminate\Support\Facades\Log::error('[correo] No salió tras los reintentos: ' . $error, [
            'asunto' => $this->emailProps['subject'] ?? $this->emailProps['title'] ?? null,
        ]);

        if ($this->model instanceof \App\Models\Invoice) {
            $factura = $this->model;
            try {
                activity('facturacion-envios')->performedOn($factura)
                    ->withProperties(['invoice_id' => $factura->id, 'destinatario' => $this->emailProps['to'] ?? null, 'error' => $error])
                    ->tap(function ($actividad) use ($factura) {
                        $actividad->client_id = $factura->client_id;
                    })
                    ->log("No salió el correo de la factura {$factura->number}: el servidor de correo lo rechazó tras los reintentos");
            } catch (\Throwable $x) {
                \Illuminate\Support\Facades\Log::warning('[correo] No se pudo anotar en la bitácora de la ficha: ' . $x->getMessage());
            }
        }
    }

    public function toDatabase($notifiable)
    {
        return [
            'id' => $this->model->id ?? null,
            'type' => get_class($this->model),
            'attributes' => method_exists($this->model, 'toArray') ? $this->model->toArray() : [],
        ];
    }
}