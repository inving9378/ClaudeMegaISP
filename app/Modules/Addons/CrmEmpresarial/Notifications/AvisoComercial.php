<?php

namespace App\Modules\Addons\CrmEmpresarial\Notifications;

use Illuminate\Notifications\Notification;

/** Aviso interno (canal database) al responsable de un expediente/propuesta. Item #567. */
class AvisoComercial extends Notification
{
    public function __construct(private string $aviso, private string $mensaje, private array $extra = []) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return ['modulo' => 'crm-empresarial', 'aviso' => $this->aviso, 'mensaje' => $this->mensaje] + $this->extra;
    }
}
