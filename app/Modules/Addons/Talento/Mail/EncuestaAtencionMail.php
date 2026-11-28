<?php

namespace App\Modules\Addons\Talento\Mail;

use Carbon\Carbon;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;

/** Correo al cliente con la liga de la encuesta de atención (23-nov-2026). Ver EncuestaAtencionService. */
class EncuestaAtencionMail extends Mailable
{
    public function __construct(
        public string $nombre,
        public string $tema,
        public Carbon $fecha,
        public string $liga,
    ) {}

    public function build(): static
    {
        $empresa = DB::table('company_information')->value('company_name') ?: config('app.name');

        return $this->from(config('mail.from.address'), config('mail.from.name'))
            ->subject("¿Cómo te atendimos? — {$empresa}")
            ->view('addon-talento::encuesta.correo', ['empresa' => $empresa]);
    }
}
