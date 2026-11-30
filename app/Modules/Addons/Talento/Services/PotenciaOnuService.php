<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\Talento\Models\TalentoWorkOrder;
use App\Services\OLTsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 30-nov-2026 (Irving): la potencia de la ONU se lee de la ONU, no de lo que escribe el técnico.
 *
 * Al cerrar una orden cuyo tipo pide la lectura de potencia (evidencia «Lectura dBm»), se le pide a SmartOLT lo que
 * recibe la ONU del cliente (1490 nm, lo mismo que mide el técnico en la bajada):
 *  - peor que el límite (por defecto -26.7 dBm) o con sobrepotencia: NO se cierra. El técnico ve solo
 *    «fuera de lo permitido», sin números; vuelve a ponchar e intenta otra vez.
 *  - si no se pudo leer (SmartOLT no contesta, la ONU no da lectura, el cliente no tiene ONU o tiene varias): se
 *    cierra «sin verificar» y espera la validación del supervisor.
 * La potencia leída y los intentos solo los ven el supervisor y el administrador (revisión de la app y detalle web).
 * Cada intento queda en talento_orden_potencia_onu.
 */
class PotenciaOnuService
{
    public const CLAVE_ACTIVA = 'talento_potencia_onu_activa';
    public const CLAVE_LIMITE = 'talento_potencia_onu_limite_dbm';
    public const LIMITE_DEFECTO = -26.7;
    /** Desde aquí la ONU recibe de más; misma frontera que la lectura escrita (talento_dbm_thresholds). */
    public const SOBREPOTENCIA_DBM = -8.0;

    public const OK = 'ok';
    public const FUERA = 'fuera';
    public const SIN_VERIFICAR = 'sin_verificar';

    public const MENSAJE_FUERA = 'La potencia de la ONU no está dentro de lo permitido. Revisa la conexión, vuelve a ponchar si hace falta e intenta cerrar otra vez.';

    /** Lo que se espera a SmartOLT al cerrar; el cliente compartido espera 120 s. */
    private const OPCIONES_HTTP = ['timeout' => 15, 'connect_timeout' => 5];

    private const TABLA = 'talento_orden_potencia_onu';

    /** @return array{activa:bool, limite_dbm:float} */
    public function config(): array
    {
        $valores = DB::table('settings')->whereIn('key', [self::CLAVE_ACTIVA, self::CLAVE_LIMITE])->pluck('value', 'key');
        $limite = $valores[self::CLAVE_LIMITE] ?? null;

        return [
            'activa' => ($valores[self::CLAVE_ACTIVA] ?? '1') !== '0',
            'limite_dbm' => is_numeric($limite) ? round((float) $limite, 2) : self::LIMITE_DEFECTO,
        ];
    }

    public function guardarConfig(bool $activa, float $limite): array
    {
        DB::table('settings')->updateOrInsert(['key' => self::CLAVE_ACTIVA], ['value' => $activa ? '1' : '0', 'updated_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => self::CLAVE_LIMITE], ['value' => (string) round($limite, 2), 'updated_at' => now()]);

        return $this->config();
    }

    /** ¿El tipo de orden pide la lectura de potencia? Misma regla que la lectura escrita (verificarGateDbm). */
    public function aplica(?int $tipoId): bool
    {
        if (! $tipoId) {
            return false;
        }

        return DB::table('talento_ot_type_evidence_requirements as r')
            ->join('talento_evidence_types as e', 'e.id', '=', 'r.evidence_type_id')
            ->where('r.ot_type_id', $tipoId)
            ->whereNull('r.condition')
            ->where('e.es_lectura_dbm', true)
            ->exists();
    }

    /**
     * Al cerrar una orden de `tasks`. null = no aplica (apagado o el tipo no pide potencia).
     * @return array{resultado:string, dbm:?float, motivo:?string}|null
     */
    public function alCerrarTarea(Task $task, ?int $userId): ?array
    {
        $clientId = $task->client_main_information_id
            ? DB::table('client_main_information')->where('id', $task->client_main_information_id)->value('client_id')
            : null;

        return $this->alCerrar('task', $task->id, $task->talento_type_id, $task->olt_onu_id, $clientId ? (int) $clientId : null, $task->client_service_id, $userId);
    }

    /** Al cerrar una orden de la tabla vieja (talento_work_orders). */
    public function alCerrarOt(TalentoWorkOrder $wo, ?int $userId): ?array
    {
        return $this->alCerrar('work_order', $wo->id, $wo->type_id, $wo->olt_onu_id, $wo->client_id, null, $userId);
    }

    private function alCerrar(string $origen, int $ordenId, ?int $tipoId, ?int $oltOnuId, ?int $clientId, ?int $serviceId, ?int $userId): ?array
    {
        try {
            if (! Schema::hasTable(self::TABLA) || ! $this->config()['activa'] || ! $this->aplica($tipoId)) {
                return null;
            }
            $limite = $this->config()['limite_dbm'];
            [$onu, $motivo] = $this->onuDe($oltOnuId, $clientId, $serviceId);
            $r = $onu ? $this->leer($onu, $limite) : ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => $motivo];
        } catch (\Throwable $e) {
            // Nunca frena el trabajo de campo por un error propio: queda sin verificar para el supervisor.
            Log::warning('[PotenciaOnu] error al revisar la orden ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());
            $onu = null;
            $limite = $limite ?? null;
            $r = ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => 'No se pudo revisar la potencia (error del sistema).'];
        }

        try {
            DB::table(self::TABLA)->insert([
                'origen' => $origen, 'orden_id' => $ordenId, 'user_id' => $userId, 'olt_onu_id' => $onu?->id,
                'dbm' => $r['dbm'], 'limite_dbm' => $limite, 'resultado' => $r['resultado'],
                'motivo' => $r['motivo'] ? mb_substr($r['motivo'], 0, 255) : null, 'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[PotenciaOnu] no se guardó el intento de ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());
        }

        return $r;
    }

    /**
     * La ONU de la orden: la que trae la orden, la de su servicio o la única del cliente.
     * @return array{0:?OltOnu, 1:?string} la ONU, o null y por qué no se encontró
     */
    private function onuDe(?int $oltOnuId, ?int $clientId, ?int $serviceId): array
    {
        if ($oltOnuId && ($onu = OltOnu::find($oltOnuId))) {
            return [$onu, null];
        }
        if ($serviceId && ($onu = OltOnu::where('service_id', $serviceId)->first())) {
            return [$onu, null];
        }
        if (! $clientId) {
            return [null, 'La orden no tiene cliente: no hay ONU que revisar.'];
        }
        $onus = OltOnu::where('client_id', $clientId)->limit(2)->get();
        if ($onus->count() === 1) {
            return [$onus->first(), null];
        }

        return [null, $onus->isEmpty()
            ? 'El cliente no tiene una ONU registrada en el sistema.'
            : 'El cliente tiene varias ONU y la orden no dice cuál.'];
    }

    /** @return array{resultado:string, dbm:?float, motivo:?string} */
    private function leer(OltOnu $onu, float $limite): array
    {
        if (! $onu->unique_external_id) {
            return ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => 'La ONU no está ligada a SmartOLT.'];
        }
        if (! $this->smartoltConfigurado()) {
            return ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => 'SmartOLT no está configurado en este sistema.'];
        }
        // El detalle técnico va al log; el supervisor lee un motivo en palabras.
        try {
            $resp = app(OLTsService::class)->getSignalByExternalId($onu->unique_external_id, 'interactive', self::OPCIONES_HTTP);
        } catch (\Throwable $e) {
            Log::warning('[PotenciaOnu] SmartOLT falló con la ONU ' . $onu->id . ': ' . $e->getMessage());

            return ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => 'SmartOLT no respondió a tiempo.'];
        }
        if (empty($resp['success'])) {
            Log::warning('[PotenciaOnu] SmartOLT no dio la lectura de la ONU ' . $onu->id . ': ' . ($resp['message'] ?? 'sin detalle'));

            return ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => ! empty($resp['budget_throttled'])
                ? 'Se acabaron por esta hora las consultas a SmartOLT.'
                : 'SmartOLT no respondió a tiempo.'];
        }

        $dbm = $this->numero($resp['onu_signal_1490'] ?? null) ?? $this->numero($resp['onu_signal_value'] ?? null);
        if ($dbm === null) {
            return ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => 'La ONU no dio lectura (puede estar apagada o sin señal).'];
        }

        $fuera = $dbm < $limite || $dbm >= self::SOBREPOTENCIA_DBM;

        return ['resultado' => $fuera ? self::FUERA : self::OK, 'dbm' => $dbm, 'motivo' => null];
    }

    /** Las mismas credenciales que usa el cliente de SmartOLT: las de la BD o, si no, las del .env. */
    private function smartoltConfigurado(): bool
    {
        try {
            if (\App\Modules\Addons\GestionRed\Models\OltSmartoltConfig::isConfigured()) {
                return true;
            }
        } catch (\Throwable) {
            // Sin la tabla de credenciales se usan las del .env.
        }

        return (string) config('services.smartolt.domain') !== '' && (string) config('services.smartolt.token') !== '';
    }

    /** «-21.55 dBm», «-21.55» o «-21.55 dBm / -19.3 dBm» (toma el primero). Una potencia positiva no es válida. */
    private function numero($valor): ?float
    {
        if ($valor === null || $valor === '' || $valor === '-') {
            return null;
        }
        if (! preg_match('/-?\d+(?:\.\d+)?/', (string) $valor, $m)) {
            return null;
        }
        $n = (float) $m[0];

        return $n < 0 ? round($n, 2) : null;
    }

    /**
     * Para el supervisor y el administrador: el último intento y cuántos salieron fuera. null si nunca se revisó.
     * @return array{resultado:string, dbm:?float, limite_dbm:?float, motivo:?string, leida_at:string, intentos:int, intentos_fuera:int}|null
     */
    public function resumen(string $origen, int $ordenId): ?array
    {
        if (! Schema::hasTable(self::TABLA)) {
            return null;
        }
        $filas = DB::table(self::TABLA)->where('origen', $origen)->where('orden_id', $ordenId)->orderByDesc('id')->get();
        $ultima = $filas->first();
        if (! $ultima) {
            return null;
        }

        return [
            'resultado' => $ultima->resultado,
            'dbm' => $ultima->dbm !== null ? (float) $ultima->dbm : null,
            'limite_dbm' => $ultima->limite_dbm !== null ? (float) $ultima->limite_dbm : null,
            'motivo' => $ultima->motivo,
            'leida_at' => (string) $ultima->created_at,
            'intentos' => $filas->count(),
            'intentos_fuera' => $filas->where('resultado', self::FUERA)->count(),
        ];
    }

    /** El resultado del último intento de varias órdenes (para marcar la lista de revisión). @return array<int,string> */
    public function resultadosDe(string $origen, array $ids): array
    {
        if (! $ids || ! Schema::hasTable(self::TABLA)) {
            return [];
        }
        $ultimos = DB::table(self::TABLA)->where('origen', $origen)->whereIn('orden_id', $ids)
            ->selectRaw('MAX(id) as id')->groupBy('orden_id')->pluck('id');

        return DB::table(self::TABLA)->whereIn('id', $ultimos)->pluck('resultado', 'orden_id')
            ->mapWithKeys(fn ($r, $id) => [(int) $id => $r])->all();
    }
}
