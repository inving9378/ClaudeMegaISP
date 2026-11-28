<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Garantía del trabajo del técnico (18-nov-2026, plática Irving–David): si un cliente vuelve a fallar
 * antes de 6 meses de que un técnico le hizo la instalación o una garantía, la nueva garantía es suya.
 *  - Se le asigna a él: no se puede dar a otro. Decisión de David: la única excepción es que ya no
 *    trabaje aquí (colaborador inactivo); entonces va cualquiera y cobra normal.
 *  - Esa garantía no suma puntos (points 0, no cobrable) ni da bono de potencia, y queda ligada a la
 *    orden que la origina en tasks.garantia_de_tarea_id.
 *  - Abren los 6 meses la instalación (tipos con inicia_garantia) y la garantía, validadas.
 * Lo comparten Crear (TalentoWorkOrderController::store) y Editar (OrdenPendienteService::editar).
 * No usa las ventanas de talento_responsibility_windows (apagadas, solo OTs viejas): lee las órdenes.
 */
class GarantiaResponsableService
{
    public function meses(): int
    {
        return max(1, (int) config('talento.garantia_tecnico_meses', 6));
    }

    public function esTipoGarantia(int $typeId): bool
    {
        return in_array($typeId, $this->tiposGarantia(), true);
    }

    /**
     * El trabajo de los últimos 6 meses en ese cliente del que respondería una garantía nueva, o null:
     * ['tarea_id', 'tipo', 'fecha', 'user_id', 'colaborador_id', 'nombre', 'activo'].
     */
    public function responsable(int $clientId, ?int $excluirTaskId = null): ?array
    {
        $cmi = DB::table('client_main_information')->where('client_id', $clientId)->pluck('id');
        if ($cmi->isEmpty()) {
            return null;
        }
        $origen = Task::with(['talentoType', 'users:users.id,name,father_last_name'])
            ->whereIn('client_main_information_id', $cmi)
            ->whereIn('talento_type_id', $this->tiposQueAbren())
            ->where('status', 'Done')
            ->whereNotNull('validated_at')
            ->where('validated_at', '>=', now()->subMonths($this->meses()))
            ->when($excluirTaskId, fn ($q) => $q->whereKeyNot($excluirTaskId))
            ->orderByDesc('validated_at')
            ->first();
        $usuario = $origen?->users->first();
        if (! $usuario) {
            return null;
        }
        $colaborador = TalentoColaborador::where('user_id', $usuario->id)->first();

        return [
            'tarea_id'       => $origen->id,
            'tipo'           => $origen->talentoType?->name,
            'fecha'          => $origen->validated_at->toDateString(),
            'user_id'        => $usuario->id,
            'colaborador_id' => $colaborador?->id,
            'nombre'         => trim($usuario->name . ' ' . $usuario->father_last_name),
            'activo'         => $colaborador && TalentoColaborador::activos()->whereKey($colaborador->id)->exists(),
        ];
    }

    /**
     * Qué pasa al asignar una orden de ese tipo y cliente a esa persona:
     *  ['error' => mensaje] si la garantía le toca a otro que sigue trabajando aquí;
     *  ['campos' => …] con lo que se guarda en la orden (garantía propia: sin puntos; si no, lo del tipo).
     */
    public function alAsignar(int $typeId, ?int $clientId, ?int $userId, ?int $excluirTaskId = null): array
    {
        $type = TalentoWorkOrderType::find($typeId);
        $normal = ['garantia_de_tarea_id' => null, 'points' => (int) ($type?->points ?? 0), 'is_billable' => (bool) ($type?->is_billable ?? false)];
        if (! $type || ! $clientId || ! $this->esTipoGarantia($typeId)) {
            return ['campos' => $normal];
        }
        $resp = $this->responsable($clientId, $excluirTaskId);
        if (! $resp || ! $resp['activo']) {
            return ['campos' => $normal]; // nadie responde, o ya no trabaja aquí: va cualquiera y cobra normal
        }
        if ((int) $resp['user_id'] !== (int) $userId) {
            return ['error' => $this->mensaje($resp), 'responsable' => $resp];
        }

        return ['campos' => ['garantia_de_tarea_id' => $resp['tarea_id'], 'points' => 0, 'is_billable' => false]];
    }

    public function mensaje(array $resp): string
    {
        return "Esta garantía le toca a {$resp['nombre']}: atendió a este cliente el "
            . Carbon::parse($resp['fecha'])->format('d/m/Y') . " (orden #{$resp['tarea_id']}"
            . ($resp['tipo'] ? ", {$resp['tipo']}" : '') . ") y su trabajo tiene {$this->meses()} meses de garantía."
            . ' Asígnale la orden a quien hizo el trabajo; no suma puntos ni bono.';
    }

    /** Tipos de orden de garantía (los mismos que reconoce GarantiaPropiaService). */
    private function tiposGarantia(): array
    {
        return DB::table('talento_work_order_types')->where('name', 'like', '%garant%')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Lo que abre los 6 meses: la instalación (inicia_garantia) y la garantía. */
    private function tiposQueAbren(): array
    {
        return DB::table('talento_work_order_types')->where('inicia_garantia', true)->pluck('id')
            ->map(fn ($id) => (int) $id)->merge($this->tiposGarantia())->unique()->values()->all();
    }
}
