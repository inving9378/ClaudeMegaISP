<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Services\EvidenciaRevisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** #1710 (R1/F1): alertas de evidencia por orden y reglas por tipo de orden (solo alerta). */
class EvidenciaRevisionController extends Controller
{
    public function alertas(string $origen, int $ordenId, EvidenciaRevisionService $svc)
    {
        abort_unless(in_array($origen, ['work_order', 'task'], true), 404);

        return response()->json($svc->estado($origen, $ordenId));
    }

    public function resolver(Request $request, int $alertaId, EvidenciaRevisionService $svc)
    {
        $d = $request->validate(['estado' => 'required|in:autorizada,descartada', 'motivo' => 'required|string|max:500']);
        // #1713: autorizar un cierre en rojo es decisión de supervisor (permiso propio); descartar sigue con .editar.
        // #1918 (S4.4): además de los roles con ese permiso, autoriza el supervisor DIRECTO del técnico de la orden
        // (permiso de equipo + relación validada aquí en el servidor).
        $esDirecto = false;
        if ($d['estado'] === 'autorizada') {
            $u = $request->user();
            $esDirecto = $this->esSupervisorDirectoDeLaAlerta($alertaId, (int) $u->id) && $u->can('talento.evidencia_cierre.autorizar_equipo');
            abort_unless($u->can('talento.evidencia_cierre.autorizar') || $esDirecto, 403, 'Sin permiso para autorizar el cierre como supervisor.');
        }
        $r = $svc->resolver($alertaId, $d['estado'], $d['motivo'], (int) $request->user()->id, $esDirecto);

        return response()->json($r, $r['success'] ? 200 : ($r['status_code'] ?? 422));
    }

    /** #1918: ¿el usuario es el supervisor directo de algún técnico asignado a la orden de la alerta? */
    private function esSupervisorDirectoDeLaAlerta(int $alertaId, int $userId): bool
    {
        $a = DB::table('talento_evidencia_alertas')->where('id', $alertaId)->first(['origen', 'orden_id']);
        if (! $a) {
            return false;
        }
        $tecnicos = $a->origen === 'task'
            ? DB::table('task_user')->where('task_id', $a->orden_id)->pluck('user_id')
            : DB::table('talento_work_orders as w')->join('talento_colaboradores as c', 'c.id', '=', 'w.colaborador_id')
                ->where('w.id', $a->orden_id)->pluck('c.user_id');
        $alcance = app(\App\Services\Supervision\AlcanceSupervisionService::class);

        return $tecnicos->contains(fn ($t) => $alcance->supervisorDe((int) $t) === $userId);
    }

    /** #1712: gasto del mes de la IA de visión contra su tope. */
    public function iaEstado(\App\Modules\Addons\Talento\Services\EvidenciaIaService $ia)
    {
        return response()->json($ia->estadoGasto());
    }

    /** #1712: foto de la evidencia. Las de identificación (dato sensible) piden el permiso propio y quedan en bitácora. */
    public function foto(Request $request, int $mediaId)
    {
        $m = \App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia::findOrFail($mediaId);
        if ($m->isSensitive()) {
            abort_unless($request->user()->can('talento.evidencia_documento.view'), 403, 'Sin permiso para ver documentos de identificación.');
            $path = \Illuminate\Support\Facades\Crypt::decryptString($m->file_path);
            \App\Modules\Addons\Talento\Services\TalentoOrderEventRecorder::registrar(
                $m->tarea_id ? 'task' : 'work_order', (int) ($m->tarea_id ?: $m->work_order_id), 'documento_visto', null, null,
                (int) $request->user()->id, null, ['media_id' => $m->id]);
        } else {
            $path = $m->file_path;
        }
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path);
    }

    public function reglas()
    {
        return response()->json([
            'catalogo' => EvidenciaRevisionService::REGLAS,
            'reglas'   => DB::table('talento_evidencia_reglas')->orderBy('ot_type_id')->orderBy('regla')->get(),
        ]);
    }

    /** Crea o actualiza la regla de un tipo de orden (ot_type_id null = general). */
    public function guardarRegla(Request $request, int $id)
    {
        $d = $request->validate([
            'ot_type_id'       => 'nullable|integer',
            'regla'            => 'required|in:' . implode(',', EvidenciaRevisionService::REGLAS),
            'activa'           => 'required|boolean',
            'severidad'        => 'required|in:info,aviso,bloquea',
            'parametros'       => 'nullable|array',
            'parametros.distancia_m' => 'nullable|numeric|min:10|max:100000',
            'parametros.referencia'  => 'nullable|in:caja,cliente,orden',
        ]);
        $fila = [
            'activa' => $d['activa'], 'severidad' => $d['severidad'],
            'parametros' => isset($d['parametros']) ? json_encode($d['parametros']) : null, 'updated_at' => now(),
        ];
        $existe = DB::table('talento_evidencia_reglas')->where('regla', $d['regla'])
            ->when(isset($d['ot_type_id']), fn ($q) => $q->where('ot_type_id', $d['ot_type_id']), fn ($q) => $q->whereNull('ot_type_id'))->first();
        if ($existe) {
            DB::table('talento_evidencia_reglas')->where('id', $existe->id)->update($fila);
        } else {
            DB::table('talento_evidencia_reglas')->insert($fila + ['ot_type_id' => $d['ot_type_id'] ?? null, 'regla' => $d['regla'], 'created_at' => now()]);
        }

        return response()->json(['success' => true]);
    }
}
