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
 *
 * 2-dic-2026 (David): también la subida, lo que la OLT recibe de la ONU (1310 nm), con su propio límite (por defecto
 * -28 dBm; la subida sale 3 a 4 dB más baja que la bajada). Igual que la bajada: peor que su límite, no se cierra. Si
 * SmartOLT no da la subida, se decide solo con la bajada.
 *
 * 14-dic-2026 (David): la subida ya NO frena el cierre. La penalización de Irving (≤ -27) es de la bajada, la que mide
 * el técnico; la subida sale 3 a 4 dB más baja en una línea sana y el técnico no la ve ni la mide, así que con -28 se
 * atoraban órdenes con la bajada bien. Si la subida sale fuera de su límite, la orden cierra y el supervisor recibe
 * un aviso amarillo («potencia_subida», uno por orden). La bajada sigue frenando igual que antes.
 *
 * 14-dic-2026 (David, regla de Irving): contra su caja del Mapa de Red se aceptan 0.3 dB (la fusión), configurable;
 * se compara la ONU y también lo que escribió el técnico. Más que eso, además del aviso en la revisión, se le reporta
 * directo al supervisor por la app y por WhatsApp (AvisoPotenciaCaja), solo cuando la orden sí cierra.
 */
class PotenciaOnuService
{
    public const CLAVE_ACTIVA = 'talento_potencia_onu_activa';
    public const CLAVE_LIMITE = 'talento_potencia_onu_limite_dbm';
    public const LIMITE_DEFECTO = -26.7;
    public const CLAVE_LIMITE_SUBIDA = 'talento_potencia_onu_limite_subida_dbm';
    public const LIMITE_SUBIDA_DEFECTO = -28.0;
    /** Desde aquí la ONU recibe de más; misma frontera que la lectura escrita (talento_dbm_thresholds). */
    public const SOBREPOTENCIA_DBM = -8.0;

    public const OK = 'ok';
    public const FUERA = 'fuera';
    public const SIN_VERIFICAR = 'sin_verificar';

    /** 14-dic-2026: aviso al supervisor cuando la subida sale fuera de su límite (no frena el cierre). */
    public const REGLA_SUBIDA = 'potencia_subida';
    /** 14-dic-2026: lo que escribió el técnico, lejos de lo que entrega su caja. */
    public const REGLA_TECNICO_CAJA = 'potencia_tecnico_caja';

    public const MENSAJE_FUERA = 'La potencia de la ONU no está dentro de lo permitido. Revisa la conexión, vuelve a ponchar si hace falta e intenta cerrar otra vez.';

    /** Lo que se espera a SmartOLT al cerrar; el cliente compartido espera 120 s. */
    private const OPCIONES_HTTP = ['timeout' => 15, 'connect_timeout' => 5];

    private const TABLA = 'talento_orden_potencia_onu';

    /** @return array{activa:bool, limite_dbm:float, limite_subida_dbm:float} */
    public function config(): array
    {
        $valores = DB::table('settings')->whereIn('key', [self::CLAVE_ACTIVA, self::CLAVE_LIMITE, self::CLAVE_LIMITE_SUBIDA])->pluck('value', 'key');
        $limite = $valores[self::CLAVE_LIMITE] ?? null;
        $subida = $valores[self::CLAVE_LIMITE_SUBIDA] ?? null;

        return [
            'activa' => ($valores[self::CLAVE_ACTIVA] ?? '1') !== '0',
            'limite_dbm' => is_numeric($limite) ? round((float) $limite, 2) : self::LIMITE_DEFECTO,
            'limite_subida_dbm' => is_numeric($subida) ? round((float) $subida, 2) : self::LIMITE_SUBIDA_DEFECTO,
        ];
    }

    public function guardarConfig(bool $activa, float $limite, ?float $limiteSubida = null): array
    {
        DB::table('settings')->updateOrInsert(['key' => self::CLAVE_ACTIVA], ['value' => $activa ? '1' : '0', 'updated_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => self::CLAVE_LIMITE], ['value' => (string) round($limite, 2), 'updated_at' => now()]);
        if ($limiteSubida !== null) {
            DB::table('settings')->updateOrInsert(['key' => self::CLAVE_LIMITE_SUBIDA], ['value' => (string) round($limiteSubida, 2), 'updated_at' => now()]);
        }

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

        return $this->alCerrar('task', $task->id, $task->talento_type_id, $task->olt_onu_id, $clientId ? (int) $clientId : null, $task->client_service_id, $userId, $task->client_main_information_id ? (int) $task->client_main_information_id : null);
    }

    /** Al cerrar una orden de la tabla vieja (talento_work_orders). */
    public function alCerrarOt(TalentoWorkOrder $wo, ?int $userId): ?array
    {
        $fichaId = $wo->client_id ? DB::table('client_main_information')->where('client_id', $wo->client_id)->value('id') : null;

        return $this->alCerrar('work_order', $wo->id, $wo->type_id, $wo->olt_onu_id, $wo->client_id, null, $userId, $fichaId ? (int) $fichaId : null);
    }

    private function alCerrar(string $origen, int $ordenId, ?int $tipoId, ?int $oltOnuId, ?int $clientId, ?int $serviceId, ?int $userId, ?int $fichaId = null): ?array
    {
        try {
            if (! Schema::hasTable(self::TABLA) || ! $this->config()['activa'] || ! $this->aplica($tipoId)) {
                return null;
            }
            $config = $this->config();
            $limite = $config['limite_dbm'];
            $limiteSubida = $config['limite_subida_dbm'];
            [$onu, $motivo] = $this->onuDe($oltOnuId, $clientId, $serviceId);
            $r = $onu ? $this->leer($onu, $limite, $limiteSubida) : ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => $motivo];
        } catch (\Throwable $e) {
            // Nunca frena el trabajo de campo por un error propio: queda sin verificar para el supervisor.
            Log::warning('[PotenciaOnu] error al revisar la orden ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());
            $onu = null;
            $limite = $limite ?? null;
            $limiteSubida = $limiteSubida ?? null;
            $r = ['resultado' => self::SIN_VERIFICAR, 'dbm' => null, 'motivo' => 'No se pudo revisar la potencia (error del sistema).'];
        }

        // 30-nov-2026 (David): con lectura, se compara contra lo que su caja del Mapa de Red debería entregar.
        // 14-dic-2026: también lo que escribió el técnico (si la orden va a cerrar), contra la misma referencia.
        $escrita = $r['resultado'] !== self::FUERA ? $this->lecturaEscrita($origen, $ordenId) : null;
        $ref = $r['dbm'] !== null || $escrita !== null ? $this->referenciaCaja($fichaId, $onu?->id) : null;
        $caja = $r['dbm'] !== null ? $this->contraCaja($ref, (float) $r['dbm']) : null;

        try {
            DB::table(self::TABLA)->insert([
                'origen' => $origen, 'orden_id' => $ordenId, 'user_id' => $userId, 'olt_onu_id' => $onu?->id,
                'dbm' => $r['dbm'], 'limite_dbm' => $limite, 'resultado' => $r['resultado'],
                'motivo' => $r['motivo'] ? mb_substr($r['motivo'], 0, 255) : null, 'created_at' => now(),
            ] + (Schema::hasColumn(self::TABLA, 'dbm_subida') ? [
                'dbm_subida' => $r['dbm_subida'] ?? null, 'limite_subida_dbm' => $limiteSubida,
            ] : []) + ($caja && Schema::hasColumn(self::TABLA, 'caja_layer_id') ? [
                'caja_layer_id' => $caja['layer_id'], 'caja_ref_dbm' => $caja['ref_dbm'],
                'caja_fuente' => $caja['fuente'], 'caja_dif_db' => $caja['dif_db'],
            ] : []));
        } catch (\Throwable $e) {
            Log::warning('[PotenciaOnu] no se guardó el intento de ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());
        }

        // 14-dic-2026: se aceptan 0.3 dB (la fusión de la fibra, configurable); más se reporta directo al supervisor.
        $avisos = app(AvisoPotenciaCaja::class);
        $tolerancia = $avisos->tolerancia();
        $reportar = [];
        if ($caja && abs($caja['dif_db']) > $tolerancia) {
            $this->avisoCaja($origen, $ordenId, (float) $r['dbm'], $caja, $userId);
            $reportar[] = 'la ONU recibe ' . $r['dbm'] . ' dBm y ' . $this->deLaCaja($caja) . ' (diferencia ' . abs($caja['dif_db']) . ' dB)';
        }
        $cajaTecnico = $escrita !== null ? $this->contraCaja($ref, $escrita) : null;
        if ($cajaTecnico && abs($cajaTecnico['dif_db']) > $tolerancia) {
            $this->avisoTecnicoCaja($origen, $ordenId, $escrita, $cajaTecnico, $tolerancia, $userId);
            $reportar[] = 'el técnico reportó ' . $escrita . ' dBm y ' . $this->deLaCaja($cajaTecnico) . ' (diferencia ' . abs($cajaTecnico['dif_db']) . ' dB)';
        }
        // Con la bajada fuera la orden no cierra y el técnico todavía la arregla: se reporta cuando sí cierra.
        if ($reportar && $r['resultado'] !== self::FUERA) {
            $avisos->avisar($origen, $ordenId, AvisoPotenciaCaja::MOTIVO_CAJA,
                ucfirst(implode('; ', $reportar)) . '. Se aceptan hasta ' . $tolerancia . ' dB (la fusión de la fibra).', $userId);
        }

        // 14-dic-2026: la subida fuera de su límite ya no frena el cierre; queda como aviso para el supervisor.
        if ($r['resultado'] === self::OK && ! empty($r['subida_fuera'])) {
            $this->avisoSubida($origen, $ordenId, (float) $r['dbm'], (float) $r['dbm_subida'], (float) $limiteSubida, $userId);
        }

        // 30-nov-2026: sin verificar queda también como aviso para el supervisor (uno por orden).
        if ($r['resultado'] === self::SIN_VERIFICAR) {
            try {
                app(EvidenciaRevisionService::class)->abrirAlerta($origen, $ordenId, [
                    'regla' => 'potencia_onu', 'semaforo' => 'amarillo', 'media_id' => null,
                    'mensaje' => 'No se pudo leer la potencia de la ONU al cerrar: ' . ($r['motivo'] ?? 'sin detalle') . ' Revísala antes de validar.',
                    'resultado' => ['motivo' => $r['motivo']],
                ], $userId);
            } catch (\Throwable $e) {
                Log::warning('[PotenciaOnu] no se abrió el aviso de ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());
            }
        }

        return $r;
    }

    /** Lo que su caja del Mapa de Red debería entregar (ReferenciaCajaService), o null sin caja o sin referencia. */
    private function referenciaCaja(?int $fichaId, ?int $onuId): ?array
    {
        try {
            return app(ReferenciaCajaService::class)->para($fichaId, $onuId);
        } catch (\Throwable $e) {
            Log::info('[PotenciaOnu] sin referencia de caja: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Cuánto se aleja la lectura de lo que su caja debería entregar. dif_db positivo = recibe de menos (se pierde en
     * la acometida o los conectores); negativo = recibe de más. null sin caja o sin referencia.
     * @return array{layer_id:int, ref_dbm:float, fuente:string, dif_db:float, clientes?:int}|null
     */
    private function contraCaja(?array $ref, float $dbm): ?array
    {
        if (! $ref) {
            return null;
        }
        $dif = $dbm < $ref['min_dbm'] ? $ref['min_dbm'] - $dbm : ($dbm > $ref['max_dbm'] ? $ref['max_dbm'] - $dbm : 0.0);

        return ['layer_id' => $ref['layer_id'], 'ref_dbm' => $dbm < $ref['min_dbm'] ? $ref['min_dbm'] : $ref['max_dbm'],
            'fuente' => $ref['fuente'], 'dif_db' => round($dif, 2)] + (isset($ref['clientes']) ? ['clientes' => $ref['clientes']] : []);
    }

    /** «su caja debería entregar …» o «los demás clientes de su caja reciben …». */
    private function deLaCaja(array $caja): string
    {
        return $caja['fuente'] === 'esperada'
            ? 'su caja debería entregar ' . $caja['ref_dbm'] . ' dBm (potencia esperada en el Mapa de Red)'
            : 'los demás clientes de su caja reciben ' . $caja['ref_dbm'] . ' dBm' . (isset($caja['clientes']) ? ' (mediana de ' . $caja['clientes'] . ')' : '');
    }

    /** La lectura que escribió el técnico (bajada, del medidor), la más reciente. null si no hay. */
    private function lecturaEscrita(string $origen, int $ordenId): ?float
    {
        try {
            $q = DB::table('talento_work_order_media as m')->join('talento_evidence_types as e', 'e.id', '=', 'm.evidence_type_id')
                ->where($origen === 'task' ? 'm.tarea_id' : 'm.work_order_id', $ordenId)
                ->where('e.es_lectura_dbm', true)->whereNotNull('m.potencia_dbm');
            if (Schema::hasColumn('talento_work_order_media', 'longitud_onda_nm')) {
                $q->where(fn ($w) => $w->whereNull('m.longitud_onda_nm')->orWhere('m.longitud_onda_nm', 1490));
            }
            $v = $q->orderByDesc('m.id')->value('m.potencia_dbm');

            return is_numeric($v) && (float) $v < 0 ? round((float) $v, 2) : null;
        } catch (\Throwable $e) {
            Log::info('[PotenciaOnu] sin lectura escrita de ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());

            return null;
        }
    }

    /** Aviso en la revisión (uno por orden, con el mensaje al día): lo que escribió el técnico se aleja de su caja. */
    private function avisoTecnicoCaja(string $origen, int $ordenId, float $dbm, array $caja, float $tolerancia, ?int $userId): void
    {
        $mensaje = $caja['dif_db'] > 0
            ? 'El técnico reportó ' . $dbm . ' dBm en el cliente y ' . $this->deLaCaja($caja) . ': pierde ' . $caja['dif_db']
                . ' dB y se aceptan hasta ' . $tolerancia . ' dB (la fusión de la fibra).'
            : 'El técnico reportó ' . $dbm . ' dBm en el cliente, más de lo que ' . $this->deLaCaja($caja)
                . ': revisa la lectura y que el cliente esté en esa caja en el Mapa de Red.';
        $this->abrirOActualizar($origen, $ordenId, self::REGLA_TECNICO_CAJA, $mensaje, $caja + ['dbm' => $dbm, 'tolerancia_db' => $tolerancia], $userId);
    }

    /** Abre el aviso de la regla o, si ya está abierto, le pone el mensaje al día. */
    private function abrirOActualizar(string $origen, int $ordenId, string $regla, string $mensaje, array $resultado, ?int $userId): void
    {
        try {
            $abierta = DB::table('talento_evidencia_alertas')->where('origen', $origen)->where('orden_id', $ordenId)
                ->where('regla', $regla)->where('estado', 'abierta')->value('id');
            if ($abierta) {
                DB::table('talento_evidencia_alertas')->where('id', $abierta)->update(['mensaje' => $mensaje, 'resultado' => json_encode($resultado), 'updated_at' => now()]);

                return;
            }
            app(EvidenciaRevisionService::class)->abrirAlerta($origen, $ordenId, [
                'regla' => $regla, 'semaforo' => 'amarillo', 'media_id' => null, 'mensaje' => $mensaje, 'resultado' => $resultado,
            ], $userId);
        } catch (\Throwable $e) {
            Log::warning('[PotenciaOnu] no se abrió el aviso ' . $regla . ' de ' . $origen . '#' . $ordenId . ': ' . $e->getMessage());
        }
    }

    /** Aviso al supervisor (uno por orden, con el mensaje al día): la ONU se aleja de lo que da su caja. */
    private function avisoCaja(string $origen, int $ordenId, float $dbm, array $caja, ?int $userId): void
    {
        $mensaje = $caja['dif_db'] > 0
            ? 'La ONU recibe ' . $dbm . ' dBm y ' . $this->deLaCaja($caja) . ': pierde ' . $caja['dif_db'] . ' dB de más en la acometida o los conectores.'
            : 'La ONU recibe ' . $dbm . ' dBm, más de lo que ' . $this->deLaCaja($caja) . ': revisa que el cliente esté en esa caja en el Mapa de Red.';
        $this->abrirOActualizar($origen, $ordenId, 'potencia_caja', $mensaje, $caja, $userId);
    }

    /** Aviso al supervisor (uno por orden, con el mensaje al día): la subida salió fuera de su límite. */
    private function avisoSubida(string $origen, int $ordenId, float $dbm, float $subida, float $limiteSubida, ?int $userId): void
    {
        $fuera = $subida >= self::SOBREPOTENCIA_DBM ? 'arriba de ' . self::SOBREPOTENCIA_DBM . ' dBm' : 'debajo de su límite de ' . $limiteSubida . ' dBm';
        $mensaje = 'La subida (lo que la OLT recibe de la ONU) salió en ' . $subida . ' dBm, ' . $fuera
            . '. No frenó el cierre porque la bajada está bien (' . $dbm . ' dBm): revisa la línea.';
        $this->abrirOActualizar($origen, $ordenId, self::REGLA_SUBIDA, $mensaje, ['dbm' => $dbm, 'dbm_subida' => $subida, 'limite_subida_dbm' => $limiteSubida], $userId);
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

    /** @return array{resultado:string, dbm:?float, dbm_subida?:?float, subida_fuera?:bool, motivo:?string} */
    private function leer(OltOnu $onu, float $limite, float $limiteSubida): array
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

        // La subida: «onu_signal_1310» o el segundo número de «-21.9 dBm / -26.9 dBm».
        $subida = $this->numero($resp['onu_signal_1310'] ?? null) ?? $this->numero($resp['onu_signal_value'] ?? null, 1);

        $bajadaFuera = $dbm < $limite || $dbm >= self::SOBREPOTENCIA_DBM;
        $subidaFuera = $subida !== null && ($subida < $limiteSubida || $subida >= self::SOBREPOTENCIA_DBM);
        $motivo = $bajadaFuera && $subidaFuera ? 'La bajada y la subida están fuera de lo permitido.'
            : ($bajadaFuera ? 'La bajada está fuera de lo permitido.' : ($subidaFuera ? 'La subida está fuera de lo permitido (solo aviso, no frena el cierre).' : null));

        // 14-dic-2026: solo la bajada frena el cierre; la subida fuera queda como aviso.
        return ['resultado' => $bajadaFuera ? self::FUERA : self::OK, 'dbm' => $dbm, 'dbm_subida' => $subida, 'subida_fuera' => $subidaFuera, 'motivo' => $motivo];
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

    /** «-21.55 dBm», «-21.55» o «-21.55 dBm / -19.3 dBm» (el número `$cual`, el primero por defecto). Una potencia positiva no es válida. */
    private function numero($valor, int $cual = 0): ?float
    {
        if ($valor === null || $valor === '' || $valor === '-') {
            return null;
        }
        if (! preg_match_all('/-?\d+(?:\.\d+)?/', (string) $valor, $m) || ! isset($m[0][$cual])) {
            return null;
        }
        $n = (float) $m[0][$cual];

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
            // 2-dic-2026: la subida (lo que la OLT recibe de la ONU) y su límite.
            'dbm_subida' => isset($ultima->dbm_subida) ? (float) $ultima->dbm_subida : null,
            'limite_subida_dbm' => isset($ultima->limite_subida_dbm) ? (float) $ultima->limite_subida_dbm : null,
            // 14-dic-2026: la subida salió fuera de su límite (ya no frena el cierre; es aviso).
            'subida_fuera' => isset($ultima->dbm_subida, $ultima->limite_subida_dbm)
                && ((float) $ultima->dbm_subida < (float) $ultima->limite_subida_dbm || (float) $ultima->dbm_subida >= self::SOBREPOTENCIA_DBM),
            'motivo' => $ultima->motivo,
            'leida_at' => (string) $ultima->created_at,
            'intentos' => $filas->count(),
            'intentos_fuera' => $filas->where('resultado', self::FUERA)->count(),
            // 30-nov-2026: contra su caja del Mapa de Red (null si no tiene caja o referencia).
            'caja' => isset($ultima->caja_fuente) && $ultima->caja_fuente ? [
                'ref_dbm' => (float) $ultima->caja_ref_dbm,
                'fuente' => $ultima->caja_fuente,
                'dif_db' => (float) $ultima->caja_dif_db,
                'tolerancia_db' => app(AvisoPotenciaCaja::class)->tolerancia(),
            ] : null,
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
