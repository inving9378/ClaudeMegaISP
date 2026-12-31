<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Services\CadenaLuzAuditoriaService;
use App\Modules\Addons\MapaRed\Support\CodigoCaja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Item #1969 — «caja de prueba» del Mapa de Red en DEV: una cadena mínima con datos FALSOS
 * site (con QR) → OLT (PON) → caja de servicio (splitter 1:2) → 2 puertos de cliente ficticio.
 * Sirve para la auditoría visual de pestañas Caja de servicio, ruta de luz y rutas encendidas.
 * Inserción directa (sin observers ni colas). Marca: nombre «PRUEBA-1969», cliente is_test_data=1.
 * `--borrar` quita exactamente lo creado. La verificación de cadena (solo lectura) corre al final.
 */
class CajaPruebaCadenaCommand extends Command
{
    protected $signature = 'mapared:caja-prueba {--borrar : elimina la caja de prueba} {--dry-run}';

    protected $description = '#1969: crea (o borra con --borrar) en DEV una cadena de prueba falsa site(QR)→OLT→caja→clientes y audita su luz (solo dev).';

    public const MARCA = 'PRUEBA-1969';
    private const PUERTO = MapaRedDevicePort::class;

    public function handle(CadenaLuzAuditoriaService $svc): int
    {
        if (app(\App\Modules\Addons\MapaRed\Support\CandadoAplicarProduccion::class)->protegido() && ! $this->option('dry-run')) {
            $this->error('Datos de prueba: en un entorno protegido solo corre con --dry-run (#2461).');

            return self::FAILURE;
        }
        $capas = DB::table('mapared_layers')->where('data', 'like', '%'.self::MARCA.'%')->pluck('id')->all();
        if ($this->option('borrar')) {
            return $this->borrar($capas);
        }
        if ($capas) {
            $this->info('Ya existe (idempotente): capas '.implode(',', $capas));

            return $this->verificar($svc);
        }
        if ($this->option('dry-run')) {
            $this->warn('--dry-run: crearía 2 capas (site, caja), 1 OLT, 1 splitter, 2 clientes ficticios y 2 uniones.');

            return self::SUCCESS;
        }
        $base = DB::table('mapared_layers')->where('type', 'marker')->where('dialog', 'service_box')->whereNotNull('lat')->first();
        if (! $base) {
            $this->error('No hay una caja base para tomar proyecto y coordenadas.');

            return self::FAILURE;
        }
        $lat = (float) $base->lat + 0.0021;
        $lng = (float) $base->lng + 0.0021;
        $ahora = now();

        $admin = (int) (DB::table('users')->where('is_system', 1)->value('id') ?? 1);
        DB::transaction(function () use ($base, $lat, $lng, $ahora, $admin) {
            $capa = fn (string $dialog, string $texto, float $dl, float $dg, string $cls, ?string $qr) => DB::table('mapared_layers')->insertGetId([
                'project_id' => $base->project_id, 'classification' => $cls, 'type' => 'marker', 'color' => '#6666ff',
                'route' => $dialog === 'site' ? 'sites' : 'serviceboxs', 'dialog' => $dialog, 'text' => $texto,
                'icon' => 'mdi-package', 'icon_color' => '#00005c', 'weight' => 30, 'label' => 'name',
                'coords' => json_encode(['lat' => $lat + $dl, 'lng' => $lng + $dg]),
                'data' => json_encode(['name' => $texto.' '.self::MARCA]), 'inputs' => 6, 'level' => 1000000,
                'lat' => $lat + $dl, 'lng' => $lng + $dg, 'geom_json' => json_encode(['lat' => $lat + $dl, 'lng' => $lng + $dg]),
                'bbox_min_lat' => $lat + $dl, 'bbox_max_lat' => $lat + $dl, 'bbox_min_lng' => $lng + $dg, 'bbox_max_lng' => $lng + $dg,
                'codigo_qr' => $qr, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            $site = $capa('site', 'Site de prueba', 0, 0, 'network', CodigoCaja::generarUnico());
            $caja = $capa('service_box', 'Caja de servicio de prueba', 0.0004, 0.0004, 'network', CodigoCaja::generarUnico());

            $dev = fn (string $nombre, string $tipo, int $layer, float $dl, array $data = []) => DB::table('mapared_devices')->insertGetId([
                'name' => $nombre.' '.self::MARCA, 'type' => $tipo, 'orientation' => 'right', 'layer_id' => $layer,
                'position_x' => 20, 'position_y' => 20, 'data' => json_encode($data),
                'lat' => $lat + $dl, 'lng' => $lng + $dl, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            $puerto = fn (int $dev, string $nombre, string $tipo, ?int $cliente = null) => DB::table('mapared_devices_ports')->insertGetId([
                'name' => $nombre, 'type' => $tipo, 'orientation' => $tipo === 'in' ? 'left' : 'right', 'device_id' => $dev,
                'client_id' => $cliente, 'connected' => 1, 'card' => $tipo === 'out' ? '1' : null,
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            $olt = $dev('Olt', 'olt', $site, 0, ['service_cards' => [['order' => 'asc', 'ports' => 1]]]);
            $pon = $puerto($olt, '01', 'out');
            $spl = $dev('Splitter', 'splitter', $caja, 0.0004, ['ports' => 2]);
            $sIn = $puerto($spl, '00', 'in');
            $sOut = [$puerto($spl, '01', 'out'), $puerto($spl, '02', 'out')];

            $union = fn (int $a, int $b, int $layer) => DB::table('mapared_devices_ports_connections')->insert([
                'from_type' => self::PUERTO, 'from_id' => $a, 'from_input' => 0, 'to_type' => self::PUERTO, 'to_id' => $b, 'to_input' => 0,
                'from_element' => 'port-'.$a, 'to_element' => 'port-'.$b, 'connection_type' => 'port-to-port', 'type' => 'default',
                'width' => 4, 'animate' => 'default', 'layer_id' => $layer, 'data' => json_encode(['marca' => self::MARCA]),
                'lat' => $lat, 'lng' => $lng, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            $union($pon, $sIn, $site);

            foreach ([1, 2] as $i) {
                $cid = DB::table('clients')->insertGetId(['created_by' => $admin, 'updated_by' => $admin, 'is_test_data' => 1, 'created_at' => $ahora, 'updated_at' => $ahora]);
                $cmiId = DB::table('client_main_information')->insertGetId([
                    'client_id' => $cid, 'user' => 'fic_1969_'.$i, 'estado' => 'Activo', 'name' => ClientesFicticiosCommand::PREFIJO,
                    'father_last_name' => 'PRUEBA 1969 '.$i, 'email' => 'fic_1969_'.$i.ClientesFicticiosCommand::DOMINIO,
                    'geodata' => sprintf('%.7f,%.7f', $lat + 0.0005, $lng + 0.0005), 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
                $dc = $dev('Cliente '.$i, 'client', $caja, 0.0004);
                $pc = $puerto($dc, '01', 'in', $cmiId);
                $union($sOut[$i - 1], $pc, $caja);
            }
        });
        $this->info('Caja de prueba creada.');

        return $this->verificar($svc);
    }

    private function verificar(CadenaLuzAuditoriaService $svc): int
    {
        $olt = DB::table('mapared_devices')->where('name', 'like', 'Olt %'.self::MARCA)->value('id');
        $filas = $svc->auditar($svc->puertosPon((int) $olt));
        $f = $filas[0] ?? null;
        $this->line('Auditoría de la cadena de prueba: '.json_encode($f, JSON_UNESCAPED_UNICODE));
        $qr = DB::table('mapared_layers')->where('data', 'like', '%'.self::MARCA.'%')->pluck('codigo_qr', 'dialog')->all();
        $this->line('Códigos QR: '.json_encode($qr));
        if (! $f || $f['estado'] !== 'completa' || $f['clientes'] !== 2) {
            $this->error('La cadena de prueba NO quedó completa con 2 clientes.');

            return self::FAILURE;
        }
        $this->info('OK: cadena completa OLT → caja → 2 clientes; site con QR.');

        return self::SUCCESS;
    }

    private function borrar(array $capas): int
    {
        $devs = DB::table('mapared_devices')->where('name', 'like', '%'.self::MARCA)->pluck('id')->all();
        $this->line('A borrar: capas '.count($capas).', equipos '.count($devs));
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }
        DB::transaction(function () use ($capas, $devs) {
            $puertos = $devs ? DB::table('mapared_devices_ports')->whereIn('device_id', $devs)->pluck('id')->all() : [];
            DB::table('mapared_devices_ports_connections')->where('data', 'like', '%'.self::MARCA.'%')->delete();
            if ($puertos) {
                DB::table('mapared_devices_ports')->whereIn('id', $puertos)->delete();
            }
            if ($devs) {
                DB::table('mapared_devices')->whereIn('id', $devs)->delete();
            }
            // Se borra por la marca (correo fic_1969_%), sin depender del valor escrito en el puerto
            // (cmi.id en el formato nuevo, clients.id en el viejo). Solo clients con is_test_data=1.
            $cmi = DB::table('client_main_information')->where('email', 'like', 'fic\_1969\_%')->pluck('client_id')->all();
            DB::table('client_main_information')->where('email', 'like', 'fic\_1969\_%')->delete();
            if ($cmi) {
                DB::table('clients')->whereIn('id', $cmi)->where('is_test_data', 1)->delete();
            }
            if ($capas) {
                DB::table('mapared_layers')->whereIn('id', $capas)->delete();
            }
        });
        $this->info('Caja de prueba borrada.');

        return self::SUCCESS;
    }
}
