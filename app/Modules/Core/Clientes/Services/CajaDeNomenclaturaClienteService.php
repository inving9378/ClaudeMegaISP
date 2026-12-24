<?php

namespace App\Modules\Core\Clientes\Services;

use Illuminate\Support\Facades\DB;

/**
 * #1933 (Nomenclatura automática 6/6) — resuelve la caja del Mapa de red a la que apunta la nomenclatura de un
 * cliente (liga fila de `nomenclatures` → `mapared_layers`, por id). Solo lectura.
 * `enlace` lleva a la ruta del cliente en el mapa (#3353), que lo identifica por `client_main_information.id`.
 * Solo viene si la caja existe, es de segundo nivel y está en Red, y el usuario puede ver Mapa de red.
 */
class CajaDeNomenclaturaClienteService
{
    public const PERMISO_MAPA = 'mapa_red.caja.view';

    /** @return array{nomenclatura:?string,layer_id:?int,ligada:bool,enlace:?string} */
    public function deCliente(int $clientId, ?object $usuario = null): array
    {
        $fila = DB::table('nomenclatures')->where('client_id', $clientId)->orderBy('id')->first(['name', 'mapared_layer_id']);
        if (! $fila) {
            return ['nomenclatura' => null, 'layer_id' => null, 'ligada' => false, 'enlace' => null];
        }

        $layerId = $fila->mapared_layer_id
            ? DB::table('mapared_layers')->where('id', $fila->mapared_layer_id)
                ->where('dialog', 'service_box')->where('classification', 'network')->value('id')
            : null;
        $ligada = $layerId !== null;
        $puede = $usuario && method_exists($usuario, 'can') && $usuario->can(self::PERMISO_MAPA);
        $fichaId = $ligada && $puede
            ? DB::table('client_main_information')->where('client_id', $clientId)->whereNull('deleted_at')->orderBy('id')->value('id')
            : null;

        return [
            'nomenclatura' => $fila->name,
            'layer_id' => $ligada ? (int) $layerId : null,
            'ligada' => $ligada,
            'enlace' => $fichaId ? '/mapa-red?nodo=cliente:' . (int) $fichaId : null,
        ];
    }
}
