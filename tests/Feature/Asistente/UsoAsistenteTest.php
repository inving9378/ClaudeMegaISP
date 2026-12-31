<?php

namespace Tests\Feature\Asistente;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** `asistente:uso` cuenta por persona sin exponer texto de mensajes. Datos inventados por la prueba. */
class UsoAsistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(string $login): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => $login, 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function mensaje(int $conv, string $rol, $cuando = null): void
    {
        DB::table('asistente_mensajes')->insert([
            'conversacion_id' => $conv, 'rol' => $rol, 'contenido' => 'TEXTO-SECRETO',
            'created_at' => $cuando ?? now(), 'updated_at' => $cuando ?? now(),
        ]);
    }

    private function accion(int $uid, string $estado): void
    {
        DB::table('asistente_acciones')->insert([
            'user_id' => $uid, 'herramienta' => 'x', 'resumen' => 'r', 'estado' => $estado,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_cuenta_por_persona_y_no_muestra_texto(): void
    {
        $login = 'uso_' . Str::random(8);
        $uid = $this->usuario($login);
        $conv = DB::table('asistente_conversaciones')->insertGetId(['user_id' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        $this->mensaje($conv, 'user');
        $this->mensaje($conv, 'user');
        $this->mensaje($conv, 'assistant');
        $this->mensaje($conv, 'herramienta');
        $this->mensaje($conv, 'user', now()->subDays(90));
        $this->accion($uid, 'ejecutada');
        $this->accion($uid, 'cancelada');
        $this->accion($uid, 'cancelada');
        $this->accion($uid, 'pendiente');

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('asistente:uso', ['--dias' => 30]));
        $salida = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString($login, $salida);
        $this->assertStringNotContainsString('TEXTO-SECRETO', $salida);
        $this->assertMatchesRegularExpression('/\|\s*' . $uid . '\s*\|\s*' . $login . '\s*\|\s*2\s*\|\s*1\s*\|\s*1\s*\|\s*2\s*\|/', $salida);
    }
}
