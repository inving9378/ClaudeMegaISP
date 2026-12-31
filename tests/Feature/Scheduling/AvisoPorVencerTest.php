<?php

namespace Tests\Feature\Scheduling;

use App\Models\User;
use App\Notifications\StandardNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** Aviso de tareas por vencer (#3775). Datos sintéticos dentro de una transacción. */
class AvisoPorVencerTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Aviso', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::find($id);
    }

    private function tarea(User $u, string $status, $fin, int $archived = 0): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Tarea sintética', 'tipo' => 'interna', 'status' => $status, 'archived' => $archived,
            'end_time' => $fin->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $u->id]);
        return $id;
    }

    public function test_avisa_una_sola_vez_y_no_a_archivadas_ni_hechas_ni_lejanas(): void
    {
        Notification::fake();
        $u = $this->usuario();
        $ok = $this->tarea($u, 'InProgress', now()->addHours(5));
        $this->tarea($u, 'Done', now()->addHours(5));
        $this->tarea($u, 'ToDo', now()->addHours(5), 1);
        $this->tarea($u, 'ToDo', now()->addHours(48));
        $this->tarea($u, 'ToDo', now()->subHours(2));

        $this->artisan('scheduling:avisar-por-vencer')->assertExitCode(0);
        Notification::assertSentToTimes($u, StandardNotification::class, 1);
        $this->assertSame(1, DB::table('task_notifications')->where('task_id', $ok)->count());

        $this->artisan('scheduling:avisar-por-vencer')->assertExitCode(0);
        Notification::assertSentToTimes($u, StandardNotification::class, 1);
        $this->assertSame(1, DB::table('task_notifications')->where('title', 'Tarea por vencer')->whereIn('task_id', DB::table('tasks')->where('title', 'Tarea sintética')->pluck('id'))->count());
    }

    public function test_interruptor_apagado_por_default(): void
    {
        $this->assertFalse((bool) config('scheduling.aviso_por_vencer'));
    }
}
