<?php

namespace Tests\Feature\CRM;

use App\Models\User;
use App\Modules\Core\CRM\Services\ImportadorProspectos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #4239: previsualización del CSV de prospectos (solo lectura). Datos inventados, megaisp_test.
 * Ejecutar: php artisan test tests/Feature/CRM/ImportarProspectosTest.php
 */
class ImportarProspectosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $ruta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->ruta = tempnam(sys_get_temp_dir(), 'imp') ;
    }

    protected function tearDown(): void
    {
        @unlink($this->ruta);
        parent::tearDown();
    }

    public function test_separa_filas_validas_y_rechazadas_sin_escribir(): void
    {
        $login = 'dueno_imp_' . uniqid();
        $u = User::forceCreate(['name' => 'Dueno Prueba', 'login_user' => $login, 'estado' => 'activo']);
        file_put_contents($this->ruta, implode("\n", [
            'nombre,telefono,correo,dueño',
            "Ana Ejemplo,5550000001,ana@ejemplo.test,$login",
            "Beto Ejemplo,5550000002,,$login",
            "Carla Ejemplo,5550000003,carla@ejemplo.test,$login",
            "Dani Ejemplo,,dani@ejemplo.test,$login",       // sin teléfono
            "Eva Ejemplo,5550000005,eva@ejemplo.test,no_existe_xyz", // dueño inexistente
        ]));
        $antes = DB::table('crm_main_information')->count();

        $r = (new ImportadorProspectos())->previsualizar($this->ruta);

        $this->assertCount(3, $r['validas']);
        $this->assertCount(2, $r['rechazadas']);
        $this->assertSame($u->id, $r['validas'][0]['owner_id']);
        $this->assertSame([5, 6], array_column($r['rechazadas'], 'fila'));
        $this->assertSame($antes, DB::table('crm_main_information')->count());
    }

    public function test_rechaza_el_excedente_del_tope(): void
    {
        $login = 'dueno_imp_' . uniqid();
        User::forceCreate(['name' => 'Dueno Prueba', 'login_user' => $login, 'estado' => 'activo']);
        $lineas = ['nombre,telefono,correo,dueño'];
        for ($i = 1; $i <= 502; $i++) {
            $lineas[] = "Persona Ejemplo,55500$i,,$login";
        }
        file_put_contents($this->ruta, implode("\n", $lineas));

        $r = (new ImportadorProspectos())->previsualizar($this->ruta);

        $this->assertCount(500, $r['validas']);
        $this->assertCount(2, $r['rechazadas']);
        $this->assertStringContainsString('tope', $r['rechazadas'][0]['motivo']);
    }

    public function test_rechaza_duplicados_en_el_archivo_y_contra_existentes(): void
    {
        $login = 'dueno_imp_' . uniqid();
        User::forceCreate(['name' => 'Dueno Prueba', 'login_user' => $login, 'estado' => 'activo']);
        $crmId = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        DB::table('crm_main_information')->insert([
            'crm_id' => $crmId, 'name' => 'Existente Ejemplo', 'phone' => '(555) 000-0101', 'email' => 'existe@ejemplo.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        file_put_contents($this->ruta, implode("\n", [
            'nombre,telefono,correo,dueño',
            "Ana Ejemplo,5550000201,ana@ejemplo.test,$login",       // 2 válida
            "Ana Repetida,555-000-0201,,$login",                     // 3 tel repetido en CSV
            "Beto Ejemplo,5550000202,ANA@ejemplo.test,$login",       // 4 correo repetido en CSV
            "Carla Ejemplo,5550000101,,$login",                      // 5 tel ya existe
            "Dani Ejemplo,5550000203,EXISTE@ejemplo.test,$login",    // 6 correo ya existe
            "Eva Ejemplo,5550000204,,$login",                        // 7 válida
        ]));
        $antes = DB::table('crm_main_information')->count();

        $r = (new ImportadorProspectos())->previsualizar($this->ruta);

        $this->assertSame([2, 7], array_column($r['validas'], 'fila'));
        $this->assertSame([3, 4, 5, 6], array_column($r['rechazadas'], 'fila'));
        $this->assertSame($antes, DB::table('crm_main_information')->count());
    }
}
