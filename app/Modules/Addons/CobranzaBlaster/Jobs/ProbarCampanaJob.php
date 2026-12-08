<?php

namespace App\Modules\Addons\CobranzaBlaster\Jobs;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaEvento;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sandbox (4-dic, pedido de Irving): marca YA a clientes de prueba con el mensaje y la voz de una
 * campaña, sin su horario ni sus fechas y aunque sea un borrador. Los clientes de prueba no son
 * clientes (no tienen ficha): el nombre, el saldo y el número de cliente de las variables son los
 * suyos. Un solo intento por llamada; no cuentan en la campaña ni en el Dashboard.
 *
 * Mismo camino que el marcador (voz → fila «marcando» → Originate → bitácora), con el mismo
 * candado: nunca marcan a la vez y comparten el tope de canales de la troncal.
 */
class ProbarCampanaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $maxExceptions = 1;

    /** @param int[] $llamadaIds las llamadas de prueba ya creadas (pendientes) */
    public function __construct(public int $campanaId, public array $llamadaIds)
    {
        $this->onQueue('cobranza');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('blaster'))->shared()->releaseAfter(15)->expireAfter(180)];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(4);
    }

    public function handle(AmiConnectionService $ami, CobranzaTtsService $tts): void
    {
        $llamadas = CobranzaLlamada::whereIn('id', $this->llamadaIds)->where('prueba', true)
            ->where('estado', 'pendiente')->with('sandboxContacto')->orderBy('id')->get();
        if ($llamadas->isEmpty()) {
            return;
        }

        $campana = CobranzaCampana::find($this->campanaId);
        if (! $campana) {
            $this->fallan($llamadas, 'La campaña se eliminó.');
            return;
        }

        $config = VoipConfiguracion::first();
        if ($config?->estado !== 'activa') {
            $this->fallan($llamadas, 'La troncal de Campañas/Blaster no está aplicada (Config. VoIP).');
            return;
        }
        if (trim((string) $config->callerid_nombre) === '' && trim((string) $config->callerid_numero) === '') {
            $this->fallan($llamadas, 'Falta el identificador de llamada (Config. VoIP).');
            return;
        }

        // Los canales de la troncal son los mismos del marcador: si no caben todas, las demás esperan.
        $tope = (int) ($campana->max_canales_simultaneos ?: config('cobranza.canales_por_defecto', 10));
        $lote = max(0, $tope - CobranzaLlamada::where('estado', 'marcando')->count());
        if ($lote === 0) {
            $this->release(20);
            return;
        }
        $quedan = $llamadas->slice($lote);
        $llamadas = $llamadas->take($lote);

        $voz = $campana->opcionesVoz();
        $nota = $campana->hablaLaNota() ? $campana->notas : null;
        $audioComun = null;
        if (! $campana->solo_deudores) {
            $audioComun = $tts->generateAudioCached('campana_' . $campana->id, (string) ($nota ?? $campana->audio_mensaje), $voz);
            if ($audioComun === '') {
                $this->fallan($llamadas->merge($quedan), self::motivoSinVoz('de la campaña', $tts->ultimoError()));
                return;
            }
        }

        // El conmutador de la campaña (6-dic): la prueba lo trae igual que una llamada de verdad.
        $conmutador = app(ConmutadorCampana::class)->paraLlamar($campana->conmutador, $tts, $voz);
        if (! $conmutador['ok']) {
            $this->fallan($llamadas->merge($quedan), $conmutador['error']);
            return;
        }
        if ($conmutador['variables']) {
            app(ConmutadorCampana::class)->asegurarPlan();
        }

        if (! $ami->connect(false)) {
            $this->fallan($llamadas->merge($quedan), 'No se pudo conectar con la central (AMI).');
            return;
        }

        foreach ($llamadas as $llamada) {
            $contacto = $llamada->sandboxContacto;
            $nombre = $contacto?->nombre ?? 'Cliente de prueba';

            if ($campana->solo_deudores) {
                $audioPath = $tts->generateAudio($llamada->id, $tts->textoCobranza(
                    $nota,
                    $nombre,
                    (float) $llamada->monto_vencido,
                    CobranzaTtsService::fechaParaVoz($campana->fecha_fin),
                    (string) ($contacto?->numero_cliente ?: ($contacto?->id ?? $llamada->id))
                ), $voz);
                if ($audioPath === '') {
                    $this->fallan(collect([$llamada]), self::motivoSinVoz('de esta llamada', $tts->ultimoError()));
                    continue;
                }
            } else {
                $audioPath = $audioComun;
            }

            if (! $ami->isConnected()) {
                $this->fallan(collect([$llamada]), 'Se perdió la conexión con la central.');
                continue;
            }

            $uniqueid = 'cob-' . $llamada->id . '-' . time();
            $tomada = CobranzaLlamada::whereKey($llamada->id)->where('estado', 'pendiente')->update([
                'estado' => 'marcando', 'ultimo_intento_at' => now(), 'intentos' => 1, 'ami_uniqueid' => $uniqueid,
            ]);
            if ($tomada === 0) {
                continue;
            }

            try {
                $result = $ami->originate($llamada->telefono, $audioPath, $llamada->id, $nombre, $uniqueid, $conmutador['variables']);
            } catch (\Throwable $e) {
                $result = ['success' => false, 'error' => $e->getMessage()];
            }

            CobranzaLlamada::whereKey($llamada->id)->update($result['success']
                ? ['ami_channel' => $result['channel'] ?? null]
                : ['estado' => 'fallida', 'ami_channel' => $result['channel'] ?? null]);

            CobranzaLlamadaEvento::create([
                'llamada_id'  => $llamada->id,
                'evento'      => 'Originate',
                'payload'     => $result + ['prueba' => true],
                'ocurrido_at' => now(),
            ]);
        }

        $ami->disconnect();

        if ($quedan->isNotEmpty()) {
            $this->release(20);   // las que no cupieron en los canales, en la siguiente vuelta
        }
    }

    /**
     * «No se pudo generar la voz …» y por qué, si se sabe (4-dic: antes el porqué, p. ej. que falta
     * la carpeta de audios, solo quedaba en el log y en el Sandbox no se sabía qué hacer).
     */
    public static function motivoSinVoz(string $de, ?string $detalle): string
    {
        $detalle = trim((string) $detalle);

        return "No se pudo generar la voz {$de}." . ($detalle !== '' ? ' ' . $detalle : '');
    }

    /** No salieron: quedan «fallida» con el motivo en su bitácora (el Sandbox lo muestra). */
    private function fallan($llamadas, string $motivo): void
    {
        foreach ($llamadas as $llamada) {
            CobranzaLlamada::whereKey($llamada->id)->whereIn('estado', ['pendiente', 'marcando'])
                ->update(['estado' => 'fallida', 'ultimo_intento_at' => now()]);
            CobranzaLlamadaEvento::create([
                'llamada_id'  => $llamada->id,
                'evento'      => 'Originate',
                'payload'     => ['success' => false, 'error' => $motivo, 'prueba' => true],
                'ocurrido_at' => now(),
            ]);
        }
        Log::warning("Sandbox: {$llamadas->count()} llamada(s) de prueba de la campaña #{$this->campanaId} no salieron: {$motivo}");
    }
}
