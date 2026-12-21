<?php

namespace App\Modules\Addons\CobranzaBlaster\Jobs;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaRegistro;
use App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada;
use App\Modules\Core\Voice\HistorialSip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Guarda el registro de las llamadas de prueba del Sandbox conforme terminan (21-dic) y, con la última, deja de
 * grabar el historial SIP que encendió ProbarCampanaJob. No espera ocupando el worker: si falta alguna, vuelve en
 * unos segundos. A los SEGUNDOS_MAXIMO guarda lo que haya: una contestada puede durar mucho.
 */
class GuardarRegistroPruebaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const SEGUNDOS_MAXIMO = 240;

    private const CADA = 4;

    public int $timeout = 60;

    public int $maxExceptions = 2;

    /**
     * @param  int[]  $llamadaIds  las de la prueba, en el orden en que se marcan
     * @param  string  $quien  con qué nombre se apuntó en el historial SIP
     * @param  int  $desde  hora unix de la prueba
     * @param  bool  $grabo  la central confirmó que está grabando
     */
    public function __construct(public array $llamadaIds, public string $quien, public int $desde, public bool $grabo = true)
    {
        $this->onQueue('cobranza');
    }

    public function retryUntil(): \DateTimeInterface
    {
        return \Carbon\Carbon::createFromTimestamp($this->desde + self::SEGUNDOS_MAXIMO + 120);
    }

    public function handle(RegistroLlamada $registro, HistorialSip $historial): void
    {
        $todas = CobranzaLlamada::whereIn('id', $this->llamadaIds)->where('prueba', true)->orderBy('id')->get();
        $listas = CobranzaLlamadaRegistro::whereIn('llamada_id', $this->llamadaIds)->pluck('llamada_id')->flip();
        $seAcabo = time() >= $this->desde + self::SEGUNDOS_MAXIMO;

        $alMismo = [];   // cuántas de la prueba van ya a ese número: su lugar en el historial, terminen cuando terminen
        $esperan = 0;
        foreach ($todas as $llamada) {
            $lugar = $alMismo[$llamada->telefono] ?? 0;
            if ($llamada->ami_uniqueid !== null) {
                $alMismo[$llamada->telefono] = $lugar + 1;
            }
            if ($listas->has($llamada->id)) {
                continue;
            }
            if ($seAcabo || RegistroLlamada::termino($llamada)) {
                $registro->guardar($llamada, $this->grabo, $this->desde, $lugar);
            } else {
                $esperan++;
            }
        }

        if ($esperan > 0) {
            $this->release(self::CADA);

            return;
        }
        // Ya está guardado: se vacía de la memoria de Asterisk. Si no se puede, lo apaga el cron.
        rescue(fn () => $historial->soltar($this->quien, vaciar: true), report: false);
    }

    public function failed(?\Throwable $e): void
    {
        Log::warning('Sandbox: no se pudo guardar el registro de la prueba' . ($e ? ": {$e->getMessage()}" : '.'));
        rescue(fn () => app(HistorialSip::class)->soltar($this->quien), report: false);
    }
}
