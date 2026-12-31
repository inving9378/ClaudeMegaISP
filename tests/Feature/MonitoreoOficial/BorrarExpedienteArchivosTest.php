<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCaseDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesApplication;

/** Al borrar un expediente se borran del disco sus archivos y su carpeta, y solo los suyos. Datos sintéticos. */
class BorrarExpedienteArchivosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function expedienteConArchivo(string $nombre): array
    {
        $case = MonitoringCase::create(['name' => $nombre, 'authority' => 'Autoridad sintética']);
        $path = "monitoreo-oficial/expedientes/{$case->id}/doc.pdf";
        Storage::disk('local')->put($path, 'contenido sintetico');
        $doc = MonitoringCaseDocument::create([
            'case_id' => $case->id, 'original_filename' => 'doc.pdf', 'stored_path' => $path,
            'file_hash' => hash('sha256', $nombre), 'file_size' => 19, 'mime_type' => 'application/pdf',
        ]);

        return [$case, $doc, $path];
    }

    public function test_borrar_expediente_borra_sus_archivos_y_no_los_de_otro(): void
    {
        Storage::fake('local');
        [$a, , $pathA] = $this->expedienteConArchivo('Expediente A');
        [, , $pathB] = $this->expedienteConArchivo('Expediente B');

        $a->delete();

        Storage::disk('local')->assertMissing($pathA);
        $this->assertFalse(Storage::disk('local')->exists("monitoreo-oficial/expedientes/{$a->id}"));
        Storage::disk('local')->assertExists($pathB);
    }
}
