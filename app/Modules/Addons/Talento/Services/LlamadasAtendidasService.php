<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Llamadas de clientes que entraron por un grupo de timbrado y contestó el colaborador (29-nov,
 * pedido de Irving: «que se haga notorio su trabajo y puedan ser evaluados»).
 *
 * - Suman puntos a su semana en countBillableUnits() (el mismo conteo del pago, del desglose y
 *   del tablero) y son la métrica «llamadas» de las reglas de desempeño.
 * - Cuentan todas las entrantes de grupo contestadas, de cualquier duración (decisión de Irving),
 *   también las que pasa la asistente de voz. Las que atendió solo la asistente no son de nadie.
 * - Se leen del CDR de la central con HistorialLlamadasService (lo mismo que el Dashboard de
 *   llamadas): no hay una copia aparte que se pueda desfasar.
 * - Puntos por llamada configurables (1 por omisión) con historial: cada llamada vale lo que estaba
 *   vigente cuando entró, así cambiar el valor no mueve semanas anteriores.
 */
class LlamadasAtendidasService
{
    public const SETTING = 'talento_puntos_por_llamada';

    public const PUNTOS_DEFECTO = 1.0;

    public const PUNTOS_MAX = 100.0;

    /** Lo leído de la central se reusa unos segundos: una liquidación lo pide por cada colaborador. */
    private const MEMO_SEGUNDOS = 60;

    /** @var array<string, array{en: int, datos: ?array}> */
    private static array $memo = [];

    /**
     * Llamadas y puntos del colaborador en la ventana. 'leido' = false si la central no se pudo
     * leer (entonces 0 llamadas no quiere decir que no contestó ninguna).
     *
     * @return array{llamadas: int, puntos: float, leido: bool}
     */
    public function deColaborador(int $colaboradorId, array $window): array
    {
        $userId = (int) TalentoColaborador::where('id', $colaboradorId)->value('user_id');
        if ($userId === 0) {
            return ['llamadas' => 0, 'puntos' => 0.0, 'leido' => true];
        }

        $porUsuario = $this->porUsuario($window);
        if ($porUsuario === null) {
            return ['llamadas' => 0, 'puntos' => 0.0, 'leido' => false];
        }

        return ($porUsuario[$userId] ?? ['llamadas' => 0, 'puntos' => 0.0]) + ['leido' => true];
    }

    /**
     * user_id → llamadas y puntos de la ventana; null si la central no se pudo leer. Sin VoIP
     * instalado no hay llamadas que contar: lista vacía.
     *
     * @return array<int, array{llamadas: int, puntos: float}>|null
     */
    public function porUsuario(array $window): ?array
    {
        if (! class_exists(HistorialLlamadasService::class) || ! $this->voipActivo()) {
            return [];
        }

        // Illuminate\Support\Carbon: es lo que pide HistorialLlamadasService::llamadas() (la ventana
        // de PayWeek llega como Carbon\Carbon; con ese tipo la lectura tronaba siempre, #2371).
        $desde = Carbon::parse($window['start_instant']);
        $hasta = Carbon::parse($window['end_instant']);
        $llave = $desde->toDateTimeString() . '|' . $hasta->toDateTimeString();
        if (isset(self::$memo[$llave]) && time() - self::$memo[$llave]['en'] < self::MEMO_SEGUNDOS) {
            return self::$memo[$llave]['datos'];
        }

        try {
            $historial = app(HistorialLlamadasService::class);
            $datos = $historial->centralDisponible()
                ? self::contar($historial->llamadas($desde, $hasta), $this->historialPuntos())
                : null;
        } catch (\Throwable $e) {
            Log::warning('LlamadasAtendidasService: no se pudo leer la central — ' . $e->getMessage());
            $datos = null;
        }

        self::$memo[$llave] = ['en' => time(), 'datos' => $datos];

        return $datos;
    }

    /** ¿Esta llamada le cuenta a alguien? Entrante, de grupo, contestada por una extensión con dueño. */
    public static function cuenta(array $llamada): bool
    {
        return ($llamada['direccion'] ?? null) === 'entrante'
            && ($llamada['estado'] ?? null) === 'contestada'
            && ! empty($llamada['grupo_id'])
            && ! empty($llamada['trabajador_id']);
    }

    /**
     * @param  iterable<array>  $llamadas  normalizadas por HistorialLlamadasService
     * @param  array<int, array{desde: string, puntos: float}>  $historial
     * @return array<int, array{llamadas: int, puntos: float}>
     */
    public static function contar(iterable $llamadas, array $historial): array
    {
        $r = [];
        foreach ($llamadas as $l) {
            if (! self::cuenta($l)) {
                continue;
            }
            $u = (int) $l['trabajador_id'];
            $r[$u] ??= ['llamadas' => 0, 'puntos' => 0.0];
            $r[$u]['llamadas']++;
            $r[$u]['puntos'] = round($r[$u]['puntos'] + self::puntosEn($historial, (string) $l['inicio']), 2);
        }

        return $r;
    }

    /** Lo que valía una llamada en $momento: el último cambio anterior a ella (o el valor por omisión). */
    public static function puntosEn(array $historial, string $momento): float
    {
        $valor = self::PUNTOS_DEFECTO;
        foreach ($historial as $cambio) {
            if (($cambio['desde'] ?? '') <= $momento) {
                $valor = (float) $cambio['puntos'];
            }
        }

        return $valor;
    }

    /** @return array<int, array{desde: string, puntos: float, por?: string}> ordenado del más viejo al más nuevo */
    public function historialPuntos(): array
    {
        $json = DB::table('settings')->where('key', self::SETTING)->value('value');
        $lista = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($lista)) {
            return [];
        }
        $lista = array_values(array_filter($lista, fn ($c) => is_array($c) && isset($c['desde'], $c['puntos'])));
        usort($lista, fn ($a, $b) => strcmp((string) $a['desde'], (string) $b['desde']));

        return $lista;
    }

    public function puntosVigentes(): float
    {
        return self::puntosEn($this->historialPuntos(), now()->toDateTimeString());
    }

    /** Desde ahora cada llamada vale $puntos; lo de antes se queda con su valor. */
    public function guardarPuntos(float $puntos, string $quien): void
    {
        $historial = $this->historialPuntos();
        $historial[] = ['desde' => now()->toDateTimeString(), 'puntos' => round($puntos, 2), 'por' => $quien];

        $valor = json_encode($historial, JSON_UNESCAPED_UNICODE);
        if (DB::table('settings')->where('key', self::SETTING)->exists()) {
            DB::table('settings')->where('key', self::SETTING)->update(['value' => $valor, 'updated_at' => now()]);
        } else {
            DB::table('settings')->insert(['key' => self::SETTING, 'value' => $valor, 'created_at' => now(), 'updated_at' => now()]);
        }
        self::$memo = [];
    }

    /** ¿El colaborador tiene una extensión en algún grupo de timbrado? (entonces sí contesta llamadas) */
    public function atiendeLlamadas(int $colaboradorId): bool
    {
        $userId = (int) TalentoColaborador::where('id', $colaboradorId)->value('user_id');
        if ($userId === 0 || ! DB::getSchemaBuilder()->hasTable('voip_grupo_extension')) {
            return false;
        }

        return DB::table('voip_grupo_extension as ge')
            ->join('voip_extensiones as e', 'e.id', '=', 'ge.extension_id')
            ->where('e.user_id', $userId)
            ->exists();
    }

    private function voipActivo(): bool
    {
        try {
            return (bool) DB::table('module_registry')->where('slug', 'addon-voip')->value('active');
        } catch (\Throwable) {
            return true;
        }
    }
}
