<?php

namespace App\Modules\Addons\Subastas\Services;

use App\Modules\Addons\Subastas\Events\AvisoMartillero;
use Carbon\Carbon;
use DomainException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;

/**
 * Estado del lote en vivo guardado en el servidor (caché) con los avisos
 * «A la una» / «A las dos». Todas las pantallas calculan el contador con
 * la hora de fin que fija el servidor (`vence_en`).
 */
class SalaVivoService
{
    public const RECIBIENDO = 'recibiendo_pujas';
    public const UNA = 'a_la_una';
    public const DOS = 'a_las_dos';
    public const VENDIDO = 'vendido';

    public const SEGUNDOS_POR_OMISION = 10;

    private const TTL_SEGUNDOS = 86400;

    private ?Repository $cache;

    private ?Dispatcher $eventos;

    public function __construct(?Repository $cache = null, ?Dispatcher $eventos = null)
    {
        $this->cache = $cache;
        $this->eventos = $eventos;
    }

    private function difundir(AvisoMartillero $aviso): void
    {
        $this->eventos ? $this->eventos->dispatch($aviso) : event($aviso);
    }

    public function iniciar(int $loteId, float $base = 0, int $segundos = self::SEGUNDOS_POR_OMISION): array
    {
        return $this->guardar($loteId, [
            'lote_id' => $loteId,
            'estado' => self::RECIBIENDO,
            'puja_actual' => $base,
            'segundos' => max(1, $segundos),
            'vence_en' => null,
        ]);
    }

    public function estado(int $loteId): ?array
    {
        return $this->store()->get($this->llave($loteId));
    }

    public function aLaUna(int $loteId): array
    {
        return $this->avisar($loteId, self::UNA);
    }

    public function aLasDos(int $loteId): array
    {
        return $this->avisar($loteId, self::DOS);
    }

    /** Puja válida (mayor a la actual): cancela el aviso en curso y vuelve a recibir pujas. */
    public function pujar(int $loteId, float $monto): bool
    {
        $e = $this->requerir($loteId);
        if ($e['estado'] === self::VENDIDO || $monto <= $e['puja_actual']) {
            return false;
        }
        $huboAviso = $e['estado'] !== self::RECIBIENDO;
        $e['puja_actual'] = $monto;
        $e['estado'] = self::RECIBIENDO;
        $e['vence_en'] = null;
        $this->guardar($loteId, $e);
        if ($huboAviso) {
            $this->difundir(new AvisoMartillero($loteId, self::RECIBIENDO, null, $e['segundos']));
        }

        return true;
    }

    /** Vendido solo tras «A las dos» o con el contador vencido. */
    public function puedeVender(int $loteId): bool
    {
        $e = $this->estado($loteId);
        if (!$e || $e['estado'] === self::RECIBIENDO || $e['estado'] === self::VENDIDO) {
            return false;
        }

        return $e['estado'] === self::DOS || Carbon::now()->timestamp >= $e['vence_en'];
    }

    public function vender(int $loteId): array
    {
        if (!$this->puedeVender($loteId)) {
            throw new DomainException('Aún no se puede dar Vendido: falta el aviso «A las dos» o que venza el contador.');
        }
        $e = $this->requerir($loteId);
        $e['estado'] = self::VENDIDO;
        $e['vence_en'] = null;

        return $this->guardar($loteId, $e);
    }

    private function avisar(int $loteId, string $aviso): array
    {
        $e = $this->requerir($loteId);
        if ($e['estado'] === self::VENDIDO) {
            throw new DomainException('El lote ya fue vendido.');
        }
        $e['estado'] = $aviso;
        $e['vence_en'] = Carbon::now()->timestamp + $e['segundos'];
        $this->guardar($loteId, $e);
        $this->difundir(new AvisoMartillero($loteId, $aviso, $e['vence_en'], $e['segundos']));

        return $e;
    }

    private function requerir(int $loteId): array
    {
        return $this->estado($loteId) ?? throw new DomainException('El lote no está en vivo.');
    }

    private function guardar(int $loteId, array $estado): array
    {
        $this->store()->put($this->llave($loteId), $estado, self::TTL_SEGUNDOS);

        return $estado;
    }

    private function store(): Repository
    {
        return $this->cache ?? Cache::store();
    }

    private function llave(int $loteId): string
    {
        return 'subastas:sala_vivo:lote:' . $loteId;
    }
}
