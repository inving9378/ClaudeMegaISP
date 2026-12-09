<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\GeneralNotification;
use App\Models\InventoryStore;
use App\Models\User;
use App\Notifications\StandardNotification;
use App\Http\Controllers\Utils\ComunConstantsController as C;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * #2537 — Entrega a colaborador con confirmación de recibido (pantalla 5 de #2516). EXTIENDE el flujo de #2487:
 * mismo documento con folio, mismos movimientos pendientes y misma reserva (= «apartado»).
 *  - Nace «pendiente»: la existencia sigue en el almacén pero apartada (no se puede entregar a otra persona).
 *  - Aceptar (portal del colaborador, código en almacén o excepción del responsable) = la existencia pasa al colaborador.
 *  - Rechazar con motivo o vencer (24 h, tarea programada) = se libera el apartado.
 * Detrás de config('inventario.entregas_colaborador.activo').
 */
class EntregaColaboradorService extends EntregaMaterialService
{
    public const FORMAS = ['material' => 'Material', 'herramienta' => 'Herramienta a cargo', 'prestamo' => 'Préstamo o comodato'];
    public const ESTADOS_ARTICULO = ['nuevo' => 'Nuevo', 'bueno' => 'Bueno', 'usado' => 'Usado', 'danado' => 'Con daño'];

    public static function activo(): bool
    {
        return (bool) config('inventario.entregas_colaborador.activo', false);
    }

    /**
     * @param array<int,array{inventory_item_id:int,cantidad:float,forma:string,estado_articulo?:string,regreso_at?:string}> $lineas
     */
    public function entregar(int $storeId, int $colaboradorId, array $lineas, ?User $por, ?string $nota = null): int
    {
        foreach ($lineas as $i => $l) {
            $forma = $l['forma'] ?? null;
            if (! isset(self::FORMAS[$forma])) {
                throw ValidationException::withMessages(['lineas' => 'Elige la forma de entrega de cada renglón.']);
            }
            if (isset($l['estado_articulo']) && $l['estado_articulo'] !== '' && ! isset(self::ESTADOS_ARTICULO[$l['estado_articulo']])) {
                throw ValidationException::withMessages(['lineas' => 'Estado del artículo no válido.']);
            }
            $regreso = $l['regreso_at'] ?? null;
            if ($forma === 'prestamo') {
                if (! $regreso || strtotime($regreso) === false || strtotime($regreso) <= time()) {
                    throw ValidationException::withMessages(['lineas' => 'El préstamo necesita fecha y hora de regreso futuras.']);
                }
                $lineas[$i]['regreso_at'] = date('Y-m-d H:i:s', strtotime($regreso));
            } else {
                unset($lineas[$i]['regreso_at']);
            }
            $lineas[$i]['estado_articulo'] = ($l['estado_articulo'] ?? '') ?: null;
        }
        $codigo = (string) random_int(100000, 999999);
        $id = $this->crear('ENT', $storeId, $colaboradorId, $lineas, $por, $nota, [
            'origen' => 'colaborador', 'codigo_confirmacion' => $codigo,
            'vence_at' => now()->addHours(max(1, (int) config('inventario.entregas_colaborador.horas_vencimiento', 24))),
        ]);
        $folio = DB::table('inventario_entregas')->where('id', $id)->value('folio');
        // Aviso interno al colaborador (sin WhatsApp): el código solo lo recibe él.
        $this->avisar(User::whereKey($colaboradorId)->get(), 'Entrega pendiente de confirmar: ' . $folio,
            'Tienes material por confirmar de recibido. Código para confirmarlo en el almacén: ' . $codigo . '.',
            'inv-ent-' . $id, '/inventory/entregas_colaborador', $id);

        return $id;
    }

    /** Carga una entrega de colaborador pendiente (bloqueada para la transacción). */
    private function pendienteColaborador(int $id): object
    {
        $e = $this->cargar($id);
        abort_unless(($e->origen ?? null) === 'colaborador', 404);

        return $e;
    }

    /** Portal de Talento (a): el propio colaborador acepta de recibido. */
    public function aceptarPorColaborador(int $id, ?User $u): void
    {
        DB::transaction(function () use ($id, $u) {
            $e = $this->pendienteColaborador($id);
            abort_unless($u && (int) $e->tecnico_user_id === (int) $u->id, 403, 'Solo quien recibe puede aceptar esta entrega.');
            $this->aplicarAceptacion($e, $u, 'portal');
        });
    }

    /** Almacén (b): el operador captura el código que se le mostró al colaborador. */
    public function aceptarConCodigo(int $id, string $codigo, ?User $por): void
    {
        $max = max(1, (int) config('inventario.entregas_colaborador.intentos_codigo', 5));
        $fallo = null;
        DB::transaction(function () use ($id, $codigo, $por, $max, &$fallo) {
            $e = $this->pendienteColaborador($id);
            abort_unless($por && $this->puedeOperar($e, $por), 403, 'No puedes confirmar entregas de este almacén.');
            if ((int) $e->intentos_codigo >= $max) {
                throw ValidationException::withMessages(['codigo' => 'Se agotaron los intentos del código. Usa la excepción del responsable.']);
            }
            if (! hash_equals((string) $e->codigo_confirmacion, trim($codigo))) {
                DB::table('inventario_entregas')->where('id', $id)->increment('intentos_codigo');
                $fallo = $max - (int) $e->intentos_codigo - 1;

                return; // se confirma el intento fallido antes de responder
            }
            $this->aplicarAceptacion($e, $por, 'codigo');
        });
        if ($fallo !== null) {
            throw ValidationException::withMessages(['codigo' => 'El código no coincide. Intentos restantes: ' . max(0, $fallo) . '.']);
        }
    }

    /** (c) El responsable del almacén autoriza la entrega sin confirmación; queda marcada en el registro. */
    public function aceptarPorExcepcion(int $id, string $motivo, ?User $por): void
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo de la excepción.']);
        }
        DB::transaction(function () use ($id, $motivo, $por) {
            $e = $this->pendienteColaborador($id);
            abort_unless($por && $this->esResponsable($e, $por), 403, 'Solo el responsable del almacén autoriza la excepción.');
            $this->aplicarAceptacion($e, $por, 'excepcion', ['excepcion' => true, 'excepcion_motivo' => trim($motivo), 'excepcion_por_user_id' => $por->id]);
        });
    }

    /** El colaborador rechaza con motivo: se libera el apartado. */
    public function rechazar(int $id, string $motivo, ?User $u): void
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo del rechazo.']);
        }
        DB::transaction(function () use ($id, $motivo, $u) {
            $e = $this->pendienteColaborador($id);
            abort_unless($u && (int) $e->tecnico_user_id === (int) $u->id, 403, 'Solo quien recibe puede rechazar esta entrega.');
            $this->liberar($id, C::INVENTORY_MOVEMENT_REJECTED, 'Rechazada: ' . trim($motivo));
            $this->cerrar($id, 'rechazada', $u);
            DB::table('inventario_entregas')->where('id', $id)->update(['motivo_rechazo' => trim($motivo)]);
        });
    }

    /** Tarea programada: libera las entregas pendientes que pasaron su plazo sin respuesta. */
    public function vencerPendientes(): int
    {
        $n = 0;
        $ids = DB::table('inventario_entregas')->where('origen', 'colaborador')->where('estado', 'pendiente')
            ->whereNotNull('vence_at')->where('vence_at', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$n) {
                $e = DB::table('inventario_entregas')->where('id', $id)->lockForUpdate()->first();
                if (! $e || $e->estado !== 'pendiente') {
                    return;
                }
                $this->liberar($id, C::INVENTORY_MOVEMENT_REJECTED, 'Vencida sin confirmar');
                $this->cerrar($id, 'vencida', null);
                $n++;
            });
        }

        return $n;
    }

    /**
     * Préstamos aceptados cuya fecha de regreso pasó y que el colaborador sigue teniendo: aviso interno al responsable
     * del almacén (campana), una sola vez por renglón.
     */
    public function avisarPrestamosVencidos(): int
    {
        $filas = DB::table('inventario_entrega_lineas as l')
            ->join('inventario_entregas as e', 'e.id', '=', 'l.entrega_id')
            ->join('inventory_items as i', 'i.id', '=', 'l.inventory_item_id')
            ->leftJoin('inventory_item_stocks as s', function ($j) {
                $j->on('s.inventory_item_id', '=', 'l.inventory_item_id')->on('s.modelable_id', '=', 'e.tecnico_user_id')
                    ->where('s.modelable_type', '=', self::T_USER);
            })
            ->where('e.origen', 'colaborador')->where('e.estado', 'aceptada')->where('l.forma', 'prestamo')
            ->whereNull('l.aviso_regreso_at')->where('l.regreso_at', '<=', now())->where('s.current_stock', '>', 0)
            ->get(['l.id', 'e.id as entrega_id', 'e.folio', 'e.inventory_store_id', 'e.tecnico_user_id', 'i.name as articulo', 'l.cantidad', 'l.regreso_at']);
        if ($filas->isEmpty()) {
            return 0;
        }
        $nombres = $this->nombres($filas->pluck('tecnico_user_id')->all());
        $resp = new StockMinimoService();
        $n = 0;
        foreach ($filas as $f) {
            $this->avisar($resp->responsables((int) $f->inventory_store_id), 'Préstamo vencido: ' . $f->articulo . ' (' . $f->folio . ')',
                ($nombres[$f->tecnico_user_id] ?? 'El colaborador') . ' debía regresar ' . $f->cantidad . ' el ' . $f->regreso_at . '.',
                'inv-prest-' . $f->id, '/inventory/entregas_colaborador', (int) $f->entrega_id);
            DB::table('inventario_entrega_lineas')->where('id', $f->id)->update(['aviso_regreso_at' => now()]);
            $n++;
        }

        return $n;
    }

    /** Operador del almacén (o permiso de crear movimientos si el candado por nivel está apagado). */
    public function puedeOperar(object $e, User $u): bool
    {
        if (InventoryStore::candadoPorNivel()) {
            $store = InventoryStore::find($e->inventory_store_id);
            if (! $store) {
                return false;
            }
            // Salvaguarda V1.126: sin nivel asignado en este almacén, los permisos de siempre.
            if ($store->candadoAplicaA($u)) {
                return $store->tieneNivel($u, 'operador');
            }
        }

        return $u->can('inventory_movement_add_inventory_movement') || $u->can('inventory_movement_edit_inventory_movement');
    }

    /** Responsable del almacén (usuario del almacén, miembro responsable o admin) o quien edita movimientos. */
    public function esResponsable(object $e, User $u): bool
    {
        $store = InventoryStore::find($e->inventory_store_id);

        return ($store && $store->nivelDe($u) === 'responsable') || $u->isAdmin() || $u->can('inventory_movement_edit_inventory_movement');
    }

    /** Lo que el colaborador tiene por confirmar (endpoint del portal de Talento). Incluye su propio código. */
    public function misPendientes(int $userId): array
    {
        $filas = DB::table('inventario_entregas as e')->leftJoin('inventory_stores as a', 'a.id', '=', 'e.inventory_store_id')
            ->where('e.origen', 'colaborador')->where('e.tecnico_user_id', $userId)->where('e.estado', 'pendiente')
            ->orderBy('e.vence_at')->limit(50)
            ->get(['e.id', 'e.folio', 'e.created_at', 'e.vence_at', 'e.codigo_confirmacion as codigo', 'a.name as almacen']);
        $lineas = $this->lineasDe($filas->pluck('id')->all());

        return $filas->map(fn ($e) => (array) $e + ['lineas' => $lineas[$e->id] ?? []])->all();
    }

    /** Listado paginado en servidor, sin consultas por fila (#2528). Nunca incluye el código. */
    public function listar(array $f, int $pagina = 1, int $porPagina = 25): array
    {
        $q = DB::table('inventario_entregas as e')->leftJoin('inventory_stores as a', 'a.id', '=', 'e.inventory_store_id')
            ->where('e.origen', 'colaborador')
            ->when($f['estado'] ?? null, fn ($q, $v) => $q->where('e.estado', $v))
            ->when($f['almacen'] ?? null, fn ($q, $v) => $q->where('e.inventory_store_id', (int) $v))
            ->when($f['colaborador'] ?? null, fn ($q, $v) => $q->where('e.tecnico_user_id', (int) $v))
            ->when($f['folio'] ?? null, fn ($q, $v) => $q->where('e.folio', 'like', '%' . str_replace(['%', '_'], '', $v) . '%'));
        $total = (clone $q)->count();
        $filas = $q->orderByDesc('e.id')->forPage(max(1, $pagina), $porPagina)
            ->get(['e.id', 'e.folio', 'e.estado', 'e.created_at', 'e.vence_at', 'e.inventory_store_id', 'a.name as almacen',
                'e.tecnico_user_id', 'e.entregado_por_user_id', 'e.resuelta_at', 'e.resuelta_por_user_id', 'e.confirmada_via',
                'e.excepcion', 'e.excepcion_motivo', 'e.motivo_rechazo', 'e.nota', 'e.intentos_codigo']);
        $nombres = $this->nombres($filas->flatMap(fn ($e) => [$e->tecnico_user_id, $e->entregado_por_user_id, $e->resuelta_por_user_id])->all());
        $lineas = $this->lineasDe($filas->pluck('id')->all());

        return [
            'total' => $total, 'pagina' => max(1, $pagina), 'por_pagina' => $porPagina,
            'filas' => $filas->map(fn ($e) => [
                'id' => $e->id, 'folio' => $e->folio, 'estado' => $e->estado, 'fecha' => $e->created_at, 'vence_at' => $e->vence_at,
                'almacen' => $e->almacen, 'colaborador' => $nombres[$e->tecnico_user_id] ?? '', 'entrego' => $nombres[$e->entregado_por_user_id] ?? '',
                'resuelta_at' => $e->resuelta_at, 'resolvio' => $nombres[$e->resuelta_por_user_id] ?? '', 'via' => $e->confirmada_via,
                'excepcion' => (bool) $e->excepcion, 'excepcion_motivo' => $e->excepcion_motivo, 'motivo_rechazo' => $e->motivo_rechazo,
                'nota' => $e->nota, 'lineas' => $lineas[$e->id] ?? [],
            ])->all(),
        ];
    }

    /** @return array<int,array<int,array>> renglones agrupados por entrega, en una sola consulta */
    private function lineasDe(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return DB::table('inventario_entrega_lineas as l')->join('inventory_items as i', 'i.id', '=', 'l.inventory_item_id')
            ->whereIn('l.entrega_id', $ids)->orderBy('l.id')
            ->get(['l.entrega_id', 'l.inventory_item_id', 'i.name as articulo', 'l.cantidad', 'l.forma', 'l.estado_articulo', 'l.regreso_at'])
            ->groupBy('entrega_id')->map(fn ($g) => $g->map(fn ($l) => [
                'inventory_item_id' => $l->inventory_item_id, 'articulo' => $l->articulo, 'cantidad' => (float) $l->cantidad,
                'forma' => $l->forma, 'forma_txt' => self::FORMAS[$l->forma] ?? '', 'estado_articulo' => self::ESTADOS_ARTICULO[$l->estado_articulo] ?? '',
                'regreso_at' => $l->regreso_at,
            ])->values()->all())->all();
    }

    /** @return array<int,string> */
    private function nombres(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids ? User::whereIn('id', $ids)->get(['id', 'name', 'father_last_name'])
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->name . ' ' . $u->father_last_name)])->all() : [];
    }

    private function avisar($users, string $titulo, string $texto, string $code, string $url, int $entregaId): void
    {
        if ($users->isEmpty()) {
            return;
        }
        $nt = new GeneralNotification();
        $nt->priority = 'Media';
        $nt->title = $titulo;
        $nt->description = $texto;
        $nt->code = $code;
        $nt->base_url = $url;
        $nt->model = 'InventarioEntrega';
        $nt->model_id = $entregaId;
        $nt->save();
        Notification::send($users, new StandardNotification($nt));
    }
}
