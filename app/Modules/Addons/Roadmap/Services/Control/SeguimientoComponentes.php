<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlDebt;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Models\DevctlFinding;
use App\Modules\Addons\Roadmap\Models\DevctlTracked;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapIntakeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2207 — hallazgos y deuda técnica: registro, propuesta de tarea, aprobación por una persona,
 * bloqueo y cierre con evidencia.
 *
 * Nunca escribe en un item existente: no lo cierra, no lo aprueba ni le quita retenciones. Una tarea
 * nueva nace sin aprobar por RoadmapIntakeService y solo cuando una persona aprueba la propuesta.
 * Cerrar la tarea no cierra el hallazgo ni la deuda: eso pide evidencia vigente.
 */
class SeguimientoComponentes
{
    /** Item que ya no puede resolver nada: se puede proponer otro vínculo en su lugar. */
    private const ESTADOS_DESCARTADOS = ['cancelado', 'rechazado'];

    public const SOLICITUDES = ['auditoria', 'revision_humana'];

    public function __construct(private FiltroTextoSensible $filtro, private RoadmapIntakeService $intake)
    {
    }

    /** Mismo título (sin importar mayúsculas, acentos ni espacios) en el mismo componente = lo mismo. */
    public static function huella(string $titulo): string
    {
        $limpio = mb_strtolower(\Illuminate\Support\Str::ascii($titulo));

        return hash('sha256', trim(preg_replace('/[^a-z0-9]+/', ' ', $limpio)));
    }

    /** @return array{0: DevctlTracked, 1: bool} el registro y si es nuevo */
    public function registrar(
        string $clase, DevctlComponent $componente, string $titulo, string $detalle, string $severidad,
        int $userId, ?int $findingId = null
    ): array {
        $titulo = trim($titulo);
        $detalle = trim($detalle);
        $this->filtro->exigirLimpio(['titulo' => $titulo, 'detalle' => $detalle]);

        return DB::transaction(function () use ($clase, $componente, $titulo, $detalle, $severidad, $userId, $findingId) {
            // El candado del componente serializa dos altas simultáneas.
            DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $modelo = $clase === 'deuda' ? DevctlDebt::class : DevctlFinding::class;
            $huella = self::huella($titulo);

            $existente = $modelo::query()->where('component_id', $componente->id)->where('huella', $huella)->first();
            if ($existente) {
                return [$existente, false];
            }

            $datos = [
                'component_id' => $componente->id, 'titulo' => $titulo, 'detalle' => $detalle,
                'severidad' => $severidad, 'huella' => $huella, 'registrado_por_id' => $userId,
            ];
            if ($clase === 'deuda' && $findingId !== null) {
                $hallazgo = DevctlFinding::query()->where('component_id', $componente->id)->find($findingId)
                    ?? $this->rechazar('finding_id', 'Ese hallazgo no es de este componente.');
                $datos['finding_id'] = $hallazgo->id;
                // La deuda comparte la tarea que ya tenga su hallazgo: no se genera otra.
                if ($hallazgo->roadmap_item_id) {
                    $datos += ['roadmap_item_id' => $hallazgo->roadmap_item_id, 'tarea_origen' => 'vinculada'];
                }
            }

            $r = $modelo::create($datos + ['estado' => 'abierto']);
            $this->historial($r, 'registrado', $userId);

            return [$r, true];
        });
    }

    public function proponer(DevctlTracked $registro, string $accion, array $datos, int $userId): DevctlTracked
    {
        $titulo = trim((string) ($datos['titulo'] ?? '')) ?: null;
        $this->filtro->exigirLimpio(['titulo' => $titulo]);

        return $this->conCandado($registro, function (DevctlTracked $r) use ($accion, $datos, $titulo, $userId) {
            $this->exigirAbierto($r);
            if ($r->propuesta_at) {
                $this->rechazar('accion', 'Ya hay una propuesta esperando aprobación.');
            }
            $actual = $this->tarea($r->roadmap_item_id);
            if ($actual && ! in_array($actual->estado_aprobacion, self::ESTADOS_DESCARTADOS, true)) {
                $this->rechazar('accion', "Ya está ligado a la tarea #{$actual->id}.");
            }
            if ($accion === 'crear' && $r->tarea_origen === 'creada') {
                $this->rechazar('accion', 'Ya generó una tarea; vincule una existente.');
            }
            $itemId = null;
            if ($accion === 'vincular') {
                $itemId = $this->exigirVinculable((int) ($datos['item_id'] ?? 0))->id;
            }

            $r->fill([
                'propuesta_accion'  => $accion,
                'propuesta_titulo'  => $accion === 'crear' ? ($titulo ?? $r->titulo) : null,
                'propuesta_nivel'   => $accion === 'crear' ? ($datos['nivel'] ?? 'B') : null,
                'propuesta_item_id' => $itemId,
                'propuesta_por_id'  => $userId,
                'propuesta_at'      => now(),
            ])->save();
            $this->historial($r, 'propuesta', $userId, ['accion' => $accion, 'roadmap_item_id' => $itemId]);

            return $r;
        });
    }

    /**
     * La aprobación humana de la propuesta: crea la tarea (nace sin aprobar) o la vincula.
     *
     * @return array{item_id: int, creada: bool}
     */
    public function aprobar(DevctlTracked $registro, User $persona): array
    {
        return $this->conCandado($registro, function (DevctlTracked $r) use ($persona) {
            $this->exigirAbierto($r);
            if (! $r->propuesta_at) {
                $this->rechazar('propuesta', 'No hay ninguna propuesta pendiente.');
            }

            $creada = false;
            if ($r->propuesta_accion === 'vincular') {
                $item = $this->exigirVinculable((int) $r->propuesta_item_id);
            } else {
                // Deduplicado: la tarea del hallazgo o de su deuda, o un item abierto con ese título.
                $item = $this->tareaHermana($r) ?? $this->intake->abiertoConMismoTitulo($r->propuesta_titulo);
                if (! $item) {
                    $item = $this->crearTarea($r, $persona);
                    $creada = $item->wasRecentlyCreated;
                }
            }

            $r->fill([
                'roadmap_item_id' => $item->id,
                'tarea_origen'    => $creada ? 'creada' : 'vinculada',
                'aprobada_por_id' => $persona->id,
                'aprobada_at'     => now(),
            ] + $this->sinPropuesta())->save();
            $this->historial($r, $creada ? 'tarea_creada' : 'tarea_vinculada', $persona->id, ['roadmap_item_id' => $item->id]);

            return ['item_id' => $item->id, 'creada' => $creada];
        });
    }

    public function rechazarPropuesta(DevctlTracked $registro, string $motivo, int $userId): DevctlTracked
    {
        $this->filtro->exigirLimpio(['motivo' => $motivo]);

        return $this->conCandado($registro, function (DevctlTracked $r) use ($motivo, $userId) {
            if (! $r->propuesta_at) {
                $this->rechazar('propuesta', 'No hay ninguna propuesta pendiente.');
            }
            $r->fill($this->sinPropuesta())->save();
            $this->historial($r, 'propuesta_rechazada', $userId, ['motivo' => $motivo]);

            return $r;
        });
    }

    /** Marca o quita el bloqueo del registro. No toca la tarea ni el despachador. */
    public function bloquear(DevctlTracked $registro, bool $bloqueo, string $motivo, int $userId): DevctlTracked
    {
        $this->filtro->exigirLimpio(['motivo' => $motivo]);

        return $this->conCandado($registro, function (DevctlTracked $r) use ($bloqueo, $motivo, $userId) {
            $this->exigirAbierto($r);
            if ($r->bloqueo === $bloqueo) {
                $this->rechazar('bloqueo', $bloqueo ? 'Ya está marcado como bloqueo.' : 'No está marcado como bloqueo.');
            }
            $r->fill(['bloqueo' => $bloqueo, 'bloqueo_motivo' => $bloqueo ? $motivo : null])->save();
            $this->historial($r, $bloqueo ? 'bloqueo_marcado' : 'bloqueo_retirado', $userId, ['motivo' => $motivo]);

            return $r;
        });
    }

    /** Resolver exige evidencia vigente del mismo componente; el estado de la tarea no basta. */
    public function resolver(DevctlTracked $registro, int $evidenciaId, string $nota, int $userId): DevctlTracked
    {
        $this->filtro->exigirLimpio(['nota' => $nota]);

        return $this->conCandado($registro, function (DevctlTracked $r) use ($evidenciaId, $nota, $userId) {
            $this->exigirAbierto($r);
            $evidencia = DevctlEvidence::query()->where('component_id', $r->component_id)->find($evidenciaId)
                ?? $this->rechazar('evidencia_id', 'Esa evidencia no es de este componente.');
            if ($evidencia->vigencia($r->componente->version_actual) !== 'vigente') {
                $this->rechazar('evidencia_id', 'La evidencia ya no está vigente.');
            }

            return $this->cerrar($r, 'resuelto', $nota, $userId, $evidencia->id);
        });
    }

    public function descartar(DevctlTracked $registro, string $motivo, int $userId): DevctlTracked
    {
        $this->filtro->exigirLimpio(['motivo' => $motivo]);

        return $this->conCandado($registro, function (DevctlTracked $r) use ($motivo, $userId) {
            $this->exigirAbierto($r);

            return $this->cerrar($r, 'descartado', $motivo, $userId, null);
        });
    }

    /** Deja constancia de que se pide una auditoría o una revisión humana. No lanza nada automático. */
    public function solicitar(DevctlComponent $componente, string $tipo, string $motivo, int $userId): void
    {
        $this->filtro->exigirLimpio(['motivo' => $motivo]);

        DB::transaction(function () use ($componente, $tipo, $motivo, $userId) {
            $c = DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $cambios = ['solicitud' => $tipo, 'motivo' => $motivo];
            if ($tipo === 'auditoria' && in_array($c->estado_auditoria, ['sin_informacion', 'auditado'], true)) {
                $cambios['estado_auditoria'] = [$c->estado_auditoria, 'pendiente'];
                $c->estado_auditoria = 'pendiente';
                $c->save();
            }
            DevctlComponentHistory::create([
                'component_id' => $c->id, 'evento' => 'solicitud', 'cambios' => $cambios,
                'origen' => 'persona', 'user_id' => $userId,
            ]);
        });
    }

    private function crearTarea(DevctlTracked $r, User $persona): RoadmapItem
    {
        $componente = $r->componente;
        $etiqueta = array_search($componente->clave, (array) config('roadmap_modulos.alias', []), true);
        $texto = "{$r->detalle}\n\nOrigen: Control de desarrollo, {$r->clase()} #{$r->id} del componente "
            . "«{$componente->nombre}». Cerrar esta tarea no cierra el registro: hace falta evidencia.";

        return $this->intake->crear([
            'title'         => $r->propuesta_titulo,
            'description'   => $texto,
            'prompt'        => $texto,
            'modulo'        => $etiqueta !== false ? $etiqueta : $componente->nombre,
            'nivel_riesgo'  => $r->propuesta_nivel,
            'clave_externa' => "devctl:{$r->clase()}:{$r->id}:" . substr($r->huella, 0, 16),
        ], "control-desarrollo:{$persona->login_user}", true);
    }

    private function tareaHermana(DevctlTracked $r): ?RoadmapItem
    {
        $ids = $r instanceof DevctlDebt
            ? DevctlFinding::query()->whereKey($r->finding_id)->pluck('roadmap_item_id')
            : DevctlDebt::query()->where('finding_id', $r->id)->pluck('roadmap_item_id');

        foreach ($ids->filter() as $id) {
            $item = $this->tarea($id);
            if ($item && ! in_array($item->estado_aprobacion, self::ESTADOS_DESCARTADOS, true)) {
                return $item;
            }
        }

        return null;
    }

    /** Solo columnas ligeras: el log de un item pesa cientos de KB. */
    private function tarea(?int $id): ?RoadmapItem
    {
        return $id ? RoadmapItem::query()->find($id, ['id', 'estado_aprobacion']) : null;
    }

    private function exigirVinculable(int $itemId): RoadmapItem
    {
        $item = $this->tarea($itemId) ?? $this->rechazar('item_id', 'Esa tarea no existe.');
        if (in_array($item->estado_aprobacion, self::ESTADOS_DESCARTADOS, true)) {
            $this->rechazar('item_id', 'Esa tarea está cancelada o rechazada.');
        }

        return $item;
    }

    private function cerrar(DevctlTracked $r, string $estado, string $nota, int $userId, ?int $evidenciaId): DevctlTracked
    {
        $r->fill([
            'estado' => $estado, 'resolucion' => $nota, 'evidence_id' => $evidenciaId,
            'cerrado_por_id' => $userId, 'cerrado_at' => now(), 'bloqueo' => false,
        ] + $this->sinPropuesta())->save();
        $this->historial($r, $estado, $userId, ['motivo' => $nota, 'evidencia_id' => $evidenciaId]);

        return $r;
    }

    private function sinPropuesta(): array
    {
        return [
            'propuesta_accion' => null, 'propuesta_titulo' => null, 'propuesta_nivel' => null,
            'propuesta_item_id' => null, 'propuesta_por_id' => null, 'propuesta_at' => null,
        ];
    }

    private function conCandado(DevctlTracked $registro, \Closure $accion): mixed
    {
        return DB::transaction(function () use ($registro, $accion) {
            // Candado por componente: dos aprobaciones de registros hermanos no crean dos tareas.
            DevctlComponent::query()->lockForUpdate()->findOrFail($registro->component_id);

            return $accion($registro->newQuery()->lockForUpdate()->findOrFail($registro->id));
        });
    }

    private function exigirAbierto(DevctlTracked $r): void
    {
        if ($r->estado !== 'abierto') {
            $this->rechazar('estado', 'El registro ya está cerrado.');
        }
    }

    private function historial(DevctlTracked $r, string $accion, int $userId, array $extra = []): void
    {
        DevctlComponentHistory::create([
            'component_id' => $r->component_id,
            'evento'       => $r->clase(),
            'cambios'      => ['accion' => $accion, 'registro_id' => $r->id] + array_filter($extra, fn ($v) => $v !== null),
            'origen'       => 'persona',
            'user_id'      => $userId,
        ]);
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
