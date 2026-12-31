<?php

namespace Tests\Feature\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Console\DestrabarCommand;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #4300 — el destrabe recorre todos los pendientes con cursor rotativo (siempre en seco). */
class DestrabeCursorRotativoTest extends TestCase
{
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        for ($i = 1; $i <= 5; $i++) {
            $this->ids[] = RoadmapItem::create([
                'title' => "Item de prueba cursor {$i}",
                'status' => 'pending',
                'estado_aprobacion' => 'pendiente_revision',
            ])->id;
        }
    }

    private function revisados(array $extra = []): int
    {
        $this->artisan('circuito:destrabar-bandeja', ['--limit' => 2] + $extra)->run();

        return (int) DB::table('settings')->where('key', DestrabarCommand::CURSOR_KEY)->value('value');
    }

    public function test_corridas_consecutivas_avanzan_y_la_tercera_da_la_vuelta(): void
    {
        [$a, $b, $c, $d, $e] = $this->ids;

        $this->assertSame($b, $this->revisados());   // revisó a, b
        $this->assertSame($d, $this->revisados());   // revisó c, d
        $this->assertSame($a, $this->revisados());   // revisó e + vuelta: a
    }

    public function test_desde_inicio_ignora_el_cursor(): void
    {
        DB::table('settings')->updateOrInsert(['key' => DestrabarCommand::CURSOR_KEY], ['value' => (string) $this->ids[3]]);

        $this->assertSame($this->ids[3], $this->revisados(['--desde-inicio' => true]));
    }
}
