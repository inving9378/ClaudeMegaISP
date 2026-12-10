<?php

namespace App\Modules\Addons\IA\Services\Conocimiento\Lectores;

use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Módulo Clientes: los datos del cliente con el que habla la IA, y nunca los de otro (decisión de
 * Irving, 10-dic). Es lo que antes armaban por su lado Soporte por WhatsApp y María: nombre,
 * estado del servicio, planes con su precio, saldo, fechas de pago y corte, referencia para pagar y
 * último pago.
 *
 * Saldo: en el sistema, negativo = debe y positivo = saldo a favor (BillingPauseService, el
 * mini-teléfono). Antes Soporte lo ponía siempre como «Deuda pendiente», también a quien tenía
 * saldo a favor.
 *
 * Si la IA habla con alguien que no es cliente (o escribe de un número que no está registrado), no
 * ve ninguna cuenta: si es cliente, se canaliza; si no, junta sus datos para darlo de alta como
 * prospecto.
 */
class LectorClientes implements LectorModulo
{
    public function titulo(): string
    {
        return 'Información del cliente';
    }

    public function descripcion(): string
    {
        return 'Solo el cliente con el que habla, identificado por su teléfono: nombre, estado del servicio, planes, saldo, fechas de pago y corte, referencia para pagar y último pago.';
    }

    public function leer(array $contexto): ?string
    {
        $id = (int) ($contexto['cliente_id'] ?? 0);
        if ($id <= 0 || !($datos = $this->datos($id))) {
            return in_array($contexto['canal'] ?? '', ['whatsapp', 'voz'], true) ? self::desconocido() : null;
        }

        $lineas = ['- Nombre: ' . ($datos['nombre'] ?: 'sin nombre registrado')];
        $lineas[] = '- Estado del servicio: ' . match ($datos['estado']) {
            'Activo' => 'activo',
            'Bloqueado' => 'suspendido (bloqueado), normalmente por falta de pago; se reactiva al pagar',
            'Inactivo' => 'inactivo (sin servicio activo); para activarlo, lo atiende un asesor',
            'Cancelado' => 'cancelado (dado de baja); para volver a contratar, lo atiende un asesor',
            '' => 'sin estado registrado',
            default => mb_strtolower($datos['estado']),
        };
        foreach ($datos['servicios'] as $s) {
            $lineas[] = '- Plan contratado: ' . $s['plan'] . ($s['precio'] > 0 ? ' (' . self::pesos($s['precio']) . ' al mes)' : '');
        }
        $saldo = $datos['saldo'];
        $lineas[] = '- Saldo: ' . match (true) {
            $saldo < -0.009 => 'debe ' . self::pesos(abs($saldo)),
            $saldo > 0.009 => 'tiene ' . self::pesos($saldo) . ' a favor (no debe nada)',
            default => 'al corriente (no debe nada)',
        };
        if ($datos['fecha_pago']) {
            $lineas[] = '- Fecha de pago: ' . $datos['fecha_pago'];
        }
        if ($datos['fecha_corte']) {
            $lineas[] = '- Fecha de corte: ' . $datos['fecha_corte'];
        }
        if ($datos['referencia']) {
            $lineas[] = '- Referencia para pagar en banco o tienda: ' . $datos['referencia'];
        }
        $lineas[] = '- Último pago: ' . ($datos['ultimo_pago'] ?? 'sin pagos registrados');
        if ($datos['cliente_desde']) {
            $lineas[] = '- Cliente desde: ' . $datos['cliente_desde'];
        }

        return implode("\n", $lineas);
    }

    /** Lo que se le dice a la IA cuando no sabe con quién habla. */
    public static function desconocido(): string
    {
        return "No se encontró un cliente con este número: no puedes ver datos de ninguna cuenta.\n"
            . "- Si dice ser cliente (escribe o llama de otro número): pídele su nombre completo y dile que un asesor revisa su cuenta. No le des datos de ninguna cuenta.\n"
            . '- Si no es cliente y le interesa el servicio: junta sus datos para darlo de alta como prospecto (nombre completo, calle y número, colonia, código postal, municipio, estado y correo), uno a la vez y sin volver a pedir lo que ya dio.';
    }

    /**
     * @return array{nombre: string, estado: string, servicios: array<int, array{plan: string, precio: float}>, saldo: float,
     *               fecha_pago: ?string, fecha_corte: ?string, referencia: ?string, ultimo_pago: ?string, cliente_desde: ?string}|null
     */
    public function datos(int $clienteId): ?array
    {
        $cliente = DB::table('clients')->where('id', $clienteId)->whereNull('deleted_at')->first(['id', 'fecha_pago', 'fecha_corte', 'created_at']);
        if (!$cliente) {
            return null;
        }
        $main = DB::table('client_main_information')->where('client_id', $clienteId)->whereNull('deleted_at')
            ->first(['name', 'father_last_name', 'mother_last_name', 'estado']);

        // El nombre del plan: la descripción del servicio o, si está vacía (casi la mitad), el del
        // plan de internet.
        $servicios = DB::table('client_internet_services as s')
            ->leftJoin('internets as i', 'i.id', '=', 's.internet_id')
            ->where('s.client_id', $clienteId)
            ->whereIn('s.estado', ['Activo', 'Activado'])
            ->orderBy('s.id')
            ->limit(5)
            ->get(['s.description', 'i.title', 's.price'])
            ->map(fn ($s) => ['plan' => trim((string) ($s->description ?: $s->title)), 'precio' => (float) $s->price])
            ->filter(fn ($s) => $s['plan'] !== '')
            ->values()
            ->all();

        $saldo = (float) DB::table('balances')
            ->where('balanceable_id', $clienteId)
            ->where('balanceable_type', Client::class)
            ->value('amount');

        $pago = DB::table('payments')
            ->where('paymentable_id', $clienteId)
            ->where('paymentable_type', Client::class)
            ->whereNull('deleted_at')
            ->orderByDesc('date')
            ->first(['date', 'amount']);

        $referencia = null;
        if (class_exists(\App\Modules\Addons\Payments\Services\PaymentReferenceService::class)) {
            try {
                $referencia = \App\Modules\Addons\Payments\Services\PaymentReferenceService::build($clienteId);
            } catch (\Throwable) {
                $referencia = null;
            }
        }

        return [
            'nombre' => trim(implode(' ', array_filter([$main->name ?? '', $main->father_last_name ?? '', $main->mother_last_name ?? '']))),
            'estado' => (string) ($main->estado ?? ''),
            'servicios' => $servicios,
            'saldo' => round($saldo, 2),
            'fecha_pago' => self::fecha($cliente->fecha_pago ?? null),
            'fecha_corte' => self::fecha($cliente->fecha_corte ?? null),
            'referencia' => $referencia ?: null,
            'ultimo_pago' => $pago ? self::pesos((float) $pago->amount) . ' el ' . (self::fecha($pago->date) ?? (string) $pago->date) : null,
            'cliente_desde' => self::fecha($cliente->created_at ?? null),
        ];
    }

    public static function pesos(float $monto): string
    {
        return '$' . number_format($monto, 2) . ' MXN';
    }

    /** «2026-11-30 23:59:59» → «30/11/2026». Las fechas de `clients` y `payments` son texto (legado). */
    public static function fecha(?string $valor): ?string
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})/', trim((string) $valor), $m)) {
            return null;
        }
        try {
            return Carbon::parse($m[1])->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }
}
