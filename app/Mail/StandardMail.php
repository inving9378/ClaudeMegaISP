<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class StandardMail extends Mailable
{
    use Queueable, SerializesModels;

    public $emailProps;

    public function __construct($emailProps)
    {
        $this->emailProps = $emailProps;
    }

    public function build()
    {
        // EmailConfigService::getEmailProps() arma 'subject' y Domiciliación/MonitoreoOficial pasan
        // 'title'. Antes solo se leía 'title': todo lo que venía por getEmailProps() (Enviar factura,
        // app:send-all-emails-command, Mensajes) salía con «Notificación» (item #486).
        $asunto = trim((string) ($this->emailProps['title'] ?? $this->emailProps['subject'] ?? ''));
        $mail = $this->from(config('mail.from.address'), config('mail.from.name'))
            ->subject($asunto !== '' ? $asunto : 'Notificación')
            ->view('emails.custom', ['htmlContent' => $this->emailProps['body']]);

        if (!empty($this->emailProps['to'])) {
            $toRecipients = is_array($this->emailProps['to']) ? $this->emailProps['to'] : [$this->emailProps['to']];
            $mail->to($toRecipients);
        }

        if (!empty($this->emailProps['cc'])) {
            $mail->cc($this->listaDeCorreos($this->emailProps['cc']));
        }

        // Copia oculta (#2358): el «Correo electrónico CCO» de Configuración no debe verlo el cliente.
        if (!empty($this->emailProps['bcc'])) {
            $mail->bcc($this->listaDeCorreos($this->emailProps['bcc']));
        }

        // Adjuntos opcionales (item #480: la Prefactura en PDF del botón «Enviar»). Viajan en
        // base64 porque StandardNotification va por cola y el payload del job es JSON.
        foreach ($this->emailProps['attachments'] ?? [] as $adjunto) {
            if (empty($adjunto['data']) || empty($adjunto['name'])) {
                continue;
            }
            $mail->attachData(base64_decode($adjunto['data']), $adjunto['name'], [
                'mime' => $adjunto['mime'] ?? 'application/octet-stream',
            ]);
        }

        // FAC-05: liga el correo con la evidencia de sus PDFs (MarcarEvidenciaAceptada).
        if (!empty($this->emailProps['evidencias'])) {
            $valor = \App\Services\Finance\Billing\EvidenciaDocumentoService::valorCabecera((array) $this->emailProps['evidencias']);
            $mail->withSymfonyMessage(fn ($m) => $m->getHeaders()->addTextHeader(
                \App\Services\Finance\Billing\EvidenciaDocumentoService::CABECERA, $valor
            ));
        }

        return $mail;
    }

    /** «a@x.com, b@y.com» o arreglo → arreglo sin vacíos (una coma de sobra rompía el envío). */
    private function listaDeCorreos($valor): array
    {
        $lista = is_array($valor) ? $valor : explode(',', (string) $valor);

        return array_values(array_filter(array_map('trim', $lista), fn ($c) => $c !== ''));
    }
}
