<?php

namespace App\Console\Commands\Active;

use App\Modules\Addons\CrmEmpresarial\Models\CrmDocumentTemplateVersion;
use App\Modules\Addons\CrmEmpresarial\Services\PlantillaMarkdownService;
use Illuminate\Console\Command;

/** Importa como BORRADOR las dos plantillas genéricas de Internet dedicado (item #561). Idempotente por contenido. */
class ImportarPlantillasGenericasCrmeCommand extends Command
{
    protected $signature = 'crme:importar-plantillas-genericas';
    protected $description = 'Importa propuesta y contrato genéricos de Internet dedicado v2.0 (borrador sujeto a revisión jurídica)';

    public function handle(PlantillaMarkdownService $svc): int
    {
        $dir = app_path('Modules/Addons/CrmEmpresarial/plantillas');
        $items = [
            ['Propuesta Comercial Internet Dedicado Empresarial v2.0', 'propuesta', 'propuesta-internet-dedicado-v2.md'],
            ['Contrato de Internet Dedicado Empresarial v2.0', 'contrato', 'contrato-internet-dedicado-v2.md'],
        ];
        foreach ($items as [$nombre, $tipo, $archivo]) {
            $md = trim((string) file_get_contents("$dir/$archivo"));
            $sha = hash('sha256', $md);
            if (CrmDocumentTemplateVersion::where('archivo_sha256', $sha)->exists()) {
                $this->line("= $nombre: ya importada.");
                continue;
            }
            $v = $svc->importar($nombre, $tipo, $md);
            $this->info("+ $nombre → versión {$v->version} (borrador).");
        }

        return self::SUCCESS;
    }
}
