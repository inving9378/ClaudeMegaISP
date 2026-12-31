<?php

namespace Tests\Feature\Scheduling;

use App\Models\Task;
use App\Models\User;
use App\Notifications\StandardNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Avisos de tareas de Scheduling (#3762): crear la tarea avisa a sus asignados (y solo a ellos),
 * abrir el aviso lo marca leído y «unread-notification» marca leído el aviso de esa tarea.
 * Datos sintéticos, todo dentro de una transacción que se revierte.
 */
class NotificacionesTareaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(); // sin capas: la ruta real redirige antes por middleware ajeno al aviso
        config(['queue.default' => 'sync']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Aviso', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::find($id);
    }

    private function tareaCon(array $asignados): Task
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Tarea sintética', 'tipo' => 'interna', 'status' => 'Open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($asignados as $u) {
            DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $u->id]);
        }
        return Task::find($id);
    }

    public function test_send_notifications_avisa_solo_a_los_asignados(): void
    {
        Notification::fake();
        $a = $this->usuario();
        $b = $this->usuario();
        $ajeno = $this->usuario();
        $tarea = $this->tareaCon([$a, $b]);

        $this->actingAs($a);
        $tarea->sendNotifications();

        Notification::assertSentTo($a, StandardNotification::class);
        Notification::assertSentTo($b, StandardNotification::class);
        Notification::assertNotSentTo($ajeno, StandardNotification::class);
        Notification::assertSentToTimes($a, StandardNotification::class, 1);
        Notification::assertSentToTimes($b, StandardNotification::class, 1);
    }

    public function test_aviso_real_queda_en_base_solo_para_asignados(): void
    {
        $a = $this->usuario();
        $ajeno = $this->usuario();
        $tarea = $this->tareaCon([$a]);

        $this->actingAs($a);
        $tarea->sendNotifications();

        $this->assertSame(1, $a->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $ajeno->fresh()->notifications()->count());
        $this->assertSame(1, DB::table('task_notifications')->where('task_id', $tarea->id)->count());
    }

    public function test_read_notification_marca_leida_y_redirige(): void
    {
        $a = $this->usuario();
        $tarea = $this->tareaCon([$a]);
        $this->actingAs($a);
        $tarea->sendNotifications();
        $aviso = $a->fresh()->unreadNotifications()->first();
        $this->assertNotNull($aviso);

        $resp = $this->get('/scheduling/task/read-notification/' . $aviso->id);

        $this->assertNotNull($aviso->fresh()->read_at);
        $this->assertTrue($resp->isRedirection() || $resp->isOk(), 'status ' . $resp->getStatusCode());
    }

    public function test_read_notification_de_otro_usuario_no_la_marca(): void
    {
        $a = $this->usuario();
        $ajeno = $this->usuario();
        $tarea = $this->tareaCon([$a]);
        $this->actingAs($a);
        $tarea->sendNotifications();
        $aviso = $a->fresh()->unreadNotifications()->first();

        $this->actingAs($ajeno);
        $resp = $this->get('/scheduling/task/read-notification/' . $aviso->id);

        $this->assertNull($aviso->fresh()->read_at);
        $this->assertTrue($resp->isRedirection());
    }

    /** Marca leído solo el aviso de esa tarea, con la forma actual (`attributes.task_id`) y la antigua (`data[0].task_id`). */
    public function test_unread_notification_marca_leido_el_aviso_de_esa_tarea(): void
    {
        $a = $this->usuario();
        $tarea = $this->tareaCon([$a]);
        $otra = $this->tareaCon([$a]);
        $vieja = $this->tareaCon([$a]);
        foreach ([[$tarea, ['attributes' => ['task_id' => $tarea->id]]], [$otra, ['attributes' => ['task_id' => $otra->id]]]] as [$t, $d]) {
            $a->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\StandardNotification', 'data' => $d,
            ]);
        }
        $a->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\StandardNotification',
            'data' => [['task_id' => $vieja->id]],
        ]);
        $this->actingAs($a);
        $this->assertSame(3, $a->fresh()->unreadNotifications()->count());

        $this->post('/scheduling/task/unread-notification/' . $tarea->id);
        $this->assertSame(2, $a->fresh()->unreadNotifications()->count());

        $this->post('/scheduling/task/unread-notification/' . $vieja->id);
        $this->assertSame(1, $a->fresh()->unreadNotifications()->count());
        $restante = $a->fresh()->unreadNotifications()->first();
        $this->assertSame($otra->id, $restante->data['attributes']['task_id']);
    }
}
