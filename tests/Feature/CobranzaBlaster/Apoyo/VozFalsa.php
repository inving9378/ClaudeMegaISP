<?php

namespace Tests\Feature\CobranzaBlaster\Apoyo;

use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;

/** Voz de mentira (12-dic): no genera ni borra archivos. Con $falla = true no hay voz. */
class VozFalsa extends CobranzaTtsService
{
    public bool $falla = false;

    public function __construct()
    {
    }

    public function generateAudioCached(string $slot, string $texto, array $voz = []): string
    {
        return $this->falla ? '' : 'cobranza/prueba';
    }

    public function generateAudio(int $llamadaId, string $texto, array $voz = []): string
    {
        return $this->falla ? '' : 'cobranza/prueba';
    }

    public function limpiarAudiosViejos(int $dias = 3): void
    {
    }

    public function ultimoError(): ?string
    {
        return $this->falla ? 'Voz de prueba apagada.' : null;
    }
}
