<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\GeneralNotification;
use App\Models\User;
use App\Notifications\StandardNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * #2538 — «Mi inventario» del colaborador (pantalla 6 de #2516), en su ficha de Talento.
 * Todo se filtra por el usuario de la sesión (nunca por un id que mande el navegador).
 * Pestañas: herramientas, material y préstamos; las entregas pendientes salen de #2537 (EntregaColaboradorService).
 * «Devolver» y «Solicitar cambio por desgaste» solo dejan la solicitud para el responsable del almacén:
 * el movimiento físico lo hace el almacén (devolución) o E7 (cambio).
 * Detrás de la misma clave que #2537: config('inventario.entregas_colaborador.activo').
 */
class MiInventarioService
{
    public const POR_PAGINA = 25;

    public const PESTANAS = ['herramientas', 'material', 'prestamos'];

    public static function activo(): bool
    {
        return EntregaColaboradorService::activo();
    }

    /** Una pestaña paginada en servidor + lo pendiente de confirmar + conteos de las pestañas. */
    public function datos(int $userId, string $pestana, int $pagina = 1): array
    {
        $pestana = in_array($pestana, self::PESTANAS, true) ? $pestana : 'herramientas';
        $pagina = max(1, $pagina);
        $res = $pestana === 'prestamos' ? $this->prestamos($userId, $pagina) : $this->existencias($userId, $pestana === 'herramientas', $pagina);

        return $res + [
            'pestana' => $pestana,
            'pagina' => $pagina,
            'por_pagina' => self::POR_PAGINA,
            'conteos' => [
                'herramientas' => (clone $this->qExistencias($userId, true))->count(),
                'material' => (clone $this->qExistencias($userId, false))->count(),
                'prestamos' => (clone $this->qPrestamos($userId))->count(),
            ],
            'pendientes' => (new EntregaColaboradorService())->misPendientes($userId),
        ];
    }

    /** Lo que el colaborador tiene a su cargo (existencia a su nombre), separado por categoría del tipo de artículo. */
    private function qExistencias(int $userId, bool $herramientas)
    {
        return DB::table('inventory_item_stocks as s')
            ->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->leftJoin('inventory_item_types as t', 't.id', '=', 'i.inventory_item_type_id')
            ->where('s.modelable_type', User::class)->where('s.modelable_id', $userId)->where('s.current_stock', '>', 0)
            ->when($herramientas,
                fn ($q) => $q->where('t.categoria', 'herramienta'),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('t.categoria')->orWhere('t.categoria', '!=', 'herramienta')));
    }

    private function existencias(int $userId, bool $herramientas, int $pagina): array
    {
        $q = $this->qExistencias($userId, $herramientas);
        $total = (clone $q)->count();
        $filas = $q->orderBy('i.name')->forPage($pagina, self::POR_PAGINA)
            ->get(['s.inventory_item_id', 'i.name as articulo', 't.name as tipo', 's.current_stock', 's.condition', 's.updated_at']);
        // Solicitudes de cambio abiertas de los artículos de esta página, en una sola consulta (#2528).
        $cambios = DB::table('inventario_solicitudes_colaborador')->where('user_id', $userId)
            ->where('tipo', 'cambio_desgaste')->where('estado', 'pendiente')
            ->whereIn('inventory_item_id', $filas->pluck('inventory_item_id')->all() ?: [0])
            ->pluck('created_at', 'inventory_item_id');

        return [
            'total' => $total,
            'filas' => $filas->map(fn ($f) => [
                'inventory_item_id' => (int) $f->inventory_item_id, 'articulo' => $f->articulo, 'tipo' => $f->tipo,
                'cantidad' => (float) $f->current_stock, 'condicion' => $f->condition, 'desde' => $f->updated_at,
                'cambio_solicitado_at' => $cambios[$f->inventory_item_id] ?? null,
            ])->all(),
        ];
    }

    /** Préstamos aceptados que el colaborador sigue teniendo y que no se han devuelto en el almacén. */
    private function qPrestamos(int $userId)
    {
        return DB::table('inventario_entrega_lineas as l')
            ->join('inventario_entregas as e', 'e.id', '=', 'l.entrega_id')
            ->join('inventory_items as i', 'i.id', '=', 'l.inventory_item_id')
            ->join('inventory_item_stocks as s', function ($j) use ($userId) {
                $j->on('s.inventory_item_id', '=', 'l.inventory_item_id')
                    ->where('s.modelable_type', '=', User::class)->where('s.modelable_id', '=', $userId);
            })
            ->leftJoin('inventory_stores as a', 'a.id', '=', 'e.inventory_store_id')
            ->where('e.origen', 'colaborador')->where('e.estado', 'aceptada')->where('e.tecnico_user_id', $userId)
            ->where('l.forma', 'prestamo')->where('s.current_stock', '>', 0)
            ->whereNotExists(fn ($q) => $q->from('inventario_solicitudes_colaborador as d')
                ->whereColumn('d.entrega_linea_id', 'l.id')->where('d.tipo', 'devolucion')->where('d.estado', 'atendida'));
    }

    private function prestamos(int $userId, int $pagina): array
    {
        $q = $this->qPrestamos($userId);
        $total = (clone $q)->count();
        $filas = $q->orderBy('l.regreso_at')->forPage($pagina, self::POR_PAGINA)
            ->get(['l.id', 'e.folio', 'a.name as almacen', 'i.name as articulo', 'l.inventory_item_id', 'l.cantidad', 'l.regreso_at']);
        $devoluciones = DB::table('inventario_solicitudes_colaborador')->where('tipo', 'devolucion')->where('estado', 'pendiente')
            ->whereIn('entrega_linea_id', $filas->pluck('id')->all() ?: [0])->pluck('created_at', 'entrega_linea_id');
        $hoy = now()->toDateString();

        return [
            'total' => $total,
            'filas' => $filas->map(fn ($f) => [
                'linea_id' => (int) $f->id, 'folio' => $f->folio, 'almacen' => $f->almacen, 'articulo' => $f->articulo,
                'inventory_item_id' => (int) $f->inventory_item_id, 'cantidad' => (float) $f->cantidad, 'regreso_at' => $f->regreso_at,
                'vencido' => $f->regreso_at && $f->regreso_at < now()->toDateTimeString(),
                'regresa_hoy' => $f->regreso_at && substr($f->regreso_at, 0, 10) === $hoy,
                'devolucion_solicitada_at' => $devoluciones[$f->id] ?? null,
            ])->all(),
        ];
    }

    /** «Devolver»: deja la devolución del préstamo pendiente para el almacén (lo recibe físicamente y lo registra). */
    public function solicitarDevolucion(int $lineaId, User $u, ?string $nota = null): int
    {
        $l = (clone $this->qPrestamos((int) $u->id))->where('l.id', $lineaId)
            ->first(['l.id', 'l.inventory_item_id', 'l.cantidad', 'e.inventory_store_id', 'e.folio', 'i.name as articulo']);
        abort_unless($l, 404, 'Ese préstamo no está a tu nombre.');
        if ($this->abierta('devolucion', (int) $u->id, ['entrega_linea_id' => $lineaId])) {
            throw ValidationException::withMessages(['linea' => 'Ya pediste devolver este préstamo; el almacén lo tiene pendiente.']);
        }
        $id = $this->registrar('devolucion', $u, (int) $l->inventory_item_id, $l->inventory_store_id, (float) $l->cantidad, $nota, $lineaId);
        $this->avisar($l->inventory_store_id, 'Devolución de préstamo: ' . $l->articulo . ' (' . $l->folio . ')',
            $this->nombre($u) . ' va a devolver ' . (float) $l->cantidad . '.' . ($nota ? ' Nota: ' . $nota : ''), 'inv-dev-' . $id, $id);

        return $id;
    }

    /** «Solicitar cambio por desgaste» de una herramienta a su cargo. El cambio en sí va en E7. */
    public function solicitarCambio(int $itemId, User $u, string $motivo): int
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe por qué necesita cambio.']);
        }
        $f = (clone $this->qExistencias((int) $u->id, true))->where('s.inventory_item_id', $itemId)->first(['i.name as articulo']);
        abort_unless($f, 404, 'Esa herramienta no está a tu cargo.');
        if ($this->abierta('cambio_desgaste', (int) $u->id, ['inventory_item_id' => $itemId])) {
            throw ValidationException::withMessages(['motivo' => 'Ya pediste el cambio de esta herramienta; el almacén lo tiene pendiente.']);
        }
        // Almacén: el de la última entrega aceptada de ese artículo a esta persona (si la hay).
        $storeId = DB::table('inventario_entregas as e')->join('inventario_entrega_lineas as l', 'l.entrega_id', '=', 'e.id')
            ->where('e.tecnico_user_id', $u->id)->where('e.estado', 'aceptada')->where('l.inventory_item_id', $itemId)
            ->orderByDesc('e.id')->value('e.inventory_store_id');
        $id = $this->registrar('cambio_desgaste', $u, $itemId, $storeId, 1, trim($motivo), null);
        // #2542: con E7 encendido, el almacén lo ve y lo procesa en «Cambios por desgaste».
        (new CambioDesgasteService())->registrarDesdeMiInventario((int) $u->id, $itemId, 1, trim($motivo));
        $this->avisar($storeId, 'Cambio por desgaste: ' . $f->articulo, $this->nombre($u) . ' pide cambio. Motivo: ' . trim($motivo), 'inv-cambio-' . $id, $id);

        return $id;
    }

    private function abierta(string $tipo, int $userId, array $where): bool
    {
        return DB::table('inventario_solicitudes_colaborador')->where('tipo', $tipo)->where('user_id', $userId)
            ->where('estado', 'pendiente')->where($where)->exists();
    }

    private function registrar(string $tipo, User $u, int $itemId, $storeId, float $cantidad, ?string $motivo, ?int $lineaId): int
    {
        return (int) DB::table('inventario_solicitudes_colaborador')->insertGetId([
            'tipo' => $tipo, 'estado' => 'pendiente', 'user_id' => $u->id, 'inventory_item_id' => $itemId,
            'inventory_store_id' => $storeId ?: null, 'entrega_linea_id' => $lineaId, 'cantidad' => $cantidad,
            'motivo' => $motivo, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function nombre(User $u): string
    {
        return trim($u->name . ' ' . $u->father_last_name) ?: 'El colaborador';
    }

    /** Aviso interno (campana) a los responsables del almacén; sin WhatsApp. */
    private function avisar($storeId, string $titulo, string $texto, string $code, int $solicitudId): void
    {
        $users = $storeId ? (new StockMinimoService())->responsables((int) $storeId) : collect();
        if ($users->isEmpty()) {
            return;
        }
        $nt = new GeneralNotification();
        $nt->priority = 'Media';
        $nt->title = $titulo;
        $nt->description = $texto;
        $nt->code = $code;
        $nt->base_url = '/inventory/entregas_colaborador';
        $nt->model = 'InventarioSolicitudColaborador';
        $nt->model_id = $solicitudId;
        $nt->save();
        Notification::send($users, new StandardNotification($nt));
    }
}
