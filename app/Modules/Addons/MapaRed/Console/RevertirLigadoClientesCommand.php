<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #2391 — deshace SOLO lo que `mapared:ligar-clientes-lotes --aplicar` registró en `mapared_ligado_registro`
 * para un lote: borra la conexión creada y devuelve el dueño anotado a NULL, y solo si el dato sigue como lo dejó
 * el comando (no pisa cambios posteriores). Idempotente: lo ya revertido se salta.
 */
class RevertirLigadoClientesCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:ligar-clientes-revertir {lote : id de lote impreso por --aplicar} {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#2391: revierte un lote de ligado por lotes usando únicamente su registro.';

    public function tablasQueEscribe(): array
    {
        return ['mapared_devices', 'mapared_devices_ports', 'mapared_devices_ports_connections', 'nomenclatures', 'mapared_ligado_registro'];
    }

    public function handle(): int
    {
        $filas = DB::table('mapared_ligado_registro')->where('lote', $this->argument('lote'))->orderByDesc('id')->get();
        if ($filas->isEmpty()) {
            $this->error('No hay registro para ese lote.');

            return self::FAILURE;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $rev = $salt = 0;
        DB::transaction(function () use ($filas, &$rev, &$salt) {
            foreach ($filas as $r) {
                if ($r->revertido_at) {
                    continue;
                }
                $despues = json_decode((string) $r->despues, true) ?: [];
                $hecho = false;
                if ($r->accion === 'conexion_creada') {
                    $hecho = (bool) DB::table('mapared_devices_ports_connections')->where('id', $r->fila_id)
                        ->where('from_id', $despues['from_id'] ?? 0)->where('to_id', $despues['to_id'] ?? 0)->delete();
                } elseif ($r->accion === 'equipo_creado') {
                    // #2399: solo si el equipo sigue siendo el que creó el comando (puerto único y sin conexiones).
                    $pid = (int) ($despues['port_id'] ?? 0);
                    $usado = DB::table('mapared_devices_ports_connections')->where(fn ($q) => $q->where('from_id', $pid)->orWhere('to_id', $pid))->exists();
                    $unico = DB::table('mapared_devices_ports')->where('device_id', $r->fila_id)->count() === 1;
                    if (! $usado && $unico) {
                        DB::table('mapared_devices_ports')->where('id', $pid)->where('device_id', $r->fila_id)->delete();
                        $hecho = (bool) DB::table('mapared_devices')->where('id', $r->fila_id)->where('type', 'client')->delete();
                    }
                } elseif ($r->accion === 'drop_creado') {
                    // #2463: solo el drop que nació en este lote y sigue ligado al mismo cliente.
                    $hecho = (bool) DB::table('mapared_drops')->where('id', $r->fila_id)->where('lote', $r->lote)
                        ->where('client_id', $despues['client_id'] ?? 0)->delete();
                } elseif ($r->accion === 'dueno_anotado') {
                    $hecho = (bool) DB::table('nomenclatures')->where('id', $r->fila_id)->where('client_id', $despues['client_id'] ?? 0)
                        ->update(['client_id' => null, 'updated_at' => now()]);
                }
                DB::table('mapared_ligado_registro')->where('id', $r->id)->update(['revertido_at' => now(), 'updated_at' => now()]);
                $hecho ? $rev++ : $salt++;
            }
        });
        $this->info("Revertidas: $rev · ya cambiadas o inexistentes (no se tocaron): $salt");
        $this->bitacoraCandado(['lote' => $this->argument('lote'), 'filas_tocadas' => $rev, 'saltadas' => $salt, 'reversa' => 'no aplica (es la reversa); restaurar el respaldo de mapared:respaldar-tablas si hiciera falta']);

        return self::SUCCESS;
    }
}
