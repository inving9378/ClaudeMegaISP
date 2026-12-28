<?php

namespace App\Modules\Addons\CobranzaBlaster\Jobs;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaEvento;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana;
use App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada;
use App\Modules\Core\Voice\HistorialSip;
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

        // 11-dic (auditoría): con el add-on apagado no se marca, tampoco desde el Sandbox.
        if (! BlastCampanaJob::addonEncendido()) {
            $this->fallan($llamadas, 'Campañas/Blaster está apagado en Módulos.');
            return;
        }

        $campana = CobranzaCampana::find($this->campanaId);
        if (! $campana) {
            $this->fallan($llamadas, 'La campaña se eliminó.');
            return;
        }

        $config = VoipConfiguracion::first();
        if ($motivo = VoipConfiguracion::motivoSinLinea($config)) {
            $this->fallan($llamadas, $motivo);
            return;
        }
        if (\App\Modules\Core\Voice\TextoAsterisk::callerId($config->callerid_nombre, $config->callerid_numero) === null) {
            $this->fallan($llamadas, 'Falta el identificador de llamada (Config. VoIP).');
            return;
        }

        // Los canales de la troncal son los mismos del marcador: si no caben todas, las demás esperan.
        // 12-dic: se cuentan igual que en el marcador (también las contestadas que siguen en la línea).
        $tope = (int) ($campana->max_canales_simultaneos ?: config('cobranza.canales_por_defecto', 10));
        $lote = max(0, $tope - CobranzaLlamada::canalesEnUso());
        if ($lote === 0) {
            $this->release(20);
            return;
        }
        $quedan = $llamadas->slice($lote);
        $llamadas = $llamadas->take($lote);

        $voz = $campana->opcionesVoz();
        $nota = $campana->hablaLaNota() ? $campana->notas : null;
        // «Calificación de atención» (25-dic): suena igual que a un cliente, con un nombre de ejemplo. La nota sale en el
        // Sandbox y no cuenta para nadie (no hay encuesta).
        $calificacion = $campana->esCalificacion() ? app(CalificacionAtencion::class) : null;
        $audioComun = null;
        if (! $campana->solo_deudores && ! $calificacion) {
            $audioComun = $tts->generateAudioCached('campana_' . $campana->id, (string) ($nota ?? $campana->audio_mensaje), $voz);
            if ($audioComun === '') {
                $this->fallan($llamadas->merge($quedan), self::motivoSinVoz('de la campaña', $tts->ultimoError()));
                return;
            }
        }

        // El conmutador de la campaña (6-dic): la prueba lo trae igual que una llamada de verdad.
        $conmutador = $calificacion ? $calificacion->paraLlamar($tts, $voz)
            : app(ConmutadorCampana::class)->paraLlamar($campana->conmutador, $tts, $voz);
        if (! $conmutador['ok']) {
            $this->fallan($llamadas->merge($quedan), $conmutador['error']);
            return;
        }
        if ($calificacion) {
            if (! $calificacion->planListo()) {
                $this->fallan($llamadas->merge($quedan), 'La central no tiene el plan que guarda la calificación. Lo deja «Instalar dependencias» de VoIP.');
                return;
            }
        } elseif ($conmutador['variables']) {
            app(ConmutadorCampana::class)->asegurarPlan();
        }

        if (! $ami->connect(false)) {
            $this->fallan($llamadas->merge($quedan), 'No se pudo conectar con la central (AMI).');
            return;
        }

        // 21-dic: la conversación con el proveedor se graba sola en cada prueba y se guarda al terminar cada llamada
        // (RegistroLlamada::guardarPendientes): es donde se ve por qué rechazó una llamada. Si la central no deja,
        // se llama igual. La prueba se anota antes de marcar: si esto se corta a medio lote, igual guarda y apaga.
        $quien = 'sandbox-' . $llamadas->first()->id;
        $grabo = rescue(function () use ($quien) {
            app(HistorialSip::class)->usar($quien, RegistroLlamada::SEGUNDOS_GRABANDO);

            return true;
        }, false, false);
        rescue(fn () => RegistroLlamada::esperar($llamadas->pluck('id')->all(), $quien, time(), $grabo));
        // Con worker, guarda en cuanto terminen aunque nadie vea la pantalla. Con la cola «sync» correría aquí, antes de
        // marcar: no guardaría nada de esta prueba y un error de una anterior detendría esta. Ahí guardan la pantalla y el cron.
        if (! app('queue')->connection() instanceof \Illuminate\Queue\SyncQueue) {
            rescue(fn () => GuardarRegistroPruebaJob::dispatch(time()));
        }

        foreach ($llamadas as $llamada) {
            $contacto = $llamada->sandboxContacto;
            $nombre = $contacto?->nombre ?? 'Cliente de prueba';

            if ($calificacion) {
                $audioPath = $calificacion->audioDePrueba($nota, $nombre, $tts, $voz);
                if ($audioPath === '') {
                    $this->fallan(collect([$llamada]), self::motivoSinVoz('de esta llamada', $tts->ultimoError()));
                    continue;
                }
            } elseif ($campana->solo_deudores) {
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
            // 14-dic (revisión): o el add-on se pudo apagar en Módulos mientras se armaban los audios.
            if (! BlastCampanaJob::addonEncendido()) {
                $this->fallan(collect([$llamada]), 'Campañas/Blaster está apagado en Módulos.');
                continue;
            }
            // 11-dic: la línea se pudo desactivar mientras se armaban los audios.
            if ($motivo = VoipConfiguracion::motivoSinLinea(VoipConfiguracion::find($config->id))) {
                $this->fallan(collect([$llamada]), $motivo);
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
                $result = ['success' => false, 'enviada' => null, 'respondio' => null, 'error' => $e->getMessage()];
            }

            // 14-dic: como en el marcador. Sin respuesta de la central la llamada pudo salir: se queda «marcando»
            // con su uniqueid y la resuelve el CDR o la central (recuperarSinNoticias, también desde esta pantalla).
            // Antes quedaba «fallida» aunque al teléfono le hubiera sonado.
            $seSabe = BlastCampanaJob::queSeSabeDeLaOrden($result);
            if ($seSabe !== 'sin_saber') {
                CobranzaLlamada::whereKey($llamada->id)->update($seSabe === 'salio'
                    ? ['ami_channel' => $result['channel'] ?? null]
                    : ['estado' => 'fallida', 'ami_channel' => $result['channel'] ?? null]);
            }

            CobranzaLlamadaEvento::create([
                'llamada_id'  => $llamada->id,
                'evento'      => 'Originate',
                'payload'     => ($seSabe === 'sin_saber' ? ['success' => null, 'sin_respuesta' => true] : []) + $result + ['prueba' => true],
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
