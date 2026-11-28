<?php

namespace App\Modules\Addons\MapaRed\Contracts;

/**
 * #1608 — capa intermedia con CONTRATO FIJO entre el Mapa de Red y los datos de las OLT (tarjetas, puertos
 * PON y ONUs). El mapa solo conoce esta interfaz: hoy la alimenta SmartOLT (FuenteDatosOltSmartOlt, que lee
 * las tablas que sincroniza); cuando llegue el módulo OLT nativo se cambia la fuente en config
 * (mapared.fuente_olt) y el mapa no se toca. Solo lectura.
 */
interface FuenteDatosOlt
{
    /** Identificador de la fuente («smartolt», luego «nativo»…). */
    public function origen(): string;

    /** @return array<int, array{id:int, nombre:string, modelo:?string}> OLTs disponibles para ligar. */
    public function olts(): array;

    /** @return array{id:int, nombre:string, modelo:?string}|null */
    public function olt(int $oltId): ?array;

    /**
     * Tarjetas de servicio PON de una OLT, en orden de slot.
     * @return array<int, array{slot:int, tipo:?string, puertos:?int, estado:?string}>
     */
    public function tarjetasPon(int $oltId): array;

    /**
     * Puertos PON de una OLT (slot/puerto como los rotula la OLT).
     * @return array<int, array{slot:int, puerto:int, estado:?string, onus:?int, onus_en_linea:?int, tx_dbm:?float}>
     */
    public function puertosPon(int $oltId): array;

    /**
     * ONUs de una OLT, opcionalmente de un slot/puerto (para la luz y la potencia real, después).
     * @return array<int, array{sn:?string, slot:int, puerto:int, onu:?string, estado:?string, rx_dbm:?float, cliente_id:?int}>
     */
    public function onus(int $oltId, ?int $slot = null, ?int $puerto = null): array;
}
