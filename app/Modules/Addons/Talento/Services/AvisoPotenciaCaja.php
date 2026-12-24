<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Hub\Services\Servicios;
use App\Modules\Addons\Talento\Controllers\TalentoMobileApiController;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 14-dic-2026 (David, regla de Irving): lo que el técnico deja en el cliente contra lo que entrega su caja en el Mapa
 * de Red. Se aceptan 0.2 a 0.3 dB, lo que se pierde en la fusión de la fibra; más que eso se le reporta DIRECTO al
 * supervisor, por la app y por WhatsApp:
 *  - al jefe directo del técnico y al supervisor de su área en Talento (Planta externa: su jefe);
 *  - 16-dic-2026 (David): a quien no tiene un área con supervisor (planta interna), al supervisor de Mostrador, por
 *    rol: quien tenga SUPERVISOR_MOSTRADOR (crea y asigna las órdenes de instalación). Si cambia la persona, le llega a
 *    la nueva; si algún día planta interna tiene su área con supervisor, le llega a ese supervisor;
 *  - y siempre a las personas elegidas en Configuración de evidencias (ahí se elige a la dirección).
 * También se reporta cuando la IA lee en la foto del medidor un número distinto al que escribió el técnico.
 * Un aviso por orden y por motivo; queda en el historial de la orden.
 */
class AvisoPotenciaCaja
{
    public const CLAVE_TOLERANCIA = 'talento_potencia_caja_tolerancia_db';
    public const TOLERANCIA_DEFECTO = 0.3;
    public const CLAVE_AVISAR_A = 'talento_potencia_avisar_a';
    /** Línea de WhatsApp del aviso (Hub → Servicios; sin línea asignada sale por la de siempre). */
    public const SERVICIO_WHATSAPP = 'talento.aviso_potencia_caja';

    /** Supervisor de planta interna (sin área con supervisor): el rol que crea y asigna las órdenes de instalación. */
    public const ROL_SUPERVISOR_INTERNA = 'SUPERVISOR_MOSTRADOR';

    public const MOTIVO_CAJA = 'caja';
    public const MOTIVO_MEDIDOR = 'medidor';

    public function __construct(private WhatsAppGateway $whatsapp) {}

    /** Diferencia permitida contra la caja, en dB. */
    public function tolerancia(): float
    {
        $v = DB::table('settings')->where('key', self::CLAVE_TOLERANCIA)->value('value');

        return is_numeric($v) ? round((float) $v, 2) : self::TOLERANCIA_DEFECTO;
    }

    /** @return int[] user_id de quienes reciben siempre el aviso */
    public function avisarA(): array
    {
        $v = json_decode((string) DB::table('settings')->where('key', self::CLAVE_AVISAR_A)->value('value'), true);

        return is_array($v) ? array_values(array_unique(array_map('intval', array_filter($v, 'is_numeric')))) : [];
    }

    public function guardar(?float $tolerancia, ?array $avisarA): void
    {
        if ($tolerancia !== null) {
            DB::table('settings')->updateOrInsert(['key' => self::CLAVE_TOLERANCIA], ['value' => (string) round($tolerancia, 2), 'updated_at' => now()]);
        }
        if ($avisarA !== null) {
            $ids = array_values(array_unique(array_map('intval', $avisarA)));
            DB::table('settings')->updateOrInsert(['key' => self::CLAVE_AVISAR_A], ['value' => json_encode($ids), 'updated_at' => now()]);
        }
    }

    /** Quienes se pueden elegir para recibir siempre el aviso: los que validan o gestionan órdenes. */
    public function candidatos(): array
    {
        try {
            $permisos = DB::table('permissions')->whereIn('name', ['talento.work_orders.validate', 'talento.work_orders.manage'])->pluck('name')->all();
            if (! $permisos) {
                return [];
            }

            return User::permission($permisos)->where('estado', 'activo')->orderBy('name')->get(['id', 'name', 'father_last_name'])
                ->map(fn ($u) => ['id' => $u->id, 'nombre' => trim($u->name . ' ' . $u->father_last_name)])->values()->all();
        } catch (\Throwable $e) {
            Log::warning('[AvisoPotenciaCaja] no se listaron los candidatos: ' . $e->getMessage());

            return [];
        }
    }

    /** El técnico responsable de la orden (user_id). */
    public function tecnicoDe(string $origen, int $ordenId): ?int
    {
        if ($origen === 'task') {
            $task = Task::find($ordenId);

            return $task ? OrdenEquipo::responsableUserId($task) : null;
        }
        $colaborador = DB::table('talento_work_orders')->where('id', $ordenId)->value('colaborador_id');

        return $colaborador ? (TalentoColaborador::whereKey($colaborador)->value('user_id') ?: null) : null;
    }

    /**
     * Jefe directo del técnico, supervisor de su área (asignada o por su departamento) o, sin área con supervisor, el
     * supervisor de Mostrador; más la lista fija. Nunca el técnico mismo. @return Collection<int, User>
     */
    public function destinatarios(?int $tecnicoId): Collection
    {
        $ids = $this->avisarA();
        $colaborador = $tecnicoId ? TalentoColaborador::where('user_id', $tecnicoId)->first() : null;
        $jefes = [$colaborador?->supervisor_id];
        // 14-dic-2026: «al que esté de supervisor de eso»: el supervisor del área (Planta externa), no solo el jefe directo.
        $area = $colaborador && Schema::hasTable('talento_areas') ? AreaColaborador::de($colaborador) : null;
        $supervisorArea = $area && $area->active ? $area->supervisor_colaborador_id : null;
        $jefes[] = $supervisorArea;
        foreach (array_filter($jefes) as $jefe) {
            $jefeUser = TalentoColaborador::whereKey($jefe)->value('user_id');
            $jefeUser && $ids[] = (int) $jefeUser;
        }
        if (! $supervisorArea) {
            $ids = array_merge($ids, $this->supervisoresInterna());
        }
        $ids = array_values(array_diff(array_unique($ids), [(int) $tecnicoId]));

        return $ids ? User::whereIn('id', $ids)->get() : collect();
    }

    /** @return int[] usuarios activos con el rol de supervisor de planta interna (SUPERVISOR_MOSTRADOR). */
    private function supervisoresInterna(): array
    {
        return DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->join('users as u', 'u.id', '=', 'mr.model_id')
            ->where('r.name', self::ROL_SUPERVISOR_INTERNA)
            ->where('mr.model_type', User::class)
            ->where('u.estado', 'activo')
            ->pluck('u.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Manda el aviso una sola vez por orden y motivo. Devuelve a cuántas personas se les mandó (0 si ya se había
     * avisado o no hay a quién).
     */
    public function avisar(string $origen, int $ordenId, string $motivo, string $texto, ?int $actorId = null): int
    {
        $evento = 'aviso_supervisor_potencia_' . $motivo;
        try {
            if (Schema::hasTable('talento_order_events')
                && DB::table('talento_order_events')->where('origen', $origen)->where('orden_id', $ordenId)->where('evento', $evento)->exists()) {
                return 0;
            }
            $tecnicoId = $this->tecnicoDe($origen, $ordenId);
            $tecnico = $tecnicoId ? User::find($tecnicoId) : null;
            $quien = $tecnico ? trim($tecnico->name . ' ' . $tecnico->father_last_name) : 'El técnico';
            $titulo = $motivo === self::MOTIVO_MEDIDOR ? 'Lectura del medidor distinta' : 'Potencia lejos de su caja';
            $cuerpo = "Orden #{$ordenId} ({$quien}): {$texto}";

            $enviados = 0;
            foreach ($this->destinatarios($tecnicoId) as $u) {
                $this->push($u, $titulo, $cuerpo, $origen, $ordenId);
                $this->whatsApp($u, "{$titulo}. {$cuerpo}", $ordenId);
                $enviados++;
            }
            TalentoOrderEventRecorder::registrar($origen, $ordenId, $evento, null, null, $actorId, $texto,
                ['avisados' => $enviados]);

            return $enviados;
        } catch (\Throwable $e) {
            Log::warning('[AvisoPotenciaCaja] no salió el aviso de ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());

            return 0;
        }
    }

    private function push(User $u, string $titulo, string $cuerpo, string $origen, int $ordenId): void
    {
        try {
            TalentoMobileApiController::sendPushToUser($u->id, $titulo, mb_strimwidth($cuerpo, 0, 230, '…'),
                ['type' => 'aviso_potencia', $origen === 'task' ? 'tarea_id' : 'ot_id' => (string) $ordenId]);
        } catch (\Throwable $e) {
            Log::warning('[AvisoPotenciaCaja] no salió el push a ' . $u->id . ': ' . $e->getMessage());
        }
    }

    private function whatsApp(User $u, string $texto, int $ordenId): void
    {
        $phone = AvisoOrdenColaborador::normalizeMxWhatsappNumber($u->phone ?? null);
        if (! $phone) {
            return;
        }
        try {
            $this->whatsapp->sendText(Servicios::slugWhatsApp(self::SERVICIO_WHATSAPP), $phone, $texto);
        } catch (\Throwable $e) {
            Log::warning('[AvisoPotenciaCaja] no salió el WhatsApp de la orden ' . $ordenId . ': ' . $e->getMessage());
        }
    }
}
