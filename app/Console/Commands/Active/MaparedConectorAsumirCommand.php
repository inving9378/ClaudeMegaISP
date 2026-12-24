<?php

namespace App\Console\Commands\Active;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Support\TipoConector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #3055 — puertos de fibra con conector_tipo vacío. Hereda el conector más usado por los demás puertos
 * del MISMO equipo; si el equipo no tiene ninguno, asume sc_apc y lo marca `conector_asumido`.
 * Nunca pisa un valor existente. Respaldo en mapared_conector_respaldo; --revertir deshace un lote.
 * Solo simula salvo --aplicar. Pensado para dev; en prod lo corre Irving tras revisar el dry-run.
 */
class MaparedConectorAsumirCommand extends Command
{
    protected $signature = 'mapared:conector-asumir {--aplicar : Escribe (sin esto solo simula)} {--revertir= : Lote a deshacer}';

    protected $description = 'Rellena conector_tipo vacío de puertos de fibra: hereda del equipo o asume sc_apc marcado (dry-run por defecto)';

    public function handle(): int
    {
        if ($lote = $this->option('revertir')) {
            return $this->revertir((string) $lote);
        }
        $aplicar = (bool) $this->option('aplicar');
        $lote = now()->format('Ymd-His');
        $t = [];

        MapaRedDevice::query()->chunkById(200, function ($equipos) use (&$t, $aplicar, $lote) {
            foreach ($equipos as $eq) {
                $puertos = MapaRedDevicePort::where('device_id', $eq->id)->get(['id', 'name', 'type', 'transfer', 'conector_tipo']);
                $vacios = $puertos->filter(fn ($p) => ($p->conector_tipo === null || $p->conector_tipo === '')
                    && TipoConector::esOptico($eq->type, $p->type, $p->transfer, (string) $p->name));
                if ($vacios->isEmpty()) {
                    continue;
                }
                $heredado = $puertos->pluck('conector_tipo')->filter()->countBy()->sortDesc()->keys()->first();
                $valor = $heredado ?: 'sc_apc';
                $asumido = ! $heredado;
                $clave = $eq->type . ($asumido ? ':asumido' : ':heredado');
                $t[$clave] = ($t[$clave] ?? 0) + $vacios->count();
                if (! $aplicar) {
                    continue;
                }
                DB::transaction(function () use ($vacios, $valor, $asumido, $lote) {
                    $ids = $vacios->pluck('id');
                    DB::table('mapared_conector_respaldo')->insert($ids->map(fn ($id) => [
                        'lote' => $lote, 'port_id' => $id, 'conector_nuevo' => $valor, 'asumido' => $asumido, 'created_at' => now(),
                    ])->all());
                    MapaRedDevicePort::whereIn('id', $ids)
                        ->where(fn ($q) => $q->whereNull('conector_tipo')->orWhere('conector_tipo', ''))
                        ->update(['conector_tipo' => $valor, 'conector_asumido' => $asumido]);
                });
            }
        });

        $this->info(($aplicar ? "APLICADO (lote $lote)" : 'DRY-RUN (no se escribió nada)') . ': ' . json_encode($t));

        return self::SUCCESS;
    }

    private function revertir(string $lote): int
    {
        $n = 0;
        DB::table('mapared_conector_respaldo')->where('lote', $lote)->orderBy('id')->chunk(500, function ($filas) use (&$n) {
            foreach ($filas as $f) {
                // Solo si el puerto sigue con el valor que escribimos (no pisa una captura posterior).
                $n += MapaRedDevicePort::where('id', $f->port_id)->where('conector_tipo', $f->conector_nuevo)
                    ->update(['conector_tipo' => null, 'conector_asumido' => false]);
            }
        });
        $this->info("REVERTIDO lote $lote: $n puertos");

        return self::SUCCESS;
    }
}
