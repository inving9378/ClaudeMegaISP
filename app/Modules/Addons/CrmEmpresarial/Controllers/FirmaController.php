<?php

namespace App\Modules\Addons\CrmEmpresarial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmFirmaVinculo;
use App\Modules\Addons\CrmEmpresarial\Models\CrmPropuesta;
use App\Modules\Addons\CrmEmpresarial\Services\CrmFirmaService;
use Illuminate\Http\Request;

/** Firma desde el expediente (item #566). Pestaña «Contratos y firmas»: pendiente la UI; esto es la API. */
class FirmaController extends Controller
{
    public function index(Request $r, int $expediente, CrmFirmaService $svc)
    {
        $this->can($r, 'view');

        return response()->json($svc->estado($expediente, (bool) $r->user()->can('crm-empresarial.firmas.evidencia.view')));
    }

    public function enviar(Request $r, int $expediente, CrmFirmaService $svc)
    {
        $this->can($r, 'enviar');
        $d = $r->validate(['tipo' => 'required|in:propuesta,contrato,anexo,acta', 'id' => 'required|integer', 'secuencial' => 'boolean']);
        $doc = $d['tipo'] === 'propuesta' ? CrmPropuesta::findOrFail($d['id']) : CrmContrato::findOrFail($d['id']);
        abort_unless((int) $doc->expediente_id === $expediente, 404);
        $res = $svc->enviar($doc, (bool) ($d['secuencial'] ?? false), $r->user()->id, $d['tipo']);

        // Los enlaces con token NO se devuelven: salen sólo por el canal de correo del firmante.
        return response()->json(['vinculo_id' => $res['vinculo']->id, 'solicitud_id' => $res['vinculo']->solicitud_id], 201);
    }

    public function reenviar(Request $r, int $vinculo, CrmFirmaService $svc)
    {
        $this->can($r, 'enviar');

        return response()->json(['reenviados' => count($svc->reenviar(CrmFirmaVinculo::findOrFail($vinculo)))]);
    }

    public function cancelar(Request $r, int $vinculo, CrmFirmaService $svc)
    {
        $this->can($r, 'cancelar');
        $d = $r->validate(['motivo' => 'required|string|max:500']);
        $svc->cancelar(CrmFirmaVinculo::findOrFail($vinculo), $d['motivo'], $r->user()->id);

        return response()->json(['ok' => true]);
    }

    private function can(Request $r, string $accion): void
    {
        abort_unless($r->user()?->can("crm-empresarial.firmas.$accion"), 403);
    }
}
