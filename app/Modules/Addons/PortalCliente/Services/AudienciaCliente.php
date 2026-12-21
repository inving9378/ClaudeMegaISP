<?php

namespace App\Modules\Addons\PortalCliente\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A qué «tipo de usuario» pertenece un cliente, para decidir qué promociones de la app le salen (19-dic-2026):
 *
 * - segmento: el de su ficha (client_additional_information.segmento_id → crm_segmentos.codigo); sin él, el
 *   `tipo_cliente` de la ficha (residencial, negocio, pyme, dedicado); sin nada, Residencial;
 * - estado de pago: bloqueado (su ficha dice Bloqueado), con adeudo (tiene facturas Atrasadas, lo mismo que el portal
 *   cuenta como «vencidas») o al corriente;
 * - servicios: lo que tiene contratado y no está eliminado ni desactivado.
 */
class AudienciaCliente
{
    public const ESTADOS_PAGO = [
        'al_corriente' => 'Al corriente',
        'con_adeudo'   => 'Con adeudo',
        'bloqueado'    => 'Bloqueado',
    ];

    public const SERVICIOS = [
        'internet'      => 'Internet',
        'telefonia'     => 'Telefonía',
        'paquete'       => 'Paquete',
        'personalizado' => 'Personalizado',
    ];

    /** Tabla de cada tipo de servicio. */
    private const TABLAS_SERVICIO = [
        'internet'      => 'client_internet_services',
        'telefonia'     => 'client_voz_services',
        'paquete'       => 'client_bundle_services',
        'personalizado' => 'client_custom_services',
    ];

    /** Estados de servicio que ya no cuentan como contratados. */
    public const SERVICIO_FUERA = ['Eliminado', 'Desactivado'];

    private const TIPO_A_SEGMENTO = ['residencial' => 'RES', 'negocio' => 'NEG', 'pyme' => 'PYME', 'dedicado' => 'DED'];

    /** Los del catálogo de CRM empresarial, por si su tabla no existe o está vacía. */
    private const SEGMENTOS_BASE = ['RES' => 'Residencial', 'NEG' => 'Negocio', 'PYME' => 'PyME', 'DED' => 'Dedicado'];

    /** @return array<string, string> codigo => nombre, de los segmentos activos */
    public function segmentos(): array
    {
        $activos = Schema::hasTable('crm_segmentos')
            ? DB::table('crm_segmentos')->where('activo', true)->orderBy('orden')->pluck('nombre', 'codigo')->all()
            : [];

        return $activos ?: self::SEGMENTOS_BASE;
    }

    /** Lo que ve la pantalla de Promociones para elegir a quién va cada una. */
    public function catalogo(): array
    {
        $lista = fn (array $m) => collect($m)->map(fn ($nombre, $codigo) => ['codigo' => $codigo, 'nombre' => $nombre])->values();

        return [
            'segmentos'    => $lista($this->segmentos()),
            'estados_pago' => $lista(self::ESTADOS_PAGO),
            'servicios'    => $lista(self::SERVICIOS),
        ];
    }

    /**
     * @param  object  $cmi  fila de client_main_information (o PortalClient) con client_id y estado
     * @return array{segmento: string, estado_pago: string, servicios: array<int, string>}
     */
    public function perfil(object $cmi): array
    {
        $clientId = (int) $cmi->client_id;

        return [
            'segmento'    => $this->segmentoDe($clientId),
            'estado_pago' => $this->estadoPagoDe($clientId, (string) ($cmi->estado ?? '')),
            'servicios'   => $this->serviciosDe($clientId),
        ];
    }

    public function segmentoDe(int $clientId): string
    {
        $ficha = Schema::hasTable('client_additional_information')
            ? DB::table('client_additional_information')->where('client_id', $clientId)->whereNull('deleted_at')
                ->orderByDesc('id')->first()
            : null;

        if ($ficha && ! empty($ficha->segmento_id ?? null) && Schema::hasTable('crm_segmentos')) {
            $codigo = DB::table('crm_segmentos')->where('id', $ficha->segmento_id)->value('codigo');
            if ($codigo) {
                return $codigo;
            }
        }

        return self::TIPO_A_SEGMENTO[mb_strtolower(trim((string) ($ficha->tipo_cliente ?? '')))] ?? 'RES';
    }

    public function estadoPagoDe(int $clientId, string $estadoFicha): string
    {
        if (mb_strtolower(trim($estadoFicha)) === 'bloqueado') {
            return 'bloqueado';
        }

        return $this->vencidas($clientId)['conteo'] > 0 ? 'con_adeudo' : 'al_corriente';
    }

    /** @return array{conteo: int, monto: float} facturas Atrasadas, como «Facturas vencidas» del portal */
    public function vencidas(int $clientId): array
    {
        $f = DB::table('client_invoices')->where('client_id', $clientId)->where('estado', 'Atrasado')
            ->selectRaw('COUNT(*) as conteo, COALESCE(SUM(total), 0) as monto')->first();

        return ['conteo' => (int) ($f->conteo ?? 0), 'monto' => round((float) ($f->monto ?? 0), 2)];
    }

    /** @return array<int, string> */
    public function serviciosDe(int $clientId): array
    {
        $tiene = [];
        foreach (self::TABLAS_SERVICIO as $tipo => $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            $q = DB::table($tabla)->where('client_id', $clientId)->whereNotIn('estado', self::SERVICIO_FUERA);
            if (Schema::hasColumn($tabla, 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($q->exists()) {
                $tiene[] = $tipo;
            }
        }

        return $tiene;
    }
}
