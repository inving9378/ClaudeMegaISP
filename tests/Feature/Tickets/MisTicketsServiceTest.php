<?php

namespace Tests\Feature\Tickets;

use App\Modules\Addons\Tickets\Services\MisTicketsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3837: «Mis tickets» (MisTicketsService): asignados y creados por el usuario, sin reciclados ni los
 * del portal de clientes, con filtro de estado y fecha. Solo pruebas, datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class MisTicketsServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const YO = 987001;
    private const OTRO = 987002;

    private function ticket(string $topic, array $extra = []): int
    {
        return DB::table('tickets')->insertGetId(array_merge([
            'topic' => $topic, 'estado' => 'Nuevo', 'priority' => 3, 'phone' => '5550000000',
            'created_at' => '2026-03-10 09:30:00', 'updated_at' => now(),
        ], $extra));
    }

    private function titulos(array $r): array
    {
        return collect($r['data'])->pluck('titulo')->sort()->values()->all();
    }

    private function listar(array $filtros = [], int $perPage = 50, int $page = 1, int $user = self::YO): array
    {
        return app(MisTicketsService::class)->listar($user, $filtros, $perPage, $page);
    }

    public function test_incluye_asignados_y_creados_y_excluye_ajenos(): void
    {
        $this->ticket('T-asignado', ['assigned_to' => self::YO]);
        $this->ticket('T-creado', ['reporter_id' => self::YO]);
        $this->ticket('T-creado-tipo-null', ['reporter_id' => self::YO, 'reporter_type' => null]);
        $this->ticket('T-ajeno', ['assigned_to' => self::OTRO, 'reporter_id' => self::OTRO]);

        $r = $this->listar();

        $this->assertSame(['T-asignado', 'T-creado', 'T-creado-tipo-null'], $this->titulos($r));
        $this->assertSame(3, $r['total']);
        $filas = collect($r['data'])->keyBy('titulo');
        $this->assertTrue($filas['T-asignado']['asignado']);
        $this->assertFalse($filas['T-creado']['asignado']);
    }

    public function test_excluye_reciclados_y_los_del_portal_de_clientes(): void
    {
        $this->ticket('T-ok', ['assigned_to' => self::YO]);
        $this->ticket('T-reciclado', ['assigned_to' => self::YO, 'estado' => 'Reciclado']);
        $this->ticket('T-portal', ['reporter_id' => self::YO, 'reporter_type' => 'portal_client']);
        // Si además está asignado al usuario, sí cuenta como suyo.
        $this->ticket('T-portal-asignado', ['reporter_id' => self::YO, 'reporter_type' => 'portal_client', 'assigned_to' => self::YO]);

        $this->assertSame(['T-ok', 'T-portal-asignado'], $this->titulos($this->listar()));
    }

    public function test_filtra_por_estado(): void
    {
        $this->ticket('T-nuevo', ['assigned_to' => self::YO]);
        $this->ticket('T-cerrado', ['assigned_to' => self::YO, 'estado' => 'Cerrado']);

        $this->assertSame(['T-cerrado'], $this->titulos($this->listar(['estado' => 'Cerrado'])));
        $this->assertCount(2, $this->listar()['data']);
    }

    public function test_filtra_por_rango_de_fechas_inclusivo(): void
    {
        $this->ticket('T-feb', ['assigned_to' => self::YO, 'created_at' => '2026-02-28 23:59:00']);
        $this->ticket('T-mar-1', ['assigned_to' => self::YO, 'created_at' => '2026-03-01 00:00:00']);
        $this->ticket('T-mar-15', ['assigned_to' => self::YO, 'created_at' => '2026-03-15 23:59:59']);
        $this->ticket('T-abr', ['assigned_to' => self::YO, 'created_at' => '2026-04-01 00:00:00']);

        $this->assertSame(['T-mar-1', 'T-mar-15'], $this->titulos($this->listar(['desde' => '2026-03-01', 'hasta' => '2026-03-15'])));
        $this->assertSame(['T-abr'], $this->titulos($this->listar(['desde' => '2026-04-01'])));
        $this->assertSame(['T-feb'], $this->titulos($this->listar(['hasta' => '2026-02-28'])));
    }

    public function test_orden_descendente_paginacion_y_forma_de_fila(): void
    {
        $viejo = $this->ticket('T-viejo', ['assigned_to' => self::YO, 'created_at' => '2026-01-05 08:15:00', 'priority' => 2]);
        $this->ticket('T-nuevo', ['assigned_to' => self::YO, 'created_at' => '2026-01-06 10:00:00']);

        $p1 = $this->listar([], 1, 1);
        $p2 = $this->listar([], 1, 2);

        $this->assertSame(2, $p1['total']);
        $this->assertSame(2, $p1['last_page']);
        $this->assertSame('T-nuevo', $p1['data'][0]['titulo']);
        $this->assertSame(2, $p2['current_page']);
        $fila = $p2['data'][0];
        $this->assertSame($viejo, $fila['id']);
        $this->assertSame('2026-01-05', $fila['fecha']);
        $this->assertSame('08:15', $fila['hora']);
        $this->assertSame(2, $fila['prioridad']);
        $this->assertNull($fila['tipo']);
    }

    public function test_sin_tickets_devuelve_vacio(): void
    {
        $r = $this->listar([], 10, 1, 987999);
        $this->assertSame(0, $r['total']);
        $this->assertCount(0, $r['data']);
    }
}
