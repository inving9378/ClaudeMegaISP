<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\TrasladoCarpetasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\CreatesApplication;

/**
 * 4-dic-2026: talento:carpetas-exportar / talento:carpetas-importar. En la misma base: se exporta, se borra lo
 * exportado (como si fuera otro servidor) y se importa; las filas vuelven con ids nuevos y bien enlazadas. Datos
 * sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class TrasladoCarpetasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TrasladoCarpetasService $traslado;

    private string $zip;

    private array $u = [];

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        Storage::fake('local');
        $this->traslado = app(TrasladoCarpetasService::class);
        $this->zip = tempnam(sys_get_temp_dir(), 'traslado') . '.zip';
        $this->sembrar();
    }

    protected function tearDown(): void
    {
        @unlink($this->zip);
        parent::tearDown();
    }

    private function usuario(string $nombre): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_tras_' . Str::lower(Str::random(8)), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->u[$nombre] = ['id' => $id, 'col' => DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa', 'created_at' => now(), 'updated_at' => now(),
        ])];

        return $id;
    }

    /** Una carpeta del jefe con 2 pines (uno con foto), su ruta y 2 órdenes con todo lo que cuelga de ellas. */
    private function sembrar(): void
    {
        $jefe = $this->usuario('Jefe');
        $tec = $this->usuario('Tecnico');
        $sufijo = Str::random(6);
        $cat = DB::table('talento_hallazgo_categorias')->insertGetId(['nombre' => "Corte {$sufijo}", 'grupo' => "Grupo {$sufijo}", 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
        $tipo = DB::table('talento_work_order_types')->insertGetId(['name' => "Tipo {$sufijo}", 'category' => 'campo', 'created_at' => now(), 'updated_at' => now()]);
        $plantilla = DB::table('talento_work_order_templates')->insertGetId(['type_id' => $tipo, 'name' => "Plantilla {$sufijo}", 'title' => 'T', 'fields' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $evid = DB::table('talento_evidence_types')->insertGetId(['name' => "Foto {$sufijo}", 'created_at' => now(), 'updated_at' => now()]);
        $invTipo = DB::table('inventory_item_types')->insertGetId(['name' => "Material {$sufijo}", 'created_by' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
        $inv = DB::table('inventory_items')->insertGetId(['name' => "Cincho {$sufijo}", 'created_by' => $jefe, 'inventory_item_type_id' => $invTipo, 'created_at' => now(), 'updated_at' => now()]);

        $creada = now()->subDays(3)->startOfSecond();
        $carpeta = DB::table('talento_recorridos')->insertGetId([
            'colaborador_id' => $this->u['Jefe']['col'], 'titulo' => "OT sintéticas {$sufijo}", 'iniciado_por' => 'colaborador',
            'modo' => 'a_pie', 'fuente' => 'app', 'estado' => 'borrador', 'created_by' => $jefe, 'updated_by' => $jefe,
            'created_at' => $creada, 'updated_at' => $creada,
        ]);
        DB::table('talento_recorrido_puntos')->insert([
            ['recorrido_id' => $carpeta, 'lat' => 19.73, 'lng' => -99.09, 't' => $creada->timestamp],
            ['recorrido_id' => $carpeta, 'lat' => 19.74, 'lng' => -99.08, 't' => $creada->timestamp + 60],
        ]);
        $tarea = fn (string $titulo) => DB::table('tasks')->insertGetId([
            'title' => $titulo, 'status' => 'ToDo', 'tipo' => 'campo', 'talento_type_id' => $tipo, 'priority' => 'Alta',
            'start_date' => now()->toDateString(), 'geo_data' => '19.73,-99.09', 'created_by' => $jefe, 'updated_by' => $jefe,
            'created_at' => $creada, 'updated_at' => $creada,
        ]);
        $t1 = $tarea('Orden del pin');
        $t2 = $tarea('Orden de la ruta');
        DB::table('talento_recorridos')->where('id', $carpeta)->update(['ruta_tarea_id' => $t2]);
        foreach ([$t1, $t2] as $t) {
            DB::table('task_user')->insert(['task_id' => $t, 'user_id' => $tec, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('talento_order_participants')->insert(['origen' => 'task', 'orden_id' => $t, 'user_id' => $tec, 'asignado_por' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('task_notifications')->insert(['title' => 'Nueva tarea asignada', 'base_url' => '/talento/aviso/', 'task_id' => $t, 'created_id' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
        }
        $pin = fn (string $estado) => DB::table('talento_hallazgos')->insertGetId([
            'recorrido_id' => $carpeta, 'categoria_id' => $cat, 'descripcion' => "Pin {$estado}", 'lat' => 19.73, 'lng' => -99.09,
            'estado' => $estado, 'orden' => 1, 'created_by' => $jefe, 'updated_by' => $jefe, 'created_at' => $creada, 'updated_at' => $creada,
        ]);
        $p1 = $pin('convertido');
        $p2 = $pin('pendiente');
        DB::table('talento_hallazgo_ordenes')->insert(['hallazgo_id' => $p1, 'tarea_id' => $t1, 'created_by' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('local')->put("talento/recorridos/{$carpeta}/fotos/pin.jpg", 'foto-del-pin');
        DB::table('talento_hallazgo_fotos')->insert(['hallazgo_id' => $p2, 'ruta' => "talento/recorridos/{$carpeta}/fotos/pin.jpg", 'created_by' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('talento_carpeta_rutas')->insert(['recorrido_id' => $carpeta, 'numero' => 1, 'puntos' => '[[19.73,-99.09],[19.74,-99.08]]', 'metros' => 120, 'tarea_id' => $t2, 'created_by' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('talento_work_order_checklist_items')->insert(['tarea_id' => $t1, 'label' => 'Cinchos', 'cantidad' => 10, 'inventory_item_id' => $inv, 'checked_by' => $tec, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('talento_work_order_data')->insert(['tarea_id' => $t1, 'template_id' => $plantilla, 'schema_snapshot' => '[]', 'values' => '{"caja":"N1"}', 'created_by' => $jefe, 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('local')->put("talento/media/t_{$t1}/evidencia.jpg", 'foto-de-evidencia');
        $media = DB::table('talento_work_order_media')->insertGetId(['tarea_id' => $t1, 'evidence_type_id' => $evid, 'type' => 'completion', 'file_path' => "talento/media/t_{$t1}/evidencia.jpg", 'created_by' => $tec, 'created_at' => now()]);
        DB::table('talento_orden_tiempos')->insert(['tarea_id' => $t1, 'user_id' => $tec, 'inicio_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $alerta = DB::table('talento_evidencia_alertas')->insertGetId(['origen' => 'task', 'orden_id' => $t1, 'media_id' => $media, 'regla' => 'origen_galeria', 'semaforo' => 'amarillo', 'mensaje' => 'De galería', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('talento_order_events')->insert(['origen' => 'task', 'orden_id' => $t1, 'evento' => 'evidencia_alerta', 'actor_id' => $tec, 'datos' => json_encode(['regla' => 'origen_galeria', 'alerta_id' => $alerta]), 'created_at' => now()]);

        $this->ids = compact('carpeta', 't1', 't2', 'p1', 'p2', 'cat', 'inv', 'tec', 'jefe') + ['cat_nombre' => "Corte {$sufijo}"];
    }

    /** Borra lo exportado, como si el .zip llegara a otro servidor. */
    private function borrarOrigen(): void
    {
        ['carpeta' => $c, 't1' => $t1, 't2' => $t2] = $this->ids;
        $tareas = [$t1, $t2];
        $pines = DB::table('talento_hallazgos')->where('recorrido_id', $c)->pluck('id');
        DB::table('talento_order_events')->whereIn('orden_id', $tareas)->delete();
        DB::table('talento_evidencia_alertas')->whereIn('orden_id', $tareas)->delete();
        foreach (['talento_orden_tiempos', 'talento_work_order_media', 'talento_work_order_data', 'talento_work_order_checklist_items'] as $t) {
            DB::table($t)->whereIn('tarea_id', $tareas)->delete();
        }
        DB::table('talento_carpeta_rutas')->where('recorrido_id', $c)->delete();
        DB::table('talento_hallazgo_ordenes')->whereIn('hallazgo_id', $pines)->delete();
        DB::table('talento_hallazgo_fotos')->whereIn('hallazgo_id', $pines)->delete();
        DB::table('talento_hallazgos')->where('recorrido_id', $c)->delete();
        DB::table('task_notifications')->whereIn('task_id', $tareas)->delete();
        DB::table('talento_order_participants')->whereIn('orden_id', $tareas)->delete();
        DB::table('task_user')->whereIn('task_id', $tareas)->delete();
        DB::table('talento_recorrido_puntos')->where('recorrido_id', $c)->delete();
        DB::table('talento_recorridos')->where('id', $c)->delete();
        DB::table('tasks')->whereIn('id', $tareas)->delete();
        Storage::disk('local')->deleteDirectory('talento');
    }

    private function loginDe(string $quien): string
    {
        return DB::table('users')->where('id', $this->u[$quien]['id'])->value('login_user');
    }

    public function test_exporta_borra_e_importa_con_ids_nuevos_y_todo_enlazado(): void
    {
        $r = $this->traslado->exportar($this->loginDe('Jefe'), [$this->ids['carpeta']], $this->zip);
        $this->assertSame(1, $r['resumen']['talento_recorridos']);
        $this->assertSame(2, $r['resumen']['tasks']);
        $this->assertSame(2, $r['resumen']['archivos']);

        // En el mismo servidor: ya están, no se importa nada; el ensayo sí simula.
        try {
            $this->traslado->importar($this->zip, true);
            $this->fail('Debió detenerse: las carpetas ya están');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ya están en este servidor', $e->getMessage());
        }
        $ensayo = $this->traslado->importar($this->zip, false, true);
        $this->assertSame(2, $ensayo['resumen']['tasks']);
        $this->assertSame(1, DB::table('talento_recorridos')->where('titulo', 'like', 'OT sintéticas%')->where('colaborador_id', $this->u['Jefe']['col'])->count(), 'El ensayo no deja nada');

        $this->borrarOrigen();
        $antes = DB::table('tasks')->count();

        // Simulación: dice qué haría y quién recibe el aviso, sin escribir.
        $sim = $this->traslado->importar($this->zip);
        $this->assertFalse($sim['aplicado']);
        $this->assertSame($antes, DB::table('tasks')->count());
        $this->assertFalse(Storage::disk('local')->exists('talento'), 'Sin archivos en la simulación');
        $tec = collect($sim['personas'])->firstWhere('login', $this->loginDe('Tecnico'));
        $this->assertSame(2, $tec['asignadas']);

        $r = $this->traslado->importar($this->zip, true);
        $this->assertTrue($r['aplicado']);
        $c = DB::table('talento_recorridos')->where('id', $r['carpetas'][0]['id_nuevo'])->first();
        $this->assertNotSame($this->ids['carpeta'], $c->id);
        $this->assertSame($this->u['Jefe']['col'], (int) $c->colaborador_id);
        $this->assertSame(2, DB::table('talento_recorrido_puntos')->where('recorrido_id', $c->id)->count());

        $t1 = DB::table('tasks')->where('title', 'Orden del pin')->where('id', '!=', $this->ids['t1'])->latest('id')->first();
        $t2 = DB::table('tasks')->where('title', 'Orden de la ruta')->where('id', '!=', $this->ids['t2'])->latest('id')->first();
        $this->assertSame($t2->id, (int) $c->ruta_tarea_id, 'La orden de la ruta, ya con su id nuevo');
        $this->assertSame($t2->id, (int) DB::table('talento_carpeta_rutas')->where('recorrido_id', $c->id)->value('tarea_id'));
        $this->assertSame([$this->ids['tec']], DB::table('task_user')->where('task_id', $t1->id)->pluck('user_id')->map(fn ($x) => (int) $x)->all());
        $this->assertSame(1, DB::table('task_notifications')->where('task_id', $t1->id)->count());

        $pin = DB::table('talento_hallazgos')->where('recorrido_id', $c->id)->where('estado', 'convertido')->first();
        $this->assertSame($this->ids['cat'], (int) $pin->categoria_id);
        $this->assertSame($t1->id, (int) DB::table('talento_hallazgo_ordenes')->where('hallazgo_id', $pin->id)->value('tarea_id'));
        $foto = DB::table('talento_hallazgo_fotos')->whereIn('hallazgo_id', DB::table('talento_hallazgos')->where('recorrido_id', $c->id)->pluck('id'))->first();
        $this->assertSame("talento/recorridos/{$c->id}/fotos/pin.jpg", $foto->ruta);
        $this->assertSame('foto-del-pin', Storage::disk('local')->get($foto->ruta));

        $media = DB::table('talento_work_order_media')->where('tarea_id', $t1->id)->first();
        $this->assertSame("talento/media/t_{$t1->id}/evidencia.jpg", $media->file_path);
        $this->assertSame('foto-de-evidencia', Storage::disk('local')->get($media->file_path));
        $alerta = DB::table('talento_evidencia_alertas')->where('orden_id', $t1->id)->first();
        $this->assertSame($media->id, (int) $alerta->media_id);
        $this->assertSame($alerta->id, json_decode(DB::table('talento_order_events')->where('orden_id', $t1->id)->value('datos'), true)['alerta_id']);
        $this->assertSame($this->ids['inv'], (int) DB::table('talento_work_order_checklist_items')->where('tarea_id', $t1->id)->value('inventory_item_id'));
        $this->assertSame(1, DB::table('talento_work_order_data')->where('tarea_id', $t1->id)->count());
        $this->assertSame(1, DB::table('talento_orden_tiempos')->where('tarea_id', $t1->id)->count());

        // Otra vez: ya están.
        $this->expectExceptionMessage('ya están en este servidor');
        $this->traslado->importar($this->zip, true);
    }

    public function test_si_falta_una_persona_o_un_catalogo_obligatorio_no_escribe_nada(): void
    {
        $this->traslado->exportar($this->loginDe('Jefe'), [], $this->zip);
        $this->borrarOrigen();
        $antes = DB::table('tasks')->count();

        $login = $this->loginDe('Tecnico');
        DB::table('users')->where('id', $this->u['Tecnico']['id'])->update(['login_user' => $login . '_otro']);
        try {
            $this->traslado->importar($this->zip, true);
            $this->fail('Debió detenerse: falta el técnico');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("«{$login}»", $e->getMessage());
        }
        DB::table('users')->where('id', $this->u['Tecnico']['id'])->update(['login_user' => $login]);

        DB::table('talento_hallazgo_categorias')->where('id', $this->ids['cat'])->update(['nombre' => 'Otra cosa ' . Str::random(6)]);
        try {
            $this->traslado->importar($this->zip, true);
            $this->fail('Debió detenerse: falta la categoría del pin');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('categoria_pin', $e->getMessage());
        }
        $this->assertSame($antes, DB::table('tasks')->count());
        $this->assertFalse(Storage::disk('local')->exists('talento'));

        // El material que no existe aquí no detiene: se deja vacío y se avisa.
        DB::table('talento_hallazgo_categorias')->where('id', $this->ids['cat'])->update(['nombre' => $this->ids['cat_nombre']]);
        DB::table('inventory_items')->where('id', $this->ids['inv'])->update(['name' => 'Otro material']);
        $r = $this->traslado->importar($this->zip, true);
        $this->assertNotEmpty(collect($r['avisos'])->filter(fn ($a) => str_contains($a, 'inventario')));
        $t1 = DB::table('tasks')->where('title', 'Orden del pin')->latest('id')->value('id');
        $this->assertNull(DB::table('talento_work_order_checklist_items')->where('tarea_id', $t1)->value('inventory_item_id'));
    }

    public function test_no_exporta_un_id_que_no_se_puede_traducir(): void
    {
        DB::table('tasks')->where('id', $this->ids['t1'])->update(['caja_id' => 999999]);

        $this->expectExceptionMessage('tasks.caja_id');
        $this->traslado->exportar($this->loginDe('Jefe'), [], $this->zip);
    }
}
