<?php

namespace Tests\Feature\Scheduling;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3761: adjuntos de tarea (uploadFile / download / removeFile) con bytes inventados.
 * Storage::fake para subir y borrar; la descarga lee de storage/app real, así que usa un
 * archivo propio en una carpeta de prueba que se borra en tearDown. Todo en transacción.
 *
 * Hallazgos documentados (decisión #3761): el controlador NO filtra tipos de archivo (acepta
 * cualquiera) y streamVideo NO atiende cabecera Range y termina con exit(), por lo que el
 * camino de video no se ejecuta en proceso; se prueba el contrato real, no uno supuesto.
 */
class AdjuntosTareaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $carpetaReal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(['check_route_permission', \App\Http\Middleware\VerifyCsrfToken::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local');
        Storage::fake('public');
        $this->carpetaReal = storage_path('app/pruebas-3761-' . Str::random(6));
    }

    protected function tearDown(): void
    {
        if (isset($this->carpetaReal) && is_dir($this->carpetaReal)) {
            File::deleteDirectory($this->carpetaReal);
        }
        parent::tearDown();
    }

    private function usuario(string $rol): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => $rol, 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        Role::findOrCreate($rol, 'web');
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $user->fresh();
    }

    private function tarea(User $asignado): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Tarea sintética', 'tipo' => 'interna', 'status' => 'Open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $asignado->id]);
        return $id;
    }

    public function test_sube_pdf_y_texto_y_registra_archivo(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $r = $this->actingAs($duenio)->post("/scheduling/task/upload-file/$id", [
            'files' => [UploadedFile::fake()->createWithContent('acta.pdf', "%PDF-1.4\nbytes inventados")],
        ], ['Accept' => 'application/json']);

        $r->assertOk()->assertJsonPath('message', 'Files uploaded successfully');
        $fila = DB::table('files')->where('fileable_id', $id)->where('fileable_type', 'App\Models\Task')->first();
        $this->assertNotNull($fila);
        $this->assertSame('acta.pdf', $fila->name);
        $this->assertStringStartsWith('/storage/app/uploads/task/' . $id . '/document/', $fila->path);
        $this->assertTrue(Storage::disk('local')->exists(ltrim(str_replace('/storage/app/', '', $fila->path), '/')));
    }

    public function test_sin_archivos_es_400_y_tarea_inexistente_404(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $this->actingAs($duenio)->postJson("/scheduling/task/upload-file/$id")
            ->assertStatus(400)->assertJsonPath('error', 'No files uploaded');
        $this->actingAs($duenio)->postJson('/scheduling/task/upload-file/999999999')->assertStatus(404);
    }

    public function test_el_controlador_no_filtra_tipo_de_archivo_hoy(): void
    {
        // Caracterización: cualquier tipo se acepta (no hay lista blanca). Si se agrega, esta prueba debe cambiar.
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $this->actingAs($duenio)->post("/scheduling/task/upload-file/$id", [
            'files' => [UploadedFile::fake()->createWithContent('script.php', '<?php // inventado')],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(1, DB::table('files')->where('fileable_id', $id)->where('name', 'script.php')->count());
    }

    public function test_tecnico_ajeno_no_puede_subir_descargar_ni_borrar(): void
    {
        $duenio = $this->usuario('TECNICO');
        $id = $this->tarea($duenio);
        $intruso = $this->usuario('Vendedor');

        $this->actingAs($intruso)->post("/scheduling/task/upload-file/$id", [
            'files' => [UploadedFile::fake()->createWithContent('x.txt', 'inventado')],
        ], ['Accept' => 'application/json'])->assertStatus(404);
        $this->actingAs($intruso)->postJson("/scheduling/task/download-file/$id", ['id_file' => 1])->assertStatus(404);
        $this->actingAs($intruso)->postJson("/scheduling/task/remove-file/$id", ['id_file' => 1])->assertStatus(404);
        $this->assertSame(0, DB::table('files')->where('fileable_id', $id)->count());
    }

    public function test_dueno_descarga_su_archivo(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $relativa = basename($this->carpetaReal) . '/nota.txt';
        File::ensureDirectoryExists($this->carpetaReal);
        File::put($this->carpetaReal . '/nota.txt', 'contenido inventado 3761');

        $fileId = DB::table('files')->insertGetId([
            'name' => 'nota.txt', 'type' => 'text/plain', 'path' => '/storage/app/' . $relativa, 'size' => 24,
            'preview' => 0, 'fileable_id' => $id, 'fileable_type' => 'App\Models\Task',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->actingAs($duenio)->post("/scheduling/task/download-file/$id", ['id_file' => $fileId]);
        $r->assertOk();
        $this->assertStringContainsString('nota.txt', $r->headers->get('content-disposition'));
        $this->assertSame('contenido inventado 3761', file_get_contents($r->baseResponse->getFile()->getPathname()));
    }

    public function test_descarga_de_archivo_inexistente_devuelve_error_json(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $r = $this->actingAs($duenio)->postJson("/scheduling/task/download-file/$id", ['id_file' => 987654321]);
        $r->assertStatus(500)->assertJsonPath('error', 'Error en la descarga');
    }

    public function test_borra_archivo_de_disco_y_de_la_base(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $rel = "uploads/task/$id/document/borrar.txt";
        Storage::disk('local')->put($rel, 'inventado');
        $fileId = DB::table('files')->insertGetId([
            'name' => 'borrar.txt', 'type' => 'text/plain', 'path' => '/storage/app/' . $rel, 'size' => 9,
            'preview' => 0, 'fileable_id' => $id, 'fileable_type' => 'App\Models\Task',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($duenio)->postJson("/scheduling/task/remove-file/$id", ['id_file' => $fileId])
            ->assertOk()->assertJsonPath('message', 'File removed successfully');

        $this->assertFalse(DB::table('files')->where('id', $fileId)->exists());
        // #3975: la ruta de uploadFile ('/storage/app/uploads/...') se normaliza a la raíz del disco local.
        $this->assertFalse(Storage::disk('local')->exists($rel));
    }

    public function test_borra_archivo_de_video_del_disco_publico(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $rel = "uploads/task/$id/document/clip.mp4";
        Storage::disk('public')->put($rel, 'bytes de video inventados');
        $fileId = DB::table('files')->insertGetId([
            'name' => 'clip.mp4', 'type' => 'video/mp4', 'path' => '/storage/' . $rel, 'size' => 25,
            'preview' => 0, 'fileable_id' => $id, 'fileable_type' => 'App\\Models\\Task',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($duenio)->postJson("/scheduling/task/remove-file/$id", ['id_file' => $fileId])->assertOk();

        $this->assertFalse(DB::table('files')->where('id', $fileId)->exists());
        $this->assertFalse(Storage::disk('public')->exists($rel));
    }

    public function test_borrar_archivo_inexistente_es_404(): void
    {
        $duenio = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($duenio);

        $this->actingAs($duenio)->postJson("/scheduling/task/remove-file/$id", ['id_file' => 987654321])
            ->assertStatus(404)->assertJsonPath('error', 'File not found');
    }
}
