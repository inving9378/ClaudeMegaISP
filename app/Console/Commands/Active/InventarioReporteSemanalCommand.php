<?php

namespace App\Console\Commands\Active;

use App\Mail\StandardMail;
use App\Modules\Addons\Inventario\Services\ReporteSemanalAlmacenService as Svc;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** #2376 — reporte semanal de almacén para sus responsables. Sin --vista-previa solo corre si toca (día/hora/activo). */
class InventarioReporteSemanalCommand extends Command
{
    protected $signature = 'inventario:reporte-semanal {--vista-previa : Solo imprime, no envía} {--forzar : Ignora día/hora/activo}';
    protected $description = 'Envía a cada responsable el reporte semanal de lo entregado por operadores en sus almacenes';

    public function handle(Svc $svc): int
    {
        $preview = $this->option('vista-previa');
        if (! $preview && ! $this->option('forzar') && ! $svc->toca()) {
            return self::SUCCESS;
        }
        [$d, $h] = Svc::semanaPasada();
        $envia = ! $preview && config('inventario.reporte_semanal_envio_real');
        foreach ($svc->porResponsable($d, $h) as $g) {
            $html = $svc->html($g['reportes']);
            if ($envia && $g['user']->email) {
                Mail::send(new StandardMail(['to' => $g['user']->email, 'title' => "Reporte semanal de almacén $d a $h", 'body' => $html]));
                $this->info("Enviado a usuario #{$g['user']->id}");
            } else {
                $this->line("[vista previa] usuario #{$g['user']->id}: " . count($g['reportes']) . ' almacén(es)');
            }
        }

        return self::SUCCESS;
    }
}
