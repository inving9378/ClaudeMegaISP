<?php

namespace App\Modules\Addons\CobranzaBlaster\Console;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaEvento;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use Illuminate\Console\Command;

/**
 * Item roadmap #67 — llamada de validación end-to-end SIN tocar morosos reales.
 *
 * Origina UNA llamada real por la troncal de Campañas a un número controlado
 * (celular/extensión del técnico, nunca un cliente), reusando el MISMO camino que
 * usa BlastCampanaJob (TTS -> AmiConnectionService::originate -> cobranza_llamadas
 * + cobranza_llamada_eventos), para que la prueba valide de verdad la integración
 * SIP/AMI/listener.
 *
 * 12-dic (decisión de Irving, auditoría #15): es una prueba del técnico y nunca parece la llamada
 * de un cliente. Antes la fila se guardaba como llamada real (prueba=false) con el client_id del
 * primer cliente de la base: salía en el Dashboard y su costo se le cargaba a ese cliente. Ahora:
 * - la fila es de prueba (prueba=true, sin cliente): sale en el Sandbox, no en la campaña ni en el
 *   Dashboard, y el marcador nunca la toma;
 * - toma el mismo candado que las pasadas del marcador y del Sandbox y respeta el tope de canales
 *   (CobranzaLlamada::canalesEnUso): la troncal es una sola;
 * - el uniqueid se guarda ANTES de marcar, así el listener encuentra la llamada desde su primer evento;
 * - si algo falla, la fila queda «fallida» con el motivo en su bitácora, nunca «pendiente».
 *
 * La campaña PRUEBA-VALIDACION-ITEM-67 queda siempre en 'borrador' y solo agrupa estas pruebas.
 */
class LlamadaPruebaCommand extends Command
{
    protected $signature = 'cobranza:llamada-prueba
        {telefono : Número a marcar (SOLO un número controlado, nunca un cliente real)}
        {--nombre=Prueba de validación : Nombre que se anuncia en el log de la llamada}';

    protected $description = 'Origina UNA llamada de prueba del técnico (item #67) para validar Campañas/Blaster sin tocar clientes';

    public function handle(AmiConnectionService $ami, CobranzaTtsService $tts): int
    {
        $telefono = preg_replace('/\D/', '', (string) $this->argument('telefono'));

        if (strlen($telefono) < 10) {
            $this->error("Teléfono inválido: '{$this->argument('telefono')}' (se esperan al menos 10 dígitos).");
            return self::FAILURE;
        }

        $config = VoipConfiguracion::first();
        if (!$config || !$config->activa || $config->estado !== 'activa') {
            $this->error('La línea de Campañas no está configurada/activa en Config. VoIP. Configúrala antes de probar.');
            return self::FAILURE;
        }
        // La misma regla que el marcador, el Sandbox y la prueba de campaña (12-dic): un nombre que solo
        // trae < > o comillas queda vacío en Asterisk y la llamada no saldría.
        if (\App\Modules\Core\Voice\TextoAsterisk::callerId($config->callerid_nombre, $config->callerid_numero) === null) {
            $this->error('Config. VoIP sin identificador de llamada (nombre o número): la llamada no saldría (#277). Configúralo antes de probar.');
            return self::FAILURE;
        }

        // El mismo candado que el marcador y el Sandbox: nunca marcan a la vez por la misma troncal.
        $candado = BlastCampanaJob::candado();
        if (!$candado->get()) {
            $this->error('El marcador está marcando ahora (una pasada de campaña o una prueba del Sandbox). Vuelve a intentarlo en un minuto.');
            return self::FAILURE;
        }

        try {
            return $this->marcar($ami, $tts, $telefono);
        } finally {
            $candado->release();
        }
    }

    private function marcar(AmiConnectionService $ami, CobranzaTtsService $tts, string $telefono): int
    {
        $campana = CobranzaCampana::firstOrCreate(
            ['nombre' => 'PRUEBA-VALIDACION-ITEM-67'],
            [
                'estado'                 => 'borrador', // nunca 'activa': el cron cobranza:blast-activas la ignora
                'hora_inicio'            => '00:00:00',
                'hora_fin'               => '23:59:59',
                'max_intentos'           => 1,
                'minutos_entre_intentos' => 1,
                'dias_vencimiento'       => 0,
                'notas'                  => 'Campaña de prueba interna (item roadmap #67). Solo la usa cobranza:llamada-prueba. NO activar ni cargar morosos aquí.',
            ]
        );

        // Los canales de la troncal son los mismos de las campañas: si no hay uno libre, no se marca.
        $tope = (int) ($campana->max_canales_simultaneos ?: config('cobranza.canales_por_defecto', 10));
        $enUso = CobranzaLlamada::canalesEnUso();
        if ($enUso >= $tope) {
            $this->error("No hay un canal libre en la troncal ({$enUso} en uso de {$tope}). Vuelve a intentarlo cuando terminen.");
            return self::FAILURE;
        }

        $llamada = CobranzaLlamada::create([
            'campana_id'    => $campana->id,
            'prueba'        => true,
            'client_id'     => null,
            'telefono'      => $telefono,
            'estado'        => 'pendiente',
            'monto_vencido' => 0,
        ]);

        try {
            $nombre  = (string) $this->option('nombre');
            $mensaje = 'Esta es una llamada de prueba del sistema de cobranza de Meganet Telecomunicaciones. '
                . 'Si escucha este mensaje con claridad, la integración con la troncal de Campañas quedó validada '
                . 'correctamente. Gracias.';

            $this->info('Generando audio de prueba (TTS)…');
            $audioPath = $tts->generateAudioCached('prueba_validacion_item_67', $mensaje);
            if (!$audioPath) {
                return $this->fallar($llamada, 'No se pudo generar la voz de la prueba (ver storage/logs).');
            }

            if (!$ami->connect(false)) {
                return $this->fallar($llamada, 'No se pudo conectar con la central (AMI).');
            }

            // El uniqueid antes de marcar: el listener encuentra la llamada desde su primer evento.
            $uniqueid = 'cob-' . $llamada->id . '-' . time();
            $llamada->update([
                'estado'            => 'marcando',
                'ultimo_intento_at' => now(),
                'intentos'          => 1,
                'ami_uniqueid'      => $uniqueid,
            ]);

            $this->info("Originando llamada de prueba #{$llamada->id}…");
            try {
                $result = $ami->originate($telefono, $audioPath, $llamada->id, $nombre, $uniqueid);
            } catch (\Throwable $e) {
                $result = ['success' => false, 'enviada' => null, 'respondio' => null, 'error' => $e->getMessage()];
            }
            // 14-dic: sin respuesta de la central la llamada pudo salir (como en el marcador): no se da por fallida.
            $seSabe = BlastCampanaJob::queSeSabeDeLaOrden($result);
            if ($seSabe !== 'sin_saber') {
                $llamada->update($seSabe === 'salio'
                    ? ['ami_channel' => $result['channel'] ?? null]
                    : ['estado' => 'fallida', 'ami_channel' => $result['channel'] ?? null]);
            }

            CobranzaLlamadaEvento::create([
                'llamada_id'  => $llamada->id,
                'evento'      => 'Originate',
                'payload'     => ($seSabe === 'sin_saber' ? ['success' => null, 'sin_respuesta' => true] : []) + $result + ['prueba' => true],
                'ocurrido_at' => now(),
            ]);

            if ($seSabe === 'sin_saber') {
                $this->warn('La central no respondió a la orden: la llamada pudo salir. Se queda «marcando» y su resultado sale en Campañas/Blaster → Sandbox en unos minutos.');
                $this->line("cobranza_llamadas.id = {$llamada->id} (estado=marcando, uniqueid={$uniqueid})");

                return self::FAILURE;
            }
            if ($seSabe === 'no_salio') {
                $this->error('La central no aceptó la llamada. Revisa storage/logs/laravel.log y el estado de la troncal en Asterisk.');
                $this->line("cobranza_llamadas.id = {$llamada->id} (estado=fallida)");
                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            return $this->fallar($llamada, 'Falló la prueba: ' . $e->getMessage());
        } finally {
            $ami->disconnect();
        }

        $this->info('La central aceptó la llamada. Debe timbrar en unos segundos.');
        $this->line("cobranza_llamadas.id = {$llamada->id} (uniqueid={$uniqueid}); sale en Campañas/Blaster → Sandbox.");
        $this->line('El estado de esta llamada lo pone el servicio megaisp-campanas-ami (cobranza:ami-listener), que deja «Instalar dependencias» de VoIP.');

        return self::SUCCESS;
    }

    /** No salió: la fila queda «fallida» con el motivo en su bitácora (nunca «pendiente»). */
    private function fallar(CobranzaLlamada $llamada, string $motivo): int
    {
        CobranzaLlamada::whereKey($llamada->id)->whereIn('estado', ['pendiente', 'marcando'])
            ->update(['estado' => 'fallida', 'ultimo_intento_at' => now()]);
        CobranzaLlamadaEvento::create([
            'llamada_id'  => $llamada->id,
            'evento'      => 'Originate',
            'payload'     => ['success' => false, 'error' => $motivo, 'prueba' => true],
            'ocurrido_at' => now(),
        ]);
        $this->error($motivo);
        $this->line("cobranza_llamadas.id = {$llamada->id} (estado=fallida)");

        return self::FAILURE;
    }
}
