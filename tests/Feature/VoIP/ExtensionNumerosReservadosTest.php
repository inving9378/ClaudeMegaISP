<?php

namespace Tests\Feature\VoIP;

use App\Models\User;
use App\Modules\Addons\VoIP\Controllers\ExtensionController;
use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * 30-dic (#3945, decisión de Irving): 1998 y 1999 son servicios de la central; el alta los rechaza.
 * (Plantilla de setUp: 12-dic (auditoría de llamadas, decisión de Irving): la contraseña SIP de una extensión aceptaba 4
 * caracteres; con el puerto SIP en internet se adivina por fuerza bruta y se llama a la calle a costa de
 * la cuenta. Una contraseña nueva lleva al menos 12; las extensiones que ya tienen una más corta siguen
 * funcionando (al editar sin escribir contraseña no se pide). Asterisk simulado.)
 */
class ExtensionNumerosReservadosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));

        $this->app->instance(AsteriskProvisioningService::class, new class extends AsteriskProvisioningService {
            public function provisionarExtension(Extension $ext): void {}

            public function desprovisionarExtension(Extension $ext): void {}
        });
        $this->app->instance(DialplanGeneratorService::class, new class extends DialplanGeneratorService {
            public function regenerar(): void {}
        });

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));
    }

    public function test_el_alta_rechaza_1998_y_1999(): void
    {
        foreach (['1998', '1999'] as $n) {
            DB::table('voip_extensiones')->where('numero', $n)->delete();
            $this->postJson('/voip/extensiones', ['numero' => $n, 'nombre' => 'Aparato', 'secret' => 'doce-letrasX'])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['numero' => 'servicios de la central']);
        }
    }
}
