<?php

namespace Tests\Feature\GestionRed;

use App\Modules\Addons\GestionRed\Controllers\DiscrepanciasSnController;
use App\Modules\Addons\GestionRed\Services\DiscrepanciaSnService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3705: las 3 categorías del reporte de discrepancias SN y su CSV. Datos inventados, creados aquí
 * y deshechos por la transacción. Correr SOLO por nombre (base de pruebas).
 */
class DiscrepanciaSnServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = 9937050; // client_id inventados: BASE+n

    private function cliente(int $n, string $estado, ?string $modemSn): int
    {
        $id = self::BASE + $n;
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => "Prueba{$n}", 'father_last_name' => 'Inventado', 'mother_last_name' => 'Falso',
            'estado' => $estado,
        ]);
        if ($modemSn !== null) {
            DB::table('client_additional_information')->insert(['client_id' => $id, 'modem_sn' => $modemSn]);
        }

        return $id;
    }

    private function onu(int $clientId, string $sn, string $status = 'Online'): void
    {
        $olt = self::BASE;
        if (! DB::table('olts')->where('id', $olt)->exists()) {
            DB::table('olts')->insert(['id' => $olt, 'name' => 'OLT-PRUEBA-3705', 'last_synced_at' => now()]);
        }
        DB::table('olt_onus')->insert([
            'olt_id' => $olt, 'client_id' => $clientId, 'sn' => $sn, 'status' => $status, 'unique_external_id' => "ext-3705-{$clientId}",
        ]);
    }

    private function ids(array $filas): array
    {
        return array_values(array_filter(array_column($filas, 'client_id'), fn ($c) => $c >= self::BASE && $c < self::BASE + 100));
    }

    public function test_no_normaliza_solo_lista_los_sn_que_no_son_canonicos(): void
    {
        $malo = $this->cliente(1, 'Activo', 'ABC-123');
        $this->cliente(2, 'Activo', '48575443 AABBCCDD'); // 16 hex con espacio: normaliza
        $this->cliente(3, 'Activo', 'HWTCAABBCCDD');      // formato corto OLT: normaliza
        $this->cliente(4, 'Activo', null);                // sin SN: no cuenta

        $filas = (new DiscrepanciaSnService())->todas('no-normaliza');

        $this->assertSame([$malo], $this->ids($filas));
        $fila = collect($filas)->firstWhere('client_id', $malo);
        $this->assertSame('ABC-123', $fila['modem_sn']);
        $this->assertSame('ABC123', $fila['modem_sn_normalizado']);
        $this->assertSame('Prueba1 Inventado Falso', $fila['nombre']);
    }

    public function test_difiere_olt_compara_el_sn_manual_contra_el_de_la_onu(): void
    {
        $difiere = $this->cliente(10, 'Activo', '4857544311223344');
        $this->onu($difiere, '4857544399887766');
        $igual = $this->cliente(11, 'Activo', 'HWTC11223344');   // corto == canónico de la OLT
        $this->onu($igual, '4857544311223344');
        $manualMalo = $this->cliente(12, 'Activo', 'XYZ');        // no normaliza: es de la otra categoría
        $this->onu($manualMalo, '4857544311223355');
        $sinOnu = $this->cliente(13, 'Activo', '4857544300000001');

        $filas = (new DiscrepanciaSnService())->todas('difiere-olt');

        $this->assertSame([$difiere], $this->ids($filas));
        $fila = collect($filas)->firstWhere('client_id', $difiere);
        $this->assertSame('4857544311223344', $fila['modem_sn_normalizado']);
        $this->assertSame('4857544399887766', $fila['olt_sn_normalizado']);
    }

    public function test_sin_cliente_activo_lista_onus_de_clientes_no_activos_o_huerfanos(): void
    {
        $activo = $this->cliente(20, 'Activo', null);
        $this->onu($activo, '4857544300000020');
        $bloqueado = $this->cliente(21, 'Bloqueado', null);
        $this->onu($bloqueado, '4857544300000021', 'Offline');
        $huerfano = self::BASE + 22; // sin fila en client_main_information
        $this->onu($huerfano, '4857544300000022');

        $filas = (new DiscrepanciaSnService())->todas('sin-cliente-activo');

        $this->assertEqualsCanonicalizing([$bloqueado, $huerfano], $this->ids($filas));
        $this->assertNull(collect($filas)->firstWhere('client_id', $huerfano)['estado']);
        $this->assertSame('Bloqueado', collect($filas)->firstWhere('client_id', $bloqueado)['estado']);
        $this->assertSame('Offline', collect($filas)->firstWhere('client_id', $bloqueado)['onu_status']);
    }

    public function test_categoria_desconocida_lanza_excepcion_y_paginar_recorta(): void
    {
        try {
            (new DiscrepanciaSnService())->todas('otra');
            $this->fail('Debió lanzar excepción');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('otra', $e->getMessage());
        }

        $this->cliente(30, 'Activo', 'MAL-A');
        $this->cliente(31, 'Activo', 'MAL-B');
        $total = count((new DiscrepanciaSnService())->todas('no-normaliza'));
        $pag = (new DiscrepanciaSnService())->paginar('no-normaliza', 1, 1);
        $this->assertCount(1, $pag->items());
        $this->assertSame($total, $pag->total());
    }

    public function test_export_csv_trae_bom_encabezados_y_filas_y_404_si_la_categoria_no_existe(): void
    {
        $malo = $this->cliente(40, 'Activo', 'CSV-MALO');
        $controller = app(DiscrepanciasSnController::class);

        $resp = $controller->export('no-normaliza');
        ob_start();
        $resp->sendContent();
        $csv = ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('client_id,nombre,estado,modem_sn,modem_sn_normalizado', $csv);
        $this->assertStringContainsString("{$malo},\"Prueba40 Inventado Falso\",Activo,CSV-MALO,CSVMALO", $csv);
        $this->assertStringContainsString('text/csv', $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('discrepancias-sn-no-normaliza-', $resp->headers->get('Content-Disposition'));

        $this->assertSame(404, $controller->export('nada')->getStatusCode());
    }
}
