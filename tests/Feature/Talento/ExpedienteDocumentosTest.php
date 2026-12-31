<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoDocumentTemplate;
use App\Modules\Addons\Talento\Models\TalentoDocumentTemplateSignatureSlot;
use App\Modules\Addons\Talento\Models\TalentoEmployeeDocument;
use App\Modules\Addons\Talento\Models\TalentoEmployeeDocumentSignature;
use App\Modules\Addons\Talento\Models\TalentoPuestoDocumentTemplate;
use App\Modules\Addons\Talento\Services\EmployeeDocumentPackageService;
use App\Modules\Addons\Talento\Services\SignatureService;
use App\Modules\Addons\Talento\Services\TemplateRenderService;
use App\Modules\Addons\Talento\Services\TemplateVersionService;
use App\Services\Security\PasswordService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/** #3804: expediente de personal — render, versionado, firma por slot y comando de regeneración. Datos inventados. */
class ExpedienteDocumentosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $puesto;

    private function colaborador(): TalentoColaborador
    {
        $this->puesto = 'PuestoPrueba3804' . Str::random(5);
        $rol = Role::create(['name' => $this->puesto, 'guard_name' => 'web']);

        $uid = DB::table('users')->insertGetId([
            'name' => 'Persona', 'father_last_name' => 'Inventada3804', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'exp3804_' . Str::random(8), 'password' => PasswordService::make('Prueba-3804-segura'),
            'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($uid)->assignRole($rol);

        return TalentoColaborador::create(['user_id' => $uid, 'type' => 'interno', 'status' => 'active']);
    }

    private function plantilla(string $contenido, bool $conSlot = false): TalentoDocumentTemplate
    {
        $t = app(TemplateVersionService::class)->createTemplate(
            ['name' => 'Plantilla prueba 3804', 'category' => 'prueba', 'tipo' => 'firma', 'active' => true],
            $contenido
        );
        TalentoPuestoDocumentTemplate::create(['puesto' => $this->puesto, 'template_id' => $t->id, 'obligatorio' => true]);
        if ($conSlot) {
            TalentoDocumentTemplateSignatureSlot::create([
                'template_id' => $t->id, 'key' => 'empleado', 'label' => 'Empleado',
                'firmante_tipo' => 'colaborador', 'orden' => 1, 'requerido' => true,
            ]);
        }

        return $t;
    }

    public function test_render_escapa_variables_y_marca_faltantes(): void
    {
        $r = app(TemplateRenderService::class);
        $html = $r->renderContent('<p>{{a.b}} {{falta.x}}</p>', ['a' => ['b' => '<i>Ana</i>']]);

        $this->assertStringContainsString('&lt;i&gt;Ana&lt;/i&gt;', $html);
        $this->assertStringContainsString('data-campo="falta.x"', $html);
        $this->assertStringContainsString('____', $html);
        $this->assertStringNotContainsString('[FALTA:', $html);

        $admin = $r->renderContent('{{falta.x}}', [], true);
        $this->assertStringContainsString('[FALTA: falta.x]', $admin);
    }

    public function test_each_repite_filas_con_indice(): void
    {
        $html = app(TemplateRenderService::class)->renderContent(
            '{{#each l}}<li>{{index}}-{{item.n}}</li>{{/each}}',
            ['l' => [['n' => 'uno'], ['n' => 'dos']]]
        );

        $this->assertStringContainsString('<li>1-uno</li><li>2-dos</li>', $html);
    }

    public function test_plantillas_reales_del_modulo_renderizan_sin_error(): void
    {
        $dir = base_path('app/Modules/Addons/Talento/resources/document-templates-personal');
        $archivos = glob($dir . '/*.html');
        $this->assertNotEmpty($archivos);

        $r = app(TemplateRenderService::class);
        foreach ($archivos as $archivo) {
            $doc = $r->renderDocument(file_get_contents($archivo), ['empleado' => ['nombre' => 'Persona Inventada']], 'Prueba');
            $this->assertStringContainsString('<div class="documento-contenido">', $doc, basename($archivo));
        }
    }

    public function test_paquete_genera_documento_pendiente_y_regenerar_es_upsert(): void
    {
        $c = $this->colaborador();
        $this->plantilla('<p>Hola {{empleado.no_existe}}</p>');
        $svc = app(EmployeeDocumentPackageService::class);

        $docs = $svc->generateForColaborador($c);
        $this->assertCount(1, $docs);
        $this->assertSame('pendiente', $docs[0]->status);
        $this->assertStringContainsString('data-campo="empleado.no_existe"', $docs[0]->rendered_html);

        $svc->generateForColaborador($c);
        $this->assertSame(1, TalentoEmployeeDocument::where('colaborador_id', $c->id)->count());
    }

    public function test_documento_sin_faltantes_queda_completo(): void
    {
        $c = $this->colaborador();
        $this->plantilla('<p>Texto fijo sin variables</p>');

        $docs = app(EmployeeDocumentPackageService::class)->generateForColaborador($c);

        $this->assertSame('completo', $docs[0]->status);
    }

    public function test_editar_plantilla_crea_version_nueva_y_el_documento_conserva_la_suya(): void
    {
        $c = $this->colaborador();
        $t = $this->plantilla('<p>v1</p>');
        $doc = app(EmployeeDocumentPackageService::class)->generateForColaborador($c)[0];
        $v1 = $t->current_version_id;

        $v2 = app(TemplateVersionService::class)->createVersion($t->fresh(), '<p>v2</p>', null, 'cambio', 'menor');

        $this->assertSame(2, (int) $v2->version_number);
        $this->assertSame($v2->id, $t->fresh()->current_version_id);
        $this->assertSame(2, $t->versions()->count());
        $this->assertSame($v1, $doc->fresh()->template_version_id);
        $this->assertStringContainsString('v1', $t->versions()->where('id', $v1)->first()->content);
    }

    public function test_firma_requerida_pendiente_y_se_completa_al_firmar(): void
    {
        Storage::fake('local');
        $c = $this->colaborador();
        $this->plantilla('<p>Acuerdo</p>{{firma.empleado}}', true);
        $svc = app(EmployeeDocumentPackageService::class);

        $doc = $svc->generateForColaborador($c)[0];
        $this->assertSame('pendiente', $doc->status);
        $this->assertStringContainsString('firma-pendiente', $doc->rendered_html);

        $png = base64_encode('png-falso-3804');
        $path = 'talento/firmas-prueba/3804.png';
        Storage::disk('local')->put($path, base64_decode($png));
        TalentoEmployeeDocumentSignature::create([
            'employee_document_id' => $doc->id, 'slot_key' => 'empleado',
            'signature_path' => $path, 'signed_at' => now(),
        ]);

        $doc = $svc->regenerateOne($doc);
        $this->assertSame('completo', $doc->status);
        $this->assertStringContainsString('class="firma-imagen"', $doc->rendered_html);
        $this->assertStringContainsString('data:', $doc->rendered_html);

        // regenerar el paquete no borra la firma ya registrada
        $svc->generateForColaborador($c);
        $this->assertSame(1, TalentoEmployeeDocumentSignature::where('employee_document_id', $doc->id)->count());
        $this->assertSame('completo', $doc->fresh()->status);
    }

    public function test_signature_service_sin_firmas_devuelve_lista_vacia(): void
    {
        Storage::fake('local');
        $svc = app(SignatureService::class);
        $ot = DB::table('talento_work_orders')->max('id') ?? 0;
        $this->assertSame([], $svc->signerTypesFor('work_order', $ot + 900000));
    }

    public function test_comando_regenerar_documentos(): void
    {
        $c = $this->colaborador();
        $this->plantilla('<p>{{empleado.no_existe}}</p>');

        $this->artisan('talento:regenerar-documentos', ['colaborador_id' => $c->id])
            ->expectsOutputToContain('1 documento(s) regenerado(s)')
            ->assertExitCode(0);

        $this->assertSame(1, TalentoEmployeeDocument::where('colaborador_id', $c->id)->count());
    }
}
