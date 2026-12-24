<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #3049 (de #3044 E2-E3) — a las fusiones SIN pérdida medida (`data.loss_insertion_db` null) de las cajas de la ruta
 * de luz del puerto piloto les pone el valor teórico y las marca `estimado:true` dentro del mismo JSON. Nunca pisa
 * una pérdida medida ni toca líneas/uniones que no sean fusión. Archivo de ids con el `data` original para revertir.
 * Sin --aplicar solo simula. SOLO dev. Piloto: únicamente el puerto 4094.
 */
class EstimarFusionesPilotoCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:estimar-fusiones-piloto
        {--puerto=4094 : puerto PON piloto (solo se admite el 4094)}
        {--aplicar : escribe las estimadas (exige --ids)}
        {--ids= : archivo nuevo donde guardar el data original (relativo = storage/app)}
        {--revertir= : archivo de ids de una corrida anterior; restaura el data original}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = '#3049: estima por teoría las fusiones sin dato del PON piloto 4094 (marcadas estimado, con reversa). Sin opciones solo simula.';

    private const BASE_DEV = 'megaisp';

    private const PILOTO = 4094;

    public function tablasQueEscribe(): array
    {
        return ['mapared_devices_ports_connections'];
    }

    public function handle(RutaLuzService $ruta): int
    {
        $base = DB::connection()->getDatabaseName();
        $escribe = $this->option('aplicar') || $this->option('revertir') !== null;
        if ($escribe && $base !== self::BASE_DEV && ! str_ends_with($base, '_test')) {
            $this->error("No se escribe en la base «{$base}»: este comando es solo para dev.");

            return self::FAILURE;
        }
        if ($this->option('revertir') !== null) {
            return $this->revertir($this->ruta((string) $this->option('revertir')), $base);
        }
        if ((int) $this->option('puerto') !== self::PILOTO) {
            $this->error('El piloto es solo el puerto '.self::PILOTO.'.');

            return self::FAILURE;
        }

        $teoria = round((float) config('mapared.caja_servicio.perdida_empalme_db.fusion', 0.1), 2);
        $cajas = $this->cajasDelPuerto($ruta->desdePuertoPon(self::PILOTO));
        $filas = [];
        $medidas = 0;
        foreach (DB::table('mapared_devices_ports_connections')->whereIn('layer_id', $cajas)->orderBy('id')->get(['id', 'layer_id', 'data', 'updated_at']) as $u) {
            $d = json_decode((string) $u->data, true);
            if (! is_array($d) || ($d['type'] ?? null) !== 'fusion') {
                continue;
            }
            if (($d['loss_insertion_db'] ?? null) !== null && $d['loss_insertion_db'] !== '') {
                $medidas++;

                continue;
            }
            $d['loss_insertion_db'] = $teoria;
            $d['estimado'] = true;
            $d['estimado_item'] = 3049;
            $filas[] = ['id' => (int) $u->id, 'layer_id' => (int) $u->layer_id, 'data' => (string) $u->data,
                'nuevo' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        }

        $this->info("Base: {$base} · cajas del piloto: ".implode(', ', $cajas)." · fusiones sin dato: ".count($filas)." · medidas (no se tocan): {$medidas} · valor teórico: {$teoria} dB");
        if (! $this->option('aplicar')) {
            $this->line('Simulación: no se escribió nada.');

            return self::SUCCESS;
        }
        $ids = (string) $this->option('ids');
        if ($ids === '') {
            $this->error('--aplicar exige --ids=archivo: sin él no hay reversa.');

            return self::FAILURE;
        }
        $ids = $this->ruta($ids);
        if (file_exists($ids)) {
            $this->error('El archivo de ids ya existe y no se pisa: '.$ids);

            return self::FAILURE;
        }
        if (! $filas) {
            $this->line('Nada que aplicar.');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($filas, $ids, $base) {
            // Primero el archivo: si no se puede guardar la lista, no se escribe nada.
            if (! is_dir(dirname($ids))) {
                @mkdir(dirname($ids), 0775, true);
            }
            $json = json_encode(['item' => 3049, 'base' => $base, 'creado' => now()->toDateTimeString(), 'filas' => $filas], JSON_UNESCAPED_UNICODE);
            if (@file_put_contents($ids, $json) !== strlen($json)) {
                throw new \RuntimeException('No se pudo escribir el archivo de ids: '.$ids);
            }
            foreach ($filas as $f) {
                // Solo si sigue sin dato: nunca pisa una medida que llegó entre la lectura y la escritura.
                DB::table('mapared_devices_ports_connections')->where('id', $f['id'])
                    ->whereRaw("JSON_TYPE(JSON_EXTRACT(data, '$.loss_insertion_db')) = 'NULL'")->update(['data' => $f['nuevo']]);
            }
        });
        $this->info('Estimadas '.count($filas).' fusiones. Ids en: '.$ids);
        $this->bitacoraCandado(['lote' => $ids, 'filas_tocadas' => count($filas),
            'reversa' => 'php artisan mapared:estimar-fusiones-piloto --revertir='.$ids.' --confirmar-produccion="APLICAR EN PRODUCCION"']);

        return self::SUCCESS;
    }

    private function revertir(string $archivo, string $base): int
    {
        $d = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
        if (! is_array($d) || ($d['item'] ?? null) !== 3049 || empty($d['filas'])) {
            $this->error('Archivo de ids ilegible: '.$archivo);

            return self::FAILURE;
        }
        if (($d['base'] ?? null) !== $base) {
            $this->error("Los ids son de la base «{$d['base']}» y la conexión es «{$base}».");

            return self::FAILURE;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $n = DB::transaction(function () use ($d) {
            $n = 0;
            foreach ($d['filas'] as $f) {
                // Solo si la fila sigue marcada como estimada por este item (si alguien la midió/editó después, no se pisa).
                $n += DB::table('mapared_devices_ports_connections')->where('id', $f['id'])
                    ->whereRaw("JSON_EXTRACT(data, '$.estimado_item') = 3049")->update(['data' => $f['data']]);
            }

            return $n;
        });
        $this->bitacoraCandado(['lote' => $archivo, 'filas_tocadas' => $n, 'reversa' => 'no aplica (es la reversa)']);
        $this->info("Restauradas {$n} de ".count($d['filas']).' filas.');
        if ($n !== count($d['filas'])) {
            $this->warn((count($d['filas']) - $n).' ya no estaban como las dejó el comando y no se tocaron.');
        }

        return self::SUCCESS;
    }

    /** @return int[] cajas de empalme y de splitter por las que pasa la luz del puerto */
    private function cajasDelPuerto(array $r): array
    {
        $ids = [];
        foreach ($r['nodos'] ?? [] as $n) {
            if (in_array($n['tipo'] ?? null, ['empalme', 'splitter'], true) && ! empty($n['caja_id'])) {
                $ids[(int) $n['caja_id']] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids);

        return $ids;
    }

    private function ruta(string $r): string
    {
        return str_starts_with($r, '/') ? $r : storage_path('app/'.$r);
    }
}
