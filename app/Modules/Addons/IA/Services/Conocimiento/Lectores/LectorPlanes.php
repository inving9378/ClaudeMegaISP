<?php

namespace App\Modules\Addons\IA\Services\Conocimiento\Lectores;

use App\Modules\Addons\Planes\Services\CatalogoPlanesInternet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Módulo Planes: los planes de internet a la venta (#2363), con precio, IVA y velocidades. Es lo
 * que antes armaba cada bot de WhatsApp por su lado. Se recuerda 5 minutos para no consultar la
 * base con cada mensaje.
 */
class LectorPlanes implements LectorModulo
{
    public const CACHE = 'ia.modulos.planes_a_la_venta';

    public const SIN_PLANES = '(no hay planes cargados — responder "un asesor te informará sobre nuestros planes")';

    public function titulo(): string
    {
        return 'Planes de internet a la venta';
    }

    public function descripcion(): string
    {
        return 'Los planes de internet con la casilla «A la venta»: nombre, precio, si incluye IVA y velocidades.';
    }

    public function leer(array $contexto): ?string
    {
        $planes = Cache::remember(self::CACHE, now()->addMinutes(5), fn () => $this->planes());

        return $planes ? json_encode($planes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : self::SIN_PLANES;
    }

    /** @return array<int, array<string, mixed>> */
    public function planes(): array
    {
        return CatalogoPlanesInternet::soloALaVenta(DB::table('internets'))
            ->orderBy('price')
            ->get(['title', 'price', 'download_speed', 'upload_speed', 'tax_include'])
            ->map(function ($p) {
                $plan = [
                    'nombre' => $p->title,
                    'precio_mxn' => (float) $p->price,
                    'iva_incluido' => (bool) $p->tax_include,
                ];
                // Las velocidades están en kbps; 0 se omite para no decir «0 Mbps».
                if ($bajada = CatalogoPlanesInternet::mbps($p->download_speed)) {
                    $plan['mbps_descarga'] = $bajada;
                }
                if ($subida = CatalogoPlanesInternet::mbps($p->upload_speed)) {
                    $plan['mbps_subida'] = $subida;
                }

                return $plan;
            })
            ->all();
    }
}
