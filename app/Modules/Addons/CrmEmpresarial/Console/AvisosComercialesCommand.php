<?php

namespace App\Modules\Addons\CrmEmpresarial\Console;

use App\Models\User;
use App\Modules\Addons\CrmEmpresarial\Notifications\AvisoComercial;
use App\Modules\Addons\FirmaElectronica\Mail\FirmaCorreo;
use App\Modules\Addons\Hub\Services\Correo;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Avisos comerciales internos (item #567). Todos apagados por defecto (config/crm_comercial.php).
 * Dedupe por (entidad, entidad_id, aviso, umbral) en crm_avisos_log. Patrón Flotas CheckDocumentExpirationsCommand.
 */
class AvisosComercialesCommand extends Command
{
    protected $signature = 'crm-empresarial:avisos {--dry-run : Reporta qué enviaría sin enviar ni registrar}';
    protected $description = 'Avisos comerciales internos del CRM Empresarial (propuestas y documentos por vencer, documentos sin validar)';

    private int $total = 0;

    public function handle(): int
    {
        if (! config('crm_comercial.avisos.habilitado')) {
            $this->line('Avisos comerciales apagados (crm_comercial.avisos.habilitado=false).');
            return self::SUCCESS;
        }

        $hoy = Carbon::today();
        $umbrales = config('crm_comercial.avisos.umbrales_vencimiento', [30, 7, 1]);
        rsort($umbrales);

        if (config('crm_comercial.avisos.propuesta_por_vencer')) {
            $rows = DB::table('crm_propuesta_versiones as v')
                ->join('crm_propuestas as p', function ($j) {
                    $j->on('p.id', '=', 'v.propuesta_id')->on('p.version_actual', '=', 'v.version');
                })
                ->whereIn('v.estado', ['aprobada', 'enviada', 'vista'])
                ->whereNotNull('v.vigencia_hasta')->where('v.vigencia_hasta', '>=', $hoy->toDateString())
                ->get(['p.id', 'p.folio', 'p.creada_por', 'v.vigencia_hasta']);
            foreach ($rows as $r) {
                $this->porUmbral('propuesta', $r->id, 'propuesta_por_vencer', $umbrales, $hoy, $r->vigencia_hasta,
                    $r->creada_por, fn ($d) => "La propuesta {$r->folio} vence en {$d} día(s).");
            }
        }

        if (config('crm_comercial.avisos.documento_legal_por_vencer')) {
            $rows = DB::table('crm_expediente_documentos')
                ->whereNull('deleted_at')->whereNotNull('vigencia_fin')->where('vigencia_fin', '>=', $hoy->toDateString())
                ->get(['id', 'titulo', 'subido_por', 'vigencia_fin']);
            foreach ($rows as $r) {
                $this->porUmbral('documento', $r->id, 'documento_legal_por_vencer', $umbrales, $hoy, $r->vigencia_fin,
                    $r->subido_por, fn ($d) => "El documento «{$r->titulo}» vence en {$d} día(s).");
            }
        }

        if (config('crm_comercial.avisos.documento_pendiente_validacion')) {
            $dias = (int) config('crm_comercial.avisos.dias_documento_pendiente', 7);
            $rows = DB::table('crm_expediente_documentos')
                ->whereNull('deleted_at')->where('estado_validacion', 'pendiente')
                ->where('created_at', '<=', $hoy->copy()->subDays($dias))
                ->get(['id', 'titulo', 'subido_por']);
            foreach ($rows as $r) {
                $this->enviar('documento', $r->id, 'documento_pendiente_validacion', 0, $r->subido_por,
                    "El documento «{$r->titulo}» lleva más de {$dias} días sin validar.");
            }
        }

        if (config('crm_comercial.avisos.contrato_pendiente_firma')) {
            $dias = (int) config('crm_comercial.avisos.dias_contrato_pendiente_firma', 7);
            $rows = DB::table('crm_contratos')->where('estado_firma', 'pendiente')
                ->where('updated_at', '<=', $hoy->copy()->subDays($dias))
                ->get(['id', 'folio', 'creado_por']);
            foreach ($rows as $r) {
                $this->enviar('contrato', $r->id, 'contrato_pendiente_firma', 0, $r->creado_por,
                    "El contrato {$r->folio} lleva más de {$dias} días pendiente de firma.");
            }
        }

        foreach ([
            'contrato_por_vencer' => ['umbrales_vencimiento', 'vence'],
            'contrato_renovacion' => ['umbrales_renovacion', 'debe renovarse (vence'],
        ] as $aviso => [$clave, $texto]) {
            if (! config("crm_comercial.avisos.{$aviso}")) {
                continue;
            }
            $um = config("crm_comercial.avisos.{$clave}", [30, 7, 1]);
            rsort($um);
            $rows = DB::table('crm_contratos')->where('estado_firma', 'firmado')
                ->whereNotNull('fecha_vencimiento')->where('fecha_vencimiento', '>=', $hoy->toDateString())
                ->get(['id', 'folio', 'creado_por', 'fecha_vencimiento']);
            foreach ($rows as $r) {
                $this->porUmbral('contrato', $r->id, $aviso, $um, $hoy, $r->fecha_vencimiento, $r->creado_por,
                    fn ($d) => $aviso === 'contrato_renovacion'
                        ? "El contrato {$r->folio} está por renovarse: vence en {$d} día(s)."
                        : "El contrato {$r->folio} vence en {$d} día(s).");
            }
        }

        if (config('crm_comercial.avisos.factibilidad_pendiente')) {
            $dias = (int) config('crm_comercial.avisos.dias_factibilidad_pendiente', 2);
            $rows = DB::table('crm_configuraciones_servicio')->whereNull('deleted_at')
                ->where('factibilidad', 'pendiente')->where('created_at', '<=', $hoy->copy()->subDays($dias))
                ->get(['id', 'expediente_id', 'created_by']);
            foreach ($rows as $r) {
                $this->enviar('configuracion', $r->id, 'factibilidad_pendiente', 0, $r->created_by,
                    "La factibilidad técnica del servicio #{$r->id} (expediente #{$r->expediente_id}) lleva más de {$dias} días pendiente.");
            }
        }

        if (config('crm_comercial.avisos.prospecto_sin_seguimiento')) {
            $dias = (int) config('crm_comercial.avisos.dias_prospecto_sin_seguimiento', 3);
            $rows = DB::table('ventas_prospectos as p')
                ->join('talento_colaboradores as c', 'c.id', '=', 'p.colaborador_id')
                ->whereNull('p.deleted_at')->where('p.estado', 'en_custodia')
                ->where('p.updated_at', '<=', $hoy->copy()->subDays($dias))
                ->get(['p.id', 'p.nombre', 'c.user_id']);
            foreach ($rows as $r) {
                $this->enviar('prospecto', $r->id, 'prospecto_sin_seguimiento', 0, $r->user_id,
                    "El prospecto «{$r->nombre}» lleva más de {$dias} días sin seguimiento.");
            }
        }

        $this->info(($this->option('dry-run') ? '[DRY-RUN] ' : '') . "{$this->total} aviso(s) procesados.");
        return self::SUCCESS;
    }

    private function porUmbral(string $entidad, int $id, string $aviso, array $umbrales, Carbon $hoy, string $fecha, ?int $dest, \Closure $msg): void
    {
        $dias = (int) $hoy->diffInDays(Carbon::parse($fecha), false);
        // Solo el umbral más estrecho alcanzado, para no enviar 3 avisos a la vez.
        $alcanzados = array_filter($umbrales, fn ($u) => $dias <= $u);
        if (! $alcanzados) {
            return;
        }
        $this->enviar($entidad, $id, $aviso, min($alcanzados), $dest, $msg($dias));
    }

    private function enviar(string $entidad, int $id, string $aviso, int $umbral, ?int $dest, string $mensaje): void
    {
        if (! $dest || ! ($user = User::find($dest))) {
            return; // sin responsable no hay a quién avisar
        }
        if ($this->option('dry-run')) {
            $this->warn("  [ENVIARÍA] {$aviso} {$entidad}#{$id} umbral {$umbral}: {$mensaje}");
            $this->total++;
            return;
        }
        try {
            DB::table('crm_avisos_log')->insert([
                'entidad' => $entidad, 'entidad_id' => $id, 'aviso' => $aviso, 'umbral' => $umbral,
                'destinatario_id' => $dest, 'canal' => 'interno', 'enviado_at' => now(),
            ]);
        } catch (QueryException $e) {
            return; // llave única: ya enviado
        }
        $user->notify(new AvisoComercial($aviso, $mensaje, ['entidad' => $entidad, 'entidad_id' => $id]));
        $this->total++;
        $this->enviarCorreoExterno($entidad, $id, $aviso, $umbral, $mensaje);
    }

    /**
     * Correo al cliente vía Hub Correo (clave crm.avisos_correo). Apagado por defecto
     * (crm_comercial.avisos.correo_externo). Dedupe propio con canal='correo'.
     */
    private function enviarCorreoExterno(string $entidad, int $id, string $aviso, int $umbral, string $mensaje): void
    {
        if (! config('crm_comercial.avisos.correo_externo')) {
            return;
        }
        $expedienteId = $entidad === 'propuesta'
            ? DB::table('crm_propuestas')->where('id', $id)->value('expediente_id')
            : DB::table('crm_expediente_documentos')->where('id', $id)->value('expediente_id');
        $email = $expedienteId ? DB::table('crm_expedientes')->where('id', $expedienteId)->value('email') : null;
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        // Doble candado: además del flag de config, el envío real exige settings['crm.avisos.correo_externo']='live'.
        // Cualquier otro valor (o ausente) = dry-run: solo se registra en el log, sin enviar ni marcar dedupe.
        if (DB::table('settings')->where('key', 'crm.avisos.correo_externo')->value('value') !== 'live') {
            Log::info("[crm.avisos_correo dry-run] enviaría a {$email}: {$mensaje}", ['entidad' => $entidad, 'id' => $id, 'aviso' => $aviso]);
            return;
        }
        try {
            DB::table('crm_avisos_log')->insert([
                'entidad' => $entidad, 'entidad_id' => $id, 'aviso' => $aviso, 'umbral' => $umbral,
                'destinatario_id' => null, 'canal' => 'correo', 'enviado_at' => now(),
            ]);
        } catch (QueryException $e) {
            return; // ya enviado por correo
        }
        Correo::enviar('crm.avisos_correo', $email, new FirmaCorreo('Aviso comercial', '<p>' . e($mensaje) . '</p>'));
    }
}
