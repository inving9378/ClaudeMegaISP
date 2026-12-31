<?php

namespace Tests\Feature\CRM;

use App\Models\Client;
use App\Models\ClientMainInformation;
use App\Modules\Core\CRM\Models\Crm;
use App\Modules\Core\CRM\Models\CrmMainInformation;
use App\Rules\ValidateSameNameInCrmOrClientTable;
use App\Rules\ValidateUniqueEmailForClientAndCrm;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\CreatesApplication;

/**
 * #3723: reglas de nombre y correo duplicado del alta/edición de prospecto, probadas directo con
 * Validator::make (sin HTTP). Datos inventados en megaisp_test; DatabaseTransactions: nada queda escrito.
 * Ejecutar: php artisan test tests/Feature/CRM/ReglasDuplicadosProspectoTest.php
 */
class ReglasDuplicadosProspectoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $marca;

    private int $usuarioId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->usuarioId = \App\Models\User::forceCreate([
            'name' => 'Prueba reglas duplicado', 'login_user' => 'prueba_dup_' . uniqid(), 'estado' => 'activo',
        ])->id;
        $this->marca = 'Sintetico' . implode('', array_map(fn () => chr(random_int(97, 122)), range(1, 10)));
    }

    /** created_by/updated_by solo donde la tabla los exige (la base de pruebas no es igual en todas). */
    private function sello(string $tabla): array
    {
        return collect(['created_by', 'updated_by'])
            ->filter(fn ($c) => \Illuminate\Support\Facades\Schema::hasColumn($tabla, $c))
            ->mapWithKeys(fn ($c) => [$c => $this->usuarioId])->all();
    }

    private function crearProspecto(array $info = []): Crm
    {
        $crm = Crm::create($this->sello('crms'));
        CrmMainInformation::create(array_merge([
            'crm_id' => $crm->id,
            'name' => $this->marca,
            'father_last_name' => 'Paterno',
            'mother_last_name' => 'Materno',
        ], $info));

        return $crm;
    }

    private function crearCliente(array $info = []): Client
    {
        $cliente = Client::create($this->sello('clients'));
        ClientMainInformation::create(array_merge([
            'client_id' => $cliente->id,
            'name' => $this->marca,
            'father_last_name' => 'Paterno',
            'mother_last_name' => 'Materno',
        ], $info));

        return $cliente;
    }

    private function validarNombre(array $datos): \Illuminate\Validation\Validator
    {
        return Validator::make($datos, ['name' => [new ValidateSameNameInCrmOrClientTable(new Request($datos))]]);
    }

    private function validarCorreo(?string $correo, bool $requerido = false): \Illuminate\Validation\Validator
    {
        $request = new Request(['email_is_required' => $requerido]);

        return Validator::make(['email' => $correo], ['email' => [new ValidateUniqueEmailForClientAndCrm($request)]]);
    }

    private function datosNombre(array $extra = []): array
    {
        return array_merge(['name' => $this->marca, 'father_last_name' => 'Paterno', 'mother_last_name' => 'Materno', 'enable_same_name_or_rfc' => false], $extra);
    }

    public function test_nombre_repetido_en_crm_se_rechaza(): void
    {
        $crm = $this->crearProspecto();
        $v = $this->validarNombre($this->datosNombre());
        $this->assertTrue($v->fails());
        $this->assertStringContainsString('usuario crm', $v->errors()->first('name'));
        $this->assertStringContainsString('/crm/editar/' . $crm->id, $v->errors()->first('name'));
    }

    public function test_nombre_repetido_en_cliente_se_rechaza(): void
    {
        $this->crearCliente();
        $v = $this->validarNombre($this->datosNombre());
        $this->assertTrue($v->fails());
        $this->assertStringContainsString('usuario client', $v->errors()->first('name'));
    }

    public function test_nombre_distinto_pasa(): void
    {
        $this->crearProspecto();
        $this->assertFalse($this->validarNombre($this->datosNombre(['mother_last_name' => 'Otro']))->fails());
    }

    public function test_casilla_enable_same_name_or_rfc_permite_duplicado(): void
    {
        $this->crearProspecto();
        $this->assertFalse($this->validarNombre($this->datosNombre(['enable_same_name_or_rfc' => true]))->fails());
        $this->assertTrue($this->validarNombre($this->datosNombre(['enable_same_name_or_rfc' => false]))->fails());
    }

    public function test_sin_la_casilla_en_el_request_no_rechaza(): void
    {
        $this->crearProspecto();
        $datos = $this->datosNombre();
        unset($datos['enable_same_name_or_rfc']);
        $this->assertFalse($this->validarNombre($datos)->fails());
    }

    public function test_sin_apellidos_no_truena_ni_rechaza(): void
    {
        $this->crearProspecto();
        $this->assertFalse($this->validarNombre(['name' => $this->marca])->fails());
    }

    public function test_persona_moral_compara_razon_social_y_rfc(): void
    {
        $this->crearProspecto(['name' => $this->marca . ' SA', 'nif_pasaport' => 'ABC-010101-XY1']);
        $porNombre = $this->validarNombre(['tipo_persona' => 'moral', 'name' => $this->marca . ' SA', 'enable_same_name_or_rfc' => false]);
        $this->assertTrue($porNombre->fails());
        $porRfc = $this->validarNombre(['tipo_persona' => 'moral', 'name' => 'Otra razon', 'nif_pasaport' => 'abc 010101 xy1', 'enable_same_name_or_rfc' => false]);
        $this->assertTrue($porRfc->fails());
        $this->assertFalse($this->validarNombre(['tipo_persona' => 'moral', 'name' => 'Otra razon', 'nif_pasaport' => 'ZZZ999999AA0', 'enable_same_name_or_rfc' => false])->fails());
        $this->assertFalse($this->validarNombre(['tipo_persona' => 'moral', 'name' => $this->marca . ' SA', 'enable_same_name_or_rfc' => true])->fails());
    }

    public function test_correo_repetido_en_crm_o_cliente_se_rechaza(): void
    {
        $correo = strtolower($this->marca) . '@ejemplo.invalid';
        $this->crearProspecto(['email' => $correo]);
        $v = $this->validarCorreo($correo);
        $this->assertTrue($v->fails());
        $this->assertStringContainsString('en crm', $v->errors()->first('email'));

        $correo2 = 'c' . $correo;
        $this->crearCliente(['email' => $correo2]);
        $v2 = $this->validarCorreo($correo2);
        $this->assertTrue($v2->fails());
        $this->assertStringContainsString('en cliente', $v2->errors()->first('email'));
    }

    public function test_correo_nuevo_pasa_y_correo_invalido_falla(): void
    {
        $this->assertFalse($this->validarCorreo(strtolower($this->marca) . '@ejemplo.invalid')->fails());
        $this->assertTrue($this->validarCorreo('no-es-correo')->fails());
    }

    public function test_correo_vacio_segun_si_es_requerido(): void
    {
        // Laravel no ejecuta reglas no implícitas con valor vacío, así que se prueba `passes` directo.
        $opcional = new ValidateUniqueEmailForClientAndCrm(new Request(['email_is_required' => false]));
        $this->assertTrue($opcional->passes('email', ''));
        $requerido = new ValidateUniqueEmailForClientAndCrm(new Request(['email_is_required' => true]));
        $this->assertFalse($requerido->passes('email', ''));
        $this->assertStringContainsString('requerido', $requerido->message());
    }
}
