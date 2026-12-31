<?php

namespace App\Modules\Addons\GestionRed\Olt\Contratos;

use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\GestionRed\Olt\ResultadoOlt;

/**
 * Lo que un conector aporta al servicio de OLT de MegaISP: llenar la copia local y ejecutar
 * acciones sobre los equipos. Los datos de entrada usan nombres de MegaISP; lo propio del
 * proveedor no sale del conector. Hoy: SmartOLT por API. Después: uno nativo contra la OLT.
 */
interface ConectorOlt
{
    /** Partes de la copia local que se pueden sincronizar. */
    public const PARTES = ['temperaturas', 'senales', 'estados', 'sin_configurar', 'interrupciones', 'onus'];

    /** Nombre que se muestra como origen del dato. */
    public function nombre(): string;

    public function vocabulario(): VocabularioOlt;

    /** false = la red está en solo lectura y ninguna acción debe salir. */
    public function puedeEscribir(): bool;

    /** @param string $parte una de self::PARTES; $oltId solo aplica a «onus» y «sin_configurar». */
    public function sincronizar(string $parte, ?int $oltId = null): ResultadoOlt;

    /** @return array{ok: bool, error: string} salud de la conexión desde el último reinicio. */
    public function estadoConexion(): array;

    public function reiniciarSeguimientoConexion(): void;

    public function reiniciar(OltOnu $onu): ResultadoOlt;

    /** @param array{perfil_subida: string, perfil_bajada: string} $datos */
    public function cambiarPerfil(OltOnu $onu, array $datos): ResultadoOlt;

    /**
     * @param array $datos olt, tipo_pon, tarjeta, puerto, numero_serie, tipo, nombre, id_externo, modo,
     *                     zona y, opcionales, vlan, svlan, cvlan, caja, puerto_caja, direccion,
     *                     perfil_subida, perfil_bajada.
     */
    public function autorizar(array $datos): ResultadoOlt;
}
