<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlCertification;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2202 — certificar una versión y pasarla a «pendiente de revalidación».
 *
 * Certificar es una aprobación humana: solo dentro de una petición web por la ruta de certificación,
 * con la sesión del guard `web` (sin token) y el permiso. La persona sale de la sesión, nunca de un
 * parámetro: la consola, un job o un agente por API no tienen ni ruta ni sesión. Esto frena el uso por
 * fuera del camino; código escrito a propósito para saltarlo dentro de la aplicación siempre podría.
 */
class CertificacionComponentes
{
    public const PERMISO = 'roadmap.control.certificar';

    public const RUTA = 'roadmap.control.certificar';

    public const MOTIVOS = ['cambio_relevante', 'dependencia_critica', 'regresion'];

    private static bool $abierto = false;

    /** ¿Estamos dentro de la vía autorizada? (lo consulta el modelo). */
    public static function certificando(): bool
    {
        return self::$abierto;
    }

    public function __construct(private EvaluacionComponentes $evaluaciones, private FiltroTextoSensible $filtro)
    {
    }

    public function certificar(DevctlComponent $componente, string $version, ?string $commit, string $nota): DevctlCertification
    {
        $request = request();
        $persona = Auth::guard('web')->user();
        if ($request->route()?->getName() !== self::RUTA || ! $request->hasSession() || $request->bearerToken()
            || ! $persona || ! $persona->can(self::PERMISO)) {
            throw new AuthorizationException('Certificar exige que una persona con permiso lo haga desde la pantalla.');
        }

        $version = trim($version);
        $nota = trim($nota);
        $this->filtro->exigirLimpio(['version' => $version, 'nota' => $nota]);

        return DB::transaction(function () use ($componente, $version, $commit, $nota, $persona, $request) {
            $c = DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            if ($c->version_actual !== null && strcasecmp($c->version_actual, $version) !== 0) {
                $this->rechazar('version', "La versión que se está demostrando es «{$c->version_actual}». Para otra, marque antes el cambio relevante.");
            }
            if ($c->certificaciones()->where('estado', 'vigente')->where('version', $version)->exists()) {
                $this->rechazar('version', 'Esa versión ya tiene una certificación vigente.');
            }

            $calculo = $this->evaluaciones->calcular($c, $version) ?? $this->rechazar('version', 'No hay metodología activa.');
            if ($calculo['bloqueos'] !== []) {
                $this->rechazar('version', 'Hay criterios bloqueantes sin cumplir.');
            }
            $cumplidos = array_filter($calculo['detalle'], fn ($d) => $d['resultado'] === 'cumple');
            if ($cumplidos === []) {
                $this->rechazar('version', 'No hay ningún criterio cumplido que certificar.');
            }
            if (array_filter($cumplidos, fn ($d) => $d['evidencia'] !== 'vigente') !== []) {
                $this->rechazar('version', 'Hay criterios cumplidos sin evidencia vigente de esta versión.');
            }

            self::$abierto = true;
            try {
                $cert = DevctlCertification::create([
                    'component_id'          => $c->id,
                    'methodology_id'        => DevctlMethodology::activa()->id,
                    'version'               => $version,
                    'commit'                => $commit,
                    'estado'                => 'vigente',
                    'nota'                  => $nota,
                    'resumen'               => [
                        'metodologia_version' => $calculo['metodologia_version'],
                        'madurez'             => $calculo['madurez']['porcentaje'],
                        'cobertura'           => $calculo['cobertura']['porcentaje'],
                        'confianza'           => $calculo['confianza']['porcentaje'],
                        'evaluaciones'        => array_values(array_filter(array_column($calculo['detalle'], 'evaluacion_id'))),
                    ],
                    'certificada_por_id'    => $persona->id,
                    'certificada_por_login' => (string) $persona->login_user,
                    'ip'                    => $request->ip(),
                    'certificada_at'        => now(),
                ]);
            } finally {
                self::$abierto = false;
            }

            $antes = $c->version_actual;
            $c->version_actual = $version;
            $c->save();
            $this->historial($c->id, 'certificado', [
                'certificacion_id' => $cert->id, 'version' => [$antes, $version],
            ], $persona->id);

            return $cert;
        });
    }

    /**
     * Marca un cambio relevante, una dependencia crítica o una regresión: las certificaciones vigentes
     * pasan a pendientes (no se borran). Con versión nueva, la evidencia de la anterior queda histórica.
     * Marcar solo resta confianza, por eso también podrá llamarlo la detección automática (Fase 5).
     *
     * @return int certificaciones que quedaron pendientes
     */
    public function pedirRevalidacion(
        DevctlComponent $componente,
        string $motivo,
        string $detalle,
        ?string $versionNueva,
        ?int $userId
    ): int {
        if (! in_array($motivo, self::MOTIVOS, true)) {
            $this->rechazar('motivo', 'Motivo no válido.');
        }
        $detalle = trim($detalle);
        $versionNueva = trim((string) $versionNueva) ?: null;
        if ($detalle === '') {
            $this->rechazar('detalle', 'Explique qué cambió.');
        }
        $this->filtro->exigirLimpio(['detalle' => $detalle, 'version_nueva' => $versionNueva]);

        return DB::transaction(function () use ($componente, $motivo, $detalle, $versionNueva, $userId) {
            $c = DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $vigentes = $c->certificaciones()->where('estado', 'vigente')->get();
            foreach ($vigentes as $cert) {
                $cert->update([
                    'estado'               => 'pendiente_revalidacion',
                    'revalidacion_motivo'  => $motivo,
                    'revalidacion_detalle' => $detalle,
                    'revalidacion_por_id'  => $userId,
                    'revalidacion_at'      => now(),
                ]);
            }

            $cambios = ['motivo' => $motivo, 'detalle' => $detalle, 'certificaciones' => $vigentes->modelKeys()];
            if ($versionNueva !== null) {
                $cambios['version'] = [$c->version_actual, $versionNueva];
                $c->version_actual = $versionNueva;
                $c->save();
            }
            $this->historial($c->id, 'pendiente_revalidacion', $cambios, $userId);

            return $vigentes->count();
        });
    }

    private function historial(int $componentId, string $evento, array $cambios, ?int $userId): void
    {
        DevctlComponentHistory::create([
            'component_id' => $componentId,
            'evento'       => $evento,
            'cambios'      => $cambios,
            'origen'       => $userId === null ? 'descubrimiento' : 'persona',
            'user_id'      => $userId,
        ]);
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
