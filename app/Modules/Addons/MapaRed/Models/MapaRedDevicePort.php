<?php

namespace App\Modules\Addons\MapaRed\Models;

use App\Models\ClientMainInformation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Espejo de App\Models\MapDevicePort, apuntando a mapared_devices_ports (MR-06a-1, item #9990333).
 */
class MapaRedDevicePort extends Model
{
    use HasFactory;

    protected $table = 'mapared_devices_ports';

    protected $fillable = [
        'name',
        'type',
        'orientation',
        'device_id',
        'client_id',
        'connected',
        'note',
        'transfer',
        'transfer_type',
        'card',
        'potencia_inicial_dbm',
        'potencia_inicial_at',
        'zone',
        'data',
        // #1399 — puerto desde el catálogo de equipos.
        'conector_tipo',
        // #3055 — conector asumido (no capturado) por mapared:conector-asumir.
        'conector_asumido',
        'transceiver',
        'estado',
        'vista',
        'pos_x',
        'pos_y',
        'encendido',
        // #2231 — color TIA-598 de la cola en un splitter pintado.
        'color_cola',
        // #2829 — SFP activos: forma (LC|SC) y pulido (UPC|APC); NULL = legacy.
        'conector_forma',
        'pulido',
        // #2892 — posición guardada por puerto (NULL = calcular con la disposición del equipo).
        'fila',
        'columna',
        'etiqueta',
        'tipo_puerto',
    ];

    /**
     * Mismos campos calculados que App\Models\MapDevicePort: la pantalla de conexiones
     * (useMapConnections.js) distingue los puertos por element_id/model_type y pinta la
     * selección con selected. Sin ellos, en el site no se podía conectar un puerto con
     * otro (el segundo clic se tomaba como el mismo puerto) ni dibujar las conexiones.
     * `dbs` y el nombre del cliente no se copian: el Mapa de Red ya muestra la potencia
     * por su cuenta (ClientComponent → potencia).
     */
    protected $appends = ['selected', 'model_type', 'element_id', 'device_type'];

    /**
     * #2848 — lectura del mapa (#2830): NULL sale como simple / SC / APC y la ocupación de hilos ya
     * calculada. Solo se serializan en puertos de equipos activos (los que dibujan el SFP y su leyenda);
     * en pasivos (ODF, caja…) no se calculan ni viajan. La regla de legado vive solo en los accessors.
     */
    public const CAMPOS_SFP = ['transceiver_modo', 'conector_forma_efectiva', 'pulido_efectivo', 'hilos_ocupados',
        'fila_efectiva', 'columna_efectiva', 'etiqueta_efectiva', 'tipo_puerto_efectivo'];

    public const EQUIPOS_ACTIVOS = ['switch', 'router', 'olt'];

    protected function getArrayableAppends()
    {
        $appends = parent::getArrayableAppends();

        return in_array($this->device?->type, self::EQUIPOS_ACTIVOS, true)
            ? array_merge($appends, self::CAMPOS_SFP)
            : $appends;
    }

    /**
     * El equipo se carga para calcular lo de arriba, pero no se manda en el JSON: la pantalla
     * solo necesita su tipo (device_type) y con la ficha completa la respuesta de un site
     * casi se duplicaba de tamaño.
     */
    protected $hidden = ['device'];

    protected $casts = [
        'connected' => 'boolean',
        'encendido' => 'boolean',
        'conector_asumido' => 'boolean',
        'data' => 'json',
    ];

    public const TRANSCEIVERS = ['vacio', 'dual', 'simple'];

    /** #2829 — NULL o texto libre legacy = simple; solo vacio|dual|simple (sin importar mayúsculas) se toman tal cual. */
    public function getTransceiverModoAttribute(): string
    {
        $t = strtolower(trim((string) $this->transceiver));

        return in_array($t, self::TRANSCEIVERS, true) ? $t : 'simple';
    }

    /** #2829 — legacy = SC. */
    public function getConectorFormaEfectivaAttribute(): string
    {
        $f = strtoupper((string) $this->conector_forma);

        return in_array($f, ['LC', 'SC'], true) ? $f : 'SC';
    }

    /** #2829 — legacy = APC. */
    public function getPulidoEfectivoAttribute(): string
    {
        $p = strtoupper((string) $this->pulido);

        return in_array($p, ['UPC', 'APC'], true) ? $p : 'APC';
    }

    /** #2829 — hilos que ocupa el puerto: dual=2, simple=1, vacio=0. */
    public function hilosOcupados(): int
    {
        return ['dual' => 2, 'simple' => 1, 'vacio' => 0][$this->transceiver_modo];
    }

    public const TIPOS_PUERTO = ['sfp', 'cobre', 'consola'];

    /** #2892 — posición de respaldo (fila, columna) con la disposición actual del equipo; el número sale del nombre. */
    private function posicionDeRespaldo(): array
    {
        $numero = (int) $this->name;
        $data = is_array($this->device?->data) ? $this->device->data : [];
        $total = max((int) ($data['ports'] ?? 0), $numero);
        if ($numero < 1) {
            return ['fila' => 1, 'columna' => 1];
        }
        $pos = \App\Modules\Addons\MapaRed\Support\DisposicionRack::posicionesPuertos($total, $data['disposicion'] ?? null)['posiciones'][$numero - 1];

        return ['fila' => $pos['fila'], 'columna' => $pos['columna']];
    }

    public function getFilaEfectivaAttribute(): int
    {
        return $this->fila !== null ? (int) $this->fila : $this->posicionDeRespaldo()['fila'];
    }

    public function getColumnaEfectivaAttribute(): int
    {
        return $this->columna !== null ? (int) $this->columna : $this->posicionDeRespaldo()['columna'];
    }

    /** Sin etiqueta guardada = el nombre actual. */
    public function getEtiquetaEfectivaAttribute(): string
    {
        $e = trim((string) $this->etiqueta);

        return $e !== '' ? $e : (string) $this->name;
    }

    /** Sin tipo guardado = sfp (los equipos activos hoy solo dibujan SFP). */
    public function getTipoPuertoEfectivoAttribute(): string
    {
        $t = strtolower((string) $this->tipo_puerto);

        return in_array($t, self::TIPOS_PUERTO, true) ? $t : 'sfp';
    }

    public function getHilosOcupadosAttribute(): int
    {
        return $this->hilosOcupados();
    }

    public function device()
    {
        return $this->belongsTo(MapaRedDevice::class, 'device_id');
    }

    public function client()
    {
        return $this->belongsTo(ClientMainInformation::class, 'client_id');
    }

    public function connections_from()
    {
        return $this->morphMany(MapaRedDevicePortConnection::class, 'from');
    }

    public function connections_to()
    {
        return $this->morphMany(MapaRedDevicePortConnection::class, 'to');
    }

    public function getSelectedAttribute()
    {
        return false;
    }

    public function getModelTypeAttribute()
    {
        return $this::class;
    }

    public function getDeviceTypeAttribute()
    {
        return $this->device?->type;
    }

    public function getElementIdAttribute()
    {
        return sprintf('%s-port-%s-%d', $this->device?->type, $this->type, $this->id);
    }
}
