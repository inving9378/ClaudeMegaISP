<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3516: validación del alta de un vehículo (POST /flotas/api/vehiculos).
 * Peticiones con obligatorios vacíos o formato inválido → 422 y nada guardado; un caso mínimo válido sí guarda.
 */
class ValidacionFlotasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTA = '/flotas/api/vehiculos';

    private function usuario(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Flotas', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole('super-administrator');
        Permission::firstOrCreate(['name' => 'fleet.manage', 'guard_name' => 'web']);
        $user->givePermissionTo('fleet.manage');

        return $user;
    }

    private function alta(array $datos)
    {
        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($this->usuario())
            ->postJson(self::RUTA, $datos);
    }

    private function validos(array $cambios = []): array
    {
        return array_merge(['brand' => 'MarcaPrueba', 'model' => 'ModeloPrueba'], $cambios);
    }

    public function test_obligatorios_vacios_dan_422_y_no_guardan(): void
    {
        $antes = FleetVehicle::count();

        $this->alta([])->assertStatus(422)->assertJsonValidationErrors(['brand', 'model']);
        $this->alta(['brand' => '', 'model' => ''])->assertStatus(422)->assertJsonValidationErrors(['brand', 'model']);
        $this->alta(['brand' => 'SoloMarca'])->assertStatus(422)->assertJsonValidationErrors(['model']);

        $this->assertSame($antes, FleetVehicle::count());
    }

    /** @dataProvider formatosInvalidos */
    public function test_formato_invalido_da_422_y_no_guarda(string $campo, $valor): void
    {
        $antes = FleetVehicle::count();

        $this->alta($this->validos([$campo => $valor]))->assertStatus(422)->assertJsonValidationErrors([$campo]);

        $this->assertSame($antes, FleetVehicle::count());
    }

    public static function formatosInvalidos(): array
    {
        return [
            'año texto'         => ['year', 'abcd'],
            'año antes de 1900' => ['year', 1850],
            'año después 2100'  => ['year', 2500],
            'tipo desconocido'  => ['vehicle_type', 'submarino'],
            'combustible malo'  => ['fuel_type', 'agua'],
            'estatus malo'      => ['status', 'volando'],
            'km negativo'       => ['current_km', -5],
            'km texto'          => ['current_km', 'mucho'],
            'tanque negativo'   => ['tank_capacity_liters', -1],
            'marca muy larga'   => ['brand', str_repeat('a', 101)],
            'placas muy largas' => ['plates', str_repeat('P', 21)],
            'imei muy largo'    => ['gps_imei', str_repeat('1', 21)],
            'has_gps no bool'   => ['has_gps', 'quizas'],
        ];
    }

    public function test_alta_minima_valida_si_guarda(): void
    {
        $antes = FleetVehicle::count();

        $resp = $this->alta($this->validos(['plates' => 'T3516A']))->assertStatus(201);

        $this->assertSame($antes + 1, FleetVehicle::count());
        $this->assertDatabaseHas('fleet_vehicles', ['id' => $resp->json('vehicle.id'), 'brand' => 'MarcaPrueba', 'model' => 'ModeloPrueba']);
    }
}
