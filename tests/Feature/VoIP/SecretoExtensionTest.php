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
 * 12-dic (auditoría de llamadas, decisión de Irving): la contraseña SIP de una extensión aceptaba 4
 * caracteres; con el puerto SIP en internet se adivina por fuerza bruta y se llama a la calle a costa de
 * la cuenta. Una contraseña nueva lleva al menos 12; las extensiones que ya tienen una más corta siguen
 * funcionando (al editar sin escribir contraseña no se pide). Asterisk simulado.
 */
class SecretoExtensionTest extends TestCase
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

    /** Un número de aparato libre (y sin su teléfono web parecido) dentro de la transacción. */
    private function numeroLibre(): string
    {
        $n = '19' . random_int(10, 99);
        DB::table('voip_extensiones')->whereIn('numero', [$n, '29' . substr($n, 2)])->delete();

        return $n;
    }

    public function test_una_contrasena_nueva_lleva_al_menos_12_caracteres(): void
    {
        $this->assertSame(12, ExtensionController::SECRETO_MINIMO);

        foreach (['1234', 'corta-11-ab'] as $corta) {
            $this->postJson('/voip/extensiones', ['numero' => $this->numeroLibre(), 'nombre' => 'Aparato', 'secret' => $corta])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['secret' => 'al menos 12 caracteres']);
        }

        $numero = $this->numeroLibre();
        $this->postJson('/voip/extensiones', ['numero' => $numero, 'nombre' => 'Aparato', 'secret' => 'doce-letrasX'])
            ->assertStatus(201);
        $this->assertSame('doce-letrasX', Extension::where('numero', $numero)->first()->secret_plain);
    }

    public function test_al_editar_solo_se_pide_si_se_pone_una_nueva(): void
    {
        $numero = $this->numeroLibre();
        // Una de antes, con contraseña corta: sigue funcionando.
        $ext = Extension::create(['numero' => $numero, 'nombre' => 'De antes', 'secret' => 'abcd', 'activo' => true, 'es_webrtc' => false]);

        $this->putJson("/voip/extensiones/{$ext->id}", ['numero' => $numero, 'nombre' => 'Otro nombre'])->assertOk();
        $this->assertSame('abcd', $ext->fresh()->secret_plain, 'sin contraseña nueva se queda la que tenía');

        $this->putJson("/voip/extensiones/{$ext->id}", ['numero' => $numero, 'nombre' => 'Otro nombre', 'secret' => 'nueva-corta'])
            ->assertStatus(422)->assertJsonValidationErrors('secret');
        $this->assertSame('abcd', $ext->fresh()->secret_plain);

        $this->putJson("/voip/extensiones/{$ext->id}", ['numero' => $numero, 'nombre' => 'Otro nombre', 'secret' => 'nueva-segura-2026'])->assertOk();
        $this->assertSame('nueva-segura-2026', $ext->fresh()->secret_plain);
    }

    /** Las que se ponen solas (teléfono web, liberar, reclamar, sembrar, sincronizar) ya cumplen. */
    public function test_las_contrasenas_que_se_generan_solas_cumplen(): void
    {
        $base = dirname(__DIR__, 3) . '/app/Modules/Addons/VoIP/';
        $generadores = 0;
        foreach (['Controllers/ExtensionController.php', 'Services/LiberadorExtensiones.php', 'Services/ReclamadorExtensionAutomatico.php',
                  'Seeders/ExtensionesArranqueSeeder.php', 'Services/SincronizadorAsterisk.php'] as $archivo) {
            preg_match_all('/Str::(?:random|password)\((\d+)/', (string) file_get_contents($base . $archivo), $m);
            $this->assertNotEmpty($m[1], $archivo);
            foreach ($m[1] as $largo) {
                $this->assertGreaterThanOrEqual(ExtensionController::SECRETO_MINIMO, (int) $largo, $archivo);
                $generadores++;
            }
        }
        $this->assertGreaterThanOrEqual(5, $generadores);
    }
}
