<?php

namespace App\Console\Commands\Active;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Purga la memoria de JARVIS sin uso: conversaciones (con sus mensajes, por cascada) cuyo último
 * movimiento es anterior al plazo, y recuerdos no tocados desde entonces (#4292, decidido #3936 q4).
 *
 * Por defecto es DRY-RUN: solo cuenta. Con --ejecutar primero archiva lo que va a borrar en un
 * .jsonl.gz (storage/app/asistente/respaldo-purga/) y recién entonces borra, por lotes.
 * La antigüedad es por último uso (ultimo_mensaje_at / updated_at), no por creación.
 */
class AsistentePurgarMemoriaCommand extends Command
{
    protected $signature = 'asistente:purgar-memoria {--ejecutar : Borra de verdad (sin esto es dry-run)} {--meses= : Plazo en meses (default config asistente.purga_memoria.meses)}';

    protected $description = 'Purga conversaciones y recuerdos de JARVIS sin uso por más de N meses (dry-run por defecto)';

    public function handle(): int
    {
        $meses = (int) ($this->option('meses') ?: config('asistente.purga_memoria.meses', 12));
        if ($meses < 1) {
            $this->error('El plazo debe ser de al menos 1 mes.');

            return self::FAILURE;
        }
        $corte = now()->subMonths($meses);
        $real = (bool) $this->option('ejecutar');

        $convs = DB::table('asistente_conversaciones')
            ->whereRaw('COALESCE(ultimo_mensaje_at, updated_at, created_at) < ?', [$corte]);
        $recs = DB::table('asistente_recuerdos')
            ->whereRaw('COALESCE(updated_at, created_at) < ?', [$corte]);

        $nConvs = (clone $convs)->count();
        $nRecs = (clone $recs)->count();
        $nMsgs = DB::table('asistente_mensajes')
            ->whereIn('conversacion_id', (clone $convs)->select('id'))->count();

        $this->info(sprintf('Corte: %s (%d meses). Conversaciones: %d, mensajes: %d, recuerdos: %d.',
            $corte->toDateTimeString(), $meses, $nConvs, $nMsgs, $nRecs));

        if (!$real) {
            $this->warn('DRY-RUN: no se borró nada. Usa --ejecutar para archivar y borrar.');

            return self::SUCCESS;
        }
        if ($nConvs + $nRecs === 0) {
            return self::SUCCESS;
        }

        $ruta = 'asistente/respaldo-purga/purga-' . now()->format('Ymd-His') . '.jsonl.gz';
        Storage::disk('local')->makeDirectory('asistente/respaldo-purga');
        $gz = gzopen(Storage::disk('local')->path($ruta), 'wb9');
        if (!$gz) {
            $this->error('No se pudo crear el respaldo; no se borró nada.');

            return self::FAILURE;
        }
        $escribir = fn (string $t, $fila) => gzwrite($gz, json_encode(['t' => $t, 'f' => $fila], JSON_UNESCAPED_UNICODE) . "\n");

        (clone $convs)->orderBy('id')->chunkById(500, function ($lote) use ($escribir) {
            foreach ($lote as $c) {
                $escribir('asistente_conversaciones', $c);
                DB::table('asistente_mensajes')->where('conversacion_id', $c->id)->orderBy('id')
                    ->each(fn ($m) => $escribir('asistente_mensajes', $m));
            }
        });
        (clone $recs)->orderBy('id')->each(fn ($r) => $escribir('asistente_recuerdos', $r));
        gzclose($gz);

        $bc = $br = 0;
        (clone $convs)->orderBy('id')->pluck('id')->chunk(500)->each(function ($ids) use (&$bc) {
            DB::table('asistente_mensajes')->whereIn('conversacion_id', $ids)->delete();
            $bc += DB::table('asistente_conversaciones')->whereIn('id', $ids)->delete();
        });
        (clone $recs)->orderBy('id')->pluck('id')->chunk(500)->each(function ($ids) use (&$br) {
            $br += DB::table('asistente_recuerdos')->whereIn('id', $ids)->delete();
        });

        $this->info("Borrado: {$bc} conversaciones, {$br} recuerdos. Respaldo: storage/app/{$ruta}");

        return self::SUCCESS;
    }
}
