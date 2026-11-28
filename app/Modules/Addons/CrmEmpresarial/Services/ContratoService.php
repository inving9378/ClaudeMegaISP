<?php

namespace App\Modules\Addons\CrmEmpresarial\Services;

use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmContratoHistorial;
use App\Modules\Addons\CrmEmpresarial\Models\CrmPropuesta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Contratos empresariales (item #564). Se generan SOLO desde una propuesta ACEPTADA y su expediente;
 * nunca inventan datos (lo que falta se reporta); firmado = inmutable (adenda/convenio/contrato nuevo).
 * NO conecta con CapaContrato ni facturación: pendiente para Irving.
 */
class ContratoService
{
    public const TIPOS = ['contrato', 'adenda', 'convenio'];
    public const CAMPOS_CONTRADICCION = ['precio', 'plazo_meses', 'capacidad', 'sla', 'ip'];

    public function __construct(private ExpedienteValidador $validador = new ExpedienteValidador())
    {
    }

    /** @param array $datos plantilla_version_id, emision_id, numero_orden_compra, cargos, sla, fecha_inicio_efectiva, fecha_vencimiento, cliente_id, anexos, firmantes_meganet */
    public function generar(CrmPropuesta $p, array $datos = [], ?int $userId = null): CrmContrato
    {
        $v = $p->vigente();
        if (! $v || $v->estado !== 'aceptada') {
            throw ValidationException::withMessages(['propuesta' => ['Sólo se genera contrato desde una propuesta aceptada.']]);
        }
        $e = $p->expediente;
        $val = $this->validador->validar($e, 'enviar_firma');
        $rep = $e->representantes()->where('estado_validacion', 'validado')->first();
        $faltan = array_merge($val['faltantes'], $val['errores']);
        if (! $rep) {
            $faltan['representante_validado'] = 'Representante legal validado';
        }
        if ($faltan) {
            throw ValidationException::withMessages(['expediente' => ['Faltan datos para generar contrato: ' . implode(', ', $faltan)]]);
        }
        $s = $v->snapshot;

        return DB::transaction(function () use ($p, $v, $e, $rep, $s, $datos, $userId) {
            $c = CrmContrato::create([
                'folio' => 'CON-' . $e->id . '-' . strtoupper(substr(uniqid(), -6)),
                'version' => 1, 'tipo' => 'contrato',
                'cliente_id' => $datos['cliente_id'] ?? null,
                'expediente_id' => $e->id, 'propuesta_aceptada_id' => $p->id, 'propuesta_version_id' => $v->id,
                'plantilla_version_id' => $datos['plantilla_version_id'] ?? null,
                'emision_id' => $datos['emision_id'] ?? null,
                'precio_pactado' => $s['precio'] ?? null, 'plazo_meses' => $s['plazo_meses'] ?? null,
                'cargos' => $datos['cargos'] ?? null, 'sla' => $datos['sla'] ?? ($s['sla'] ?? null),
                'numero_orden_compra' => $datos['numero_orden_compra'] ?? null,
                'firmantes' => ['cliente' => ['representante_id' => $rep->id, 'nombre' => $rep->nombre ?? null], 'meganet' => $datos['firmantes_meganet'] ?? null],
                'estado_firma' => 'borrador',
                'fecha_inicio_efectiva' => $datos['fecha_inicio_efectiva'] ?? null,
                'fecha_vencimiento' => $datos['fecha_vencimiento'] ?? null,
                'anexos' => $datos['anexos'] ?? [],
                'snapshot' => $s, 'creado_por' => $userId,
            ]);
            $this->registrar($c, null, 'borrador', null, $userId);

            return $c;
        });
    }

    /** Cambia datos mientras NO esté firmado (el modelo lo garantiza también). */
    public function editar(CrmContrato $c, array $cambios, ?int $userId = null): CrmContrato
    {
        $this->exigirNoFirmado($c);
        $c->update(array_intersect_key($cambios, array_flip([
            'precio_pactado', 'plazo_meses', 'cargos', 'sla', 'numero_orden_compra',
            'fecha_inicio_efectiva', 'fecha_vencimiento', 'anexos', 'plantilla_version_id', 'emision_id',
        ])));

        return $c->fresh();
    }

    public function enviarAFirma(CrmContrato $c, ?int $userId = null): CrmContrato
    {
        return $this->transicionar($c, 'borrador', 'pendiente', null, $userId);
    }

    /** Firma: calcula el hash final del contenido y queda inmutable. */
    public function firmar(CrmContrato $c, ?int $userId = null): CrmContrato
    {
        return DB::transaction(function () use ($c, $userId) {
            $c = CrmContrato::lockForUpdate()->findOrFail($c->id);
            if ($c->estado_firma !== 'pendiente') {
                throw ValidationException::withMessages(['estado' => ["El contrato está «{$c->estado_firma}»: sólo se firma uno pendiente."]]);
            }
            $this->registrar($c, 'pendiente', 'firmado', null, $userId);
            $c->update(['estado_firma' => 'firmado', 'firmado_at' => now(), 'hash_final' => $this->hash($c)]);

            return $c->fresh();
        });
    }

    public function cancelar(CrmContrato $c, string $motivo, ?int $userId = null): CrmContrato
    {
        return $this->transicionar($c, ['borrador', 'pendiente'], 'cancelado', $motivo, $userId);
    }

    /** Un firmado sólo cambia con adenda/convenio: nace como borrador ligado al padre, con versión siguiente. */
    public function derivar(CrmContrato $padre, string $tipo, array $cambios, string $motivo, ?int $userId = null): CrmContrato
    {
        if (! in_array($tipo, ['adenda', 'convenio'], true)) {
            throw ValidationException::withMessages(['tipo' => ['El tipo debe ser adenda o convenio.']]);
        }
        if ($padre->estado_firma !== 'firmado') {
            throw ValidationException::withMessages(['estado' => ['Sólo se deriva adenda/convenio de un contrato firmado; el borrador se edita.']]);
        }
        return DB::transaction(function () use ($padre, $tipo, $cambios, $motivo, $userId) {
            $n = CrmContrato::where('contrato_padre_id', $padre->id)->count() + 1;
            $base = $padre->only(['cliente_id', 'expediente_id', 'propuesta_aceptada_id', 'propuesta_version_id', 'plantilla_version_id',
                'precio_pactado', 'plazo_meses', 'cargos', 'sla', 'numero_orden_compra', 'firmantes', 'fecha_inicio_efectiva', 'fecha_vencimiento', 'anexos', 'snapshot']);
            $c = CrmContrato::create(array_merge($base, array_intersect_key($cambios, $base), [
                'folio' => $padre->folio . '-' . strtoupper(substr($tipo, 0, 1)) . $n,
                'version' => $padre->version + $n, 'tipo' => $tipo, 'contrato_padre_id' => $padre->id,
                'estado_firma' => 'borrador', 'emision_id' => null, 'creado_por' => $userId,
            ]));
            $this->registrar($c, null, 'borrador', $motivo, $userId);

            return $c;
        });
    }

    /** Hash del contenido contractual (estable ante el orden de claves). */
    public function hash(CrmContrato $c): string
    {
        $d = $c->only(['folio', 'version', 'tipo', 'contrato_padre_id', 'expediente_id', 'propuesta_aceptada_id', 'propuesta_version_id',
            'plantilla_version_id', 'emision_id', 'precio_pactado', 'plazo_meses', 'cargos', 'sla', 'numero_orden_compra', 'firmantes',
            'fecha_inicio_efectiva', 'fecha_vencimiento', 'anexos', 'snapshot']);

        return hash('sha256', json_encode($this->ordenar($d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Contradicciones entre fuentes (contrato, propuesta, condiciones particulares, anexo técnico, SLA).
     * Sólo REPORTA, no corrige. Cada fuente: ['campo' => valor]; los campos ausentes no cuentan.
     * @return array<int,array{campo:string,valores:array<string,mixed>}|array{campo:string,aviso:string}>
     */
    public function contradicciones(CrmContrato $c): array
    {
        $s = $c->snapshot ?? [];
        $fuentes = [
            'contrato' => ['precio' => $c->precio_pactado, 'plazo_meses' => $c->plazo_meses, 'sla' => $c->sla,
                'capacidad' => $c->cargos['capacidad'] ?? null, 'ip' => $c->cargos['ip'] ?? null],
            'propuesta' => array_intersect_key($s, array_flip(self::CAMPOS_CONTRADICCION)),
            'condiciones_particulares' => (array) ($s['condiciones_particulares'] ?? []),
            'anexo_tecnico' => (array) ($s['anexo_tecnico'] ?? []),
            'sla' => isset($s['sla_documento']) ? ['sla' => $s['sla_documento']] : [],
        ];
        $out = [];
        foreach (self::CAMPOS_CONTRADICCION as $campo) {
            $vals = [];
            foreach ($fuentes as $nombre => $f) {
                if (isset($f[$campo]) && $f[$campo] !== '' && $f[$campo] !== []) {
                    $vals[$nombre] = $f[$campo];
                }
            }
            $distintos = array_unique(array_map(fn ($v) => json_encode($this->normalizar($v)), $vals));
            if (count($distintos) > 1) {
                $out[] = ['campo' => $campo, 'valores' => $vals];
            }
        }
        if (! empty($s['anexo_tecnico']) && empty($s['prelacion'])) {
            $out[] = ['campo' => 'prelacion', 'aviso' => 'Hay anexo técnico y ninguna cláusula expresa de prelación: no se asume cuál prevalece.'];
        }

        return $out;
    }

    private function transicionar(CrmContrato $c, string|array $de, string $a, ?string $motivo, ?int $userId): CrmContrato
    {
        return DB::transaction(function () use ($c, $de, $a, $motivo, $userId) {
            $c = CrmContrato::lockForUpdate()->findOrFail($c->id);
            if (! in_array($c->estado_firma, (array) $de, true)) {
                throw ValidationException::withMessages(['estado' => ["Transición no permitida: {$c->estado_firma} → {$a}."]]);
            }
            if ($a === 'cancelado' && blank($motivo)) {
                throw ValidationException::withMessages(['motivo' => ['Indica el motivo.']]);
            }
            $this->registrar($c, $c->estado_firma, $a, $motivo, $userId);
            $c->update(['estado_firma' => $a]);

            return $c->fresh();
        });
    }

    private function exigirNoFirmado(CrmContrato $c): void
    {
        if ($c->estado_firma !== 'borrador') {
            throw ValidationException::withMessages(['estado' => ["El contrato está «{$c->estado_firma}»: ya no se edita (firmado = adenda, convenio o contrato nuevo)."]]);
        }
    }

    private function registrar(CrmContrato $c, ?string $de, string $a, ?string $motivo, ?int $userId): void
    {
        CrmContratoHistorial::create(['contrato_id' => $c->id, 'de' => $de, 'a' => $a, 'motivo' => $motivo, 'por' => $userId]);
    }

    private function normalizar(mixed $v): mixed
    {
        return is_numeric($v) ? (float) $v : (is_array($v) ? $this->ordenar($v) : $v);
    }

    private function ordenar(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        $v = array_map(fn ($x) => $this->ordenar($x), $v);
        array_is_list($v) ? null : ksort($v);

        return $v;
    }
}
