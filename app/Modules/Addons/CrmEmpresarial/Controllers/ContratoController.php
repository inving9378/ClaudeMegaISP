<?php

namespace App\Modules\Addons\CrmEmpresarial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmPropuesta;
use App\Modules\Addons\CrmEmpresarial\Services\ContratoService;
use Illuminate\Http\Request;

/** Contratos empresariales (item #564). Sin UI aún: sólo API. */
class ContratoController extends Controller
{
    public function index(Request $r, int $expediente)
    {
        $this->can($r, 'view');

        return response()->json(CrmContrato::where('expediente_id', $expediente)->with('historial')->orderByDesc('id')->get());
    }

    public function show(Request $r, string $uuid, ContratoService $svc)
    {
        $this->can($r, 'view');
        $c = CrmContrato::where('uuid', $uuid)->with('historial')->firstOrFail();

        return response()->json(['contrato' => $c, 'contradicciones' => $svc->contradicciones($c)]);
    }

    public function generar(Request $r, int $propuesta, ContratoService $svc)
    {
        $this->can($r, 'generar');
        $d = $r->validate(['numero_orden_compra' => 'nullable|string|max:60', 'fecha_inicio_efectiva' => 'nullable|date',
            'fecha_vencimiento' => 'nullable|date', 'plantilla_version_id' => 'nullable|integer', 'cliente_id' => 'nullable|integer']);

        return response()->json($svc->generar(CrmPropuesta::findOrFail($propuesta), $d, $r->user()->id), 201);
    }

    public function editar(Request $r, string $uuid, ContratoService $svc)
    {
        $this->can($r, 'generar');

        return response()->json($svc->editar($this->buscar($uuid), $r->all(), $r->user()->id));
    }

    public function transicion(Request $r, string $uuid, ContratoService $svc)
    {
        $this->can($r, 'generar');
        $d = $r->validate(['a' => 'required|in:pendiente,firmado,cancelado', 'motivo' => 'nullable|string']);
        $c = $this->buscar($uuid);
        $res = match ($d['a']) {
            'pendiente' => $svc->enviarAFirma($c, $r->user()->id),
            'firmado' => $svc->firmar($c, $r->user()->id),
            'cancelado' => $svc->cancelar($c, (string) ($d['motivo'] ?? ''), $r->user()->id),
        };

        return response()->json($res);
    }

    public function derivar(Request $r, string $uuid, ContratoService $svc)
    {
        $this->can($r, 'generar');
        $d = $r->validate(['tipo' => 'required|in:adenda,convenio', 'motivo' => 'required|string']);

        return response()->json($svc->derivar($this->buscar($uuid), $d['tipo'], $r->except(['tipo', 'motivo']), $d['motivo'], $r->user()->id), 201);
    }

    private function buscar(string $uuid): CrmContrato
    {
        return CrmContrato::where('uuid', $uuid)->firstOrFail();
    }

    private function can(Request $r, string $accion): void
    {
        abort_unless($r->user()?->can("crm-empresarial.contratos.$accion"), 403);
    }
}
