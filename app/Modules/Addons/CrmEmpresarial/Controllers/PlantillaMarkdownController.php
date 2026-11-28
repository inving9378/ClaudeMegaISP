<?php

namespace App\Modules\Addons\CrmEmpresarial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CrmEmpresarial\Models\CrmDocumentTemplateVersion;
use App\Modules\Addons\CrmEmpresarial\Services\PlantillaMarkdownService;
use Illuminate\Http\Request;

/** Pantalla /crm-empresarial/plantillas-markdown (item #561). Permiso: ruta crm-empresarial.expediente.view. */
class PlantillaMarkdownController extends Controller
{
    public function __construct(private PlantillaMarkdownService $svc)
    {
    }

    public function index()
    {
        return view('addon-crm-empresarial::plantillas-markdown', [
            'versiones' => $this->svc->versiones(),
            'historial' => $this->svc->historial(),
        ]);
    }

    public function importar(Request $r)
    {
        $d = $r->validate([
            'nombre' => 'required|string|max:200',
            'tipo' => 'required|in:propuesta,contrato',
            'archivo' => 'required|file|max:512|mimes:md,markdown,txt',
        ]);
        $v = $this->svc->importar($d['nombre'], $d['tipo'], (string) file_get_contents($r->file('archivo')->getRealPath()), auth()->id());

        return redirect()->route('crme.plantillas-md.index')->with('ok', "Plantilla importada como borrador (versión {$v->version}).");
    }

    public function vistaPrevia(int $id)
    {
        $v = CrmDocumentTemplateVersion::findOrFail($id);
        $r = $this->svc->renderizar($this->svc->markdown($v), $this->svc->contextoDemo('DEMO-VISTA-PREVIA'));

        return response($this->svc->paginaHtml($r['html'], $v->estado !== 'publicada'));
    }

    public function emitir(int $id)
    {
        $e = $this->svc->emitirDemo(CrmDocumentTemplateVersion::findOrFail($id), auth()->id());

        return redirect()->route('crme.plantillas-md.index')->with('ok', "Emitido {$e->folio}.");
    }
}
