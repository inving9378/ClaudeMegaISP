<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Control\DevctlAuditRun;
use App\Modules\Addons\Roadmap\Jobs\Control\AuditarSaludCircuitoJob;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Support\RedactorLogs;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Control 5.a-3 (#3459) — corre la auditoría de salud del circuito (solo lectura, 5.a-2) y entrega
 * lo CONFIRMADO como hallazgos de 4.b (#2207) del componente indicado. Las sospechas solo se cuentan.
 * No crea tareas ni toca items: el hallazgo nace abierto y sigue el flujo normal de 4.b.
 */
class AuditoriaControl
{
    public const HERRAMIENTA = 'circuito:control-salud';

    public function __construct(private SeguimientoComponentes $seguimiento)
    {
    }

    public function lanzar(DevctlComponent $componente, int $userId, ?string $responsable): DevctlAuditRun
    {
        $run = DevctlAuditRun::create([
            'alcance' => $componente->clave, 'herramienta' => self::HERRAMIENTA, 'responsable' => $responsable,
            'estado' => 'en_curso', 'inicio_at' => now(), 'commit' => $this->commit(),
        ]);

        try {
            $r = static::auditar();
            $nuevos = 0;
            foreach ($r['confirmados'] as $c) {
                $titulo = 'Salud del circuito: ' . str_replace('_', ' ', $c['tipo']) . (isset($c['cola']) ? " ({$c['cola']})" : '');
                try {
                    [, $esNuevo] = $this->seguimiento->registrar(
                        'hallazgo', $componente, $titulo, RedactorLogs::redactar((string) ($c['detalle'] ?? $titulo)), 'media', $userId
                    );
                    $nuevos += $esNuevo ? 1 : 0;
                } catch (ValidationException) {
                    // texto rechazado por el filtro de datos sensibles: no se entrega, se cuenta como límite.
                }
            }
            $run->update([
                'estado' => 'completada', 'fin_at' => now(), 'duracion_seg' => (int) $run->inicio_at->diffInSeconds(now()),
                'hallazgos_confirmados' => count($r['confirmados']), 'hallazgos_sospechas' => count($r['sospechas']),
                'limitaciones' => "Solo lectura: colas, jobs fallidos, ramas y items en progreso. Hallazgos nuevos en 4.b: {$nuevos}.",
            ]);
        } catch (Throwable $e) {
            $run->update(['estado' => 'fallida', 'fin_at' => now(), 'error' => RedactorLogs::redactar(mb_substr($e->getMessage(), 0, 500))]);
        }

        return $run->refresh();
    }

    /** Indirección para poder sustituir la auditoría en pruebas. */
    public static function auditar(): array
    {
        return AuditarSaludCircuitoJob::auditar();
    }

    private function commit(): ?string
    {
        $p = new \Symfony\Component\Process\Process(['git', 'rev-parse', '--short', 'HEAD'], base_path());
        $p->run();

        return $p->isSuccessful() ? trim($p->getOutput()) : null;
    }
}
