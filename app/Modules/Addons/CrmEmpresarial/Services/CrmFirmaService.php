<?php

namespace App\Modules\Addons\CrmEmpresarial\Services;

use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpediente;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpedienteDocumento;
use App\Modules\Addons\CrmEmpresarial\Models\CrmFirmaVinculo;
use App\Modules\Addons\CrmEmpresarial\Models\CrmPropuesta;
use App\Modules\Addons\CrmEmpresarial\Models\DocumentoEmision;
use App\Modules\Addons\FirmaElectronica\Models\FirmaEvidencia;
use App\Modules\Addons\FirmaElectronica\Models\FirmaSolicitud;
use App\Modules\Addons\FirmaElectronica\Services\FirmaSolicitudService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Firma de propuestas, contratos, anexos y actas desde el expediente (item #566, épica #554).
 * Usa la firma electrónica única (FirmaElectronica); NO monta proveedor propio. Nunca inventa firmantes:
 * los de Meganet salen del contrato (`firmantes.meganet`) o de `config('crm_empresarial.firmantes_meganet')`.
 */
class CrmFirmaService
{
    public const TIPOS = ['propuesta', 'contrato', 'anexo', 'acta'];

    public function __construct(
        private FirmaSolicitudService $firma,
        private ExpedienteValidador $validador = new ExpedienteValidador(),
        private ContratoService $contratos = new ContratoService(),
    ) {
    }

    /**
     * @param CrmPropuesta|CrmContrato $doc  propuesta o contrato (anexo/acta: contrato con tipo adenda/convenio o documento ligado al contrato)
     * @return array{vinculo:CrmFirmaVinculo,enlaces:array<int,string>}
     */
    public function enviar(CrmPropuesta|CrmContrato $doc, bool $secuencial = false, ?int $userId = null, ?string $tipo = null): array
    {
        $tipo ??= $doc instanceof CrmPropuesta ? 'propuesta' : 'contrato';
        if (! in_array($tipo, self::TIPOS, true)) {
            throw ValidationException::withMessages(['tipo' => ['Tipo de documento no soportado.']]);
        }
        $e = CrmExpediente::findOrFail($doc->expediente_id);
        $val = $this->validador->validar($e, 'enviar_firma');
        $faltan = array_merge($val['faltantes'], $val['errores']);

        $reps = $e->representantes()->where('estado_validacion', 'validado')->get();
        if ($reps->isEmpty()) {
            $faltan['representante_validado'] = 'Representante legal validado';
        }
        $participantes = [];
        foreach ($reps as $r) {
            if (blank($r->correo_legal)) {
                $faltan['correo_representante_' . $r->id] = "Correo del representante {$r->nombre}";
                continue;
            }
            $participantes[] = ['nombre' => $r->nombre, 'correo' => $r->correo_legal, 'rol' => 'cliente'];
        }
        $meganet = $this->firmantesMeganet($doc);
        if (! $meganet) {
            $faltan['firmantes_meganet'] = 'Firmantes de Meganet (nombre y correo)';
        }
        if ($faltan) {
            throw ValidationException::withMessages(['firma' => ['Faltan datos para enviar a firma: ' . implode(', ', $faltan)]]);
        }
        foreach ($meganet as $m) {
            $participantes[] = ['nombre' => $m['nombre'], 'correo' => $m['correo'], 'rol' => 'meganet'];
        }

        if ($doc instanceof CrmContrato && $doc->estado_firma !== 'borrador') {
            throw ValidationException::withMessages(['estado' => ["El contrato está «{$doc->estado_firma}»: sólo se envía a firma un borrador."]]);
        }
        if ($doc instanceof CrmPropuesta && $doc->estado !== 'aprobada' && ! in_array($doc->estado, ['enviada', 'vista'], true)) {
            throw ValidationException::withMessages(['estado' => ["La propuesta está «{$doc->estado}»: sólo se firma una aprobada o enviada."]]);
        }

        return DB::transaction(function () use ($doc, $tipo, $e, $participantes, $secuencial, $userId) {
            $sha = $this->huella($doc);
            $s = $this->firma->crear($participantes, $doc instanceof CrmContrato ? $doc->emision_id : null, $secuencial, $userId, $sha);
            $enlaces = $this->firma->enviar($s);
            if ($doc instanceof CrmContrato) {
                $this->contratos->enviarAFirma($doc, $userId);
            }
            $v = CrmFirmaVinculo::create([
                'expediente_id' => $e->id, 'documento_tipo' => $tipo, 'documento_id' => $doc->id,
                'solicitud_id' => $s->id, 'creado_por' => $userId,
            ]);

            return ['vinculo' => $v, 'enlaces' => $enlaces];
        });
    }

    /** Estado de las firmas del expediente: solicitud, participantes y (con permiso) evidencias. */
    public function estado(int $expedienteId, bool $conEvidencias = false): array
    {
        return CrmFirmaVinculo::where('expediente_id', $expedienteId)->with('solicitud.participantes')->orderByDesc('id')->get()
            ->map(function (CrmFirmaVinculo $v) use ($conEvidencias) {
                $row = [
                    'vinculo_id' => $v->id, 'documento_tipo' => $v->documento_tipo, 'documento_id' => $v->documento_id,
                    'solicitud_uuid' => $v->solicitud?->uuid, 'estado' => $v->solicitud?->estado,
                    'participantes' => $v->solicitud?->participantes->map(fn ($p) => $p->only(['nombre', 'correo', 'rol', 'orden', 'estado', 'firmado_at']))->all() ?? [],
                    'aplicado_at' => $v->aplicado_at,
                ];
                if ($conEvidencias && $v->solicitud) {
                    $row['evidencias'] = FirmaEvidencia::where('solicitud_id', $v->solicitud_id)->get()
                        ->map(fn ($e) => $e->only(['identidad_declarada', 'correo', 'metodo_autenticacion', 'id_transaccion', 'sha256_original', 'sha256_firmado', 'firmado_at']))->all();
                }

                return $row;
            })->all();
    }

    /** Reenvío: nuevos enlaces para los participantes pendientes de una solicitud viva. */
    public function reenviar(CrmFirmaVinculo $v): array
    {
        $s = $v->solicitud;
        if (! $s || $s->esTerminal()) {
            throw ValidationException::withMessages(['estado' => ['La solicitud ya terminó: no se reenvía.']]);
        }
        $enlaces = [];
        foreach ($s->participantes()->where('estado', '!=', 'firmado')->get() as $p) {
            $enlaces[$p->id] = app(\App\Modules\Addons\FirmaElectronica\Services\FirmaTokenService::class)->emitir($p, $s->expira_at);
        }

        return $enlaces;
    }

    /** Cancela la solicitud y devuelve el contrato a borrador→cancelado sólo si aún no estaba firmado. */
    public function cancelar(CrmFirmaVinculo $v, string $motivo, ?int $userId = null): void
    {
        if (blank($motivo)) {
            throw ValidationException::withMessages(['motivo' => ['Indica el motivo.']]);
        }
        $s = $v->solicitud;
        if ($s) {
            if ($s->estado === FirmaSolicitud::FIRMADA) {
                throw ValidationException::withMessages(['estado' => ['La solicitud ya está firmada: no se cancela.']]);
            }
            $this->firma->cancelar($s);
        }
        if ($v->documento_tipo === 'contrato') {
            $c = CrmContrato::find($v->documento_id);
            if ($c && $c->estado_firma === 'pendiente') {
                $this->contratos->cancelar($c, $motivo, $userId);
            }
        }
    }

    /**
     * Refleja el resultado cuando la solicitud quedó FIRMADA. Idempotente (aplicado_at).
     * Contrato → firmado con hash_final (inmutable); propuesta → aceptada; resultado = documento del expediente
     * y, si hay plantilla, emisión inmutable. Copia a las partes sólo con el interruptor encendido.
     */
    public function aplicarResultado(int $solicitudId): void
    {
        foreach (CrmFirmaVinculo::where('solicitud_id', $solicitudId)->whereNull('aplicado_at')->get() as $v) {
            DB::transaction(function () use ($v) {
                $v = CrmFirmaVinculo::lockForUpdate()->find($v->id);
                if (! $v || $v->aplicado_at) {
                    return;
                }
                $titulo = ucfirst($v->documento_tipo) . ' firmado';
                if ($v->documento_tipo === 'contrato') {
                    $c = CrmContrato::findOrFail($v->documento_id);
                    $c = $this->contratos->firmar($c, $v->creado_por);
                    $titulo = "Contrato {$c->folio} firmado";
                    if ($c->plantilla_version_id) {
                        DocumentoEmision::create([
                            'folio' => 'EMI-FIR-' . strtoupper(substr(uniqid(), -8)),
                            'plantilla_version_id' => $c->plantilla_version_id, 'entidad_tipo' => 'contrato_firmado', 'entidad_id' => $c->id,
                            'datos_snapshot' => ['hash_final' => $c->hash_final, 'solicitud_id' => $v->solicitud_id, 'folio' => $c->folio],
                            'emitido_por' => $v->creado_por,
                        ]);
                    }
                } elseif ($v->documento_tipo === 'propuesta') {
                    $p = CrmPropuesta::findOrFail($v->documento_id);
                    $ver = $p->vigente();
                    $ps = new PropuestaService();
                    if ($ver && $ver->estado === 'aprobada') {
                        $ver = $ps->transicionar($ver, 'enviada', $v->creado_por);
                    }
                    if ($ver && in_array($ver->estado, ['enviada', 'vista'], true)) {
                        $ps->transicionar($ver, 'aceptada', $v->creado_por);
                    }
                }
                CrmExpedienteDocumento::create([
                    'uuid' => (string) \Illuminate\Support\Str::uuid(), 'expediente_id' => $v->expediente_id,
                    'tipo' => $v->documento_tipo . '_firmado', 'titulo' => $titulo, 'estado_validacion' => 'validado', 'subido_por' => $v->creado_por,
                ]);
                $v->update(['aplicado_at' => now()]);
            });
            $this->copiaAPartes($v);
        }
    }

    private function copiaAPartes(CrmFirmaVinculo $v): void
    {
        if (! config('crm_empresarial.firma_copia_correo', false)) {
            return;
        }
        $s = FirmaSolicitud::with('participantes')->find($v->solicitud_id);
        foreach ($s?->participantes ?? [] as $p) {
            try {
                Mail::raw("El documento ({$v->documento_tipo}) quedó firmado por todas las partes. Huella: {$s->sha256_original}", fn ($m) => $m->to($p->correo)->subject('Documento firmado'));
            } catch (\Throwable $e) {
                Log::warning('Copia de firma no enviada: ' . $e->getMessage());
            }
        }
    }

    /** @return array<int,array{nombre:string,correo:string}> sólo los completos */
    private function firmantesMeganet(CrmPropuesta|CrmContrato $doc): array
    {
        $fuente = $doc instanceof CrmContrato ? ($doc->firmantes['meganet'] ?? null) : null;
        $fuente = $fuente ?: config('crm_empresarial.firmantes_meganet', []);

        return array_values(array_filter((array) $fuente, fn ($m) => is_array($m) && filled($m['nombre'] ?? null) && filled($m['correo'] ?? null)));
    }

    private function huella(CrmPropuesta|CrmContrato $doc): string
    {
        if ($doc instanceof CrmContrato) {
            return $this->contratos->hash($doc);
        }

        return hash('sha256', json_encode($doc->vigente()?->snapshot ?? [], JSON_UNESCAPED_UNICODE));
    }
}
