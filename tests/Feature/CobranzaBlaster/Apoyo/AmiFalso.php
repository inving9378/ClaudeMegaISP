<?php

namespace Tests\Feature\CobranzaBlaster\Apoyo;

use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;

/**
 * AMI de mentira (12-dic): nada llega a Asterisk. Anota a quién marca y qué se le preguntó; lo que
 * contesta se configura en cada prueba.
 */
class AmiFalso extends AmiConnectionService
{
    /** @var int[] llamadas que se marcaron */
    public array $marcadas = [];

    /** @var array<int, array<string, mixed>> lo que se le pasó a cada originate */
    public array $ordenes = [];

    public int $preguntas = 0;

    /** @var float[] la espera (segundos) con que se conectó cada vez */
    public array $esperas = [];

    public bool $conecta = true;

    public bool $conectado = false;

    /** @var array<int, array{uniqueid: string, linkedid: ?string, estado: string}>|null lo que dice de los canales vivos */
    public ?array $canales = [];

    /** @var \Closure|null (int $llamadaId, string $channelId, AmiFalso $ami): array — lo que regresa cada originate */
    public ?\Closure $alMarcar = null;

    /** @var \Closure|null (AmiFalso $ami): void — lo que pasa en la central justo cuando se le pregunta */
    public ?\Closure $alPreguntar = null;

    public function __construct()
    {
    }

    public function connect(bool $eventos = true): bool
    {
        $this->esperas[] = $this->espera;
        $this->conectado = $this->conecta;

        return $this->conecta;
    }

    public function isConnected(): bool
    {
        return $this->conectado;
    }

    public function disconnect(): void
    {
        $this->conectado = false;
    }

    public function originate(string $telefono, string $audioPath, int $llamadaId, string $clienteNombre, ?string $channelId = null, array $variables = []): array
    {
        $this->marcadas[] = $llamadaId;
        $this->ordenes[] = compact('telefono', 'audioPath', 'llamadaId', 'clienteNombre', 'channelId', 'variables');

        return $this->alMarcar
            ? ($this->alMarcar)($llamadaId, (string) $channelId, $this)
            : ['success' => true, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba-0001', 'uniqueid' => $channelId];
    }

    public function canalesVivos(): ?array
    {
        $this->preguntas++;
        if ($this->alPreguntar) {
            ($this->alPreguntar)($this);
        }

        return $this->conectado ? $this->canales : null;
    }
}
